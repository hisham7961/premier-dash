<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\Enterprise\WhoTellsIt;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Reconciled\CaseDesk;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Enterprise\Reconciled\MoneySaid;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Where two sides of the money do not say the same, or one of them is missing. */
final class EnterpriseCasesTool extends EnterpriseTool
{
    private const STATES = ['unsettled', FabricCase::OPEN, FabricCase::EXPLAINED, FabricCase::SETTLED, FabricCase::ACCEPTED];

    /** What nobody can explain. */
    private const UNEXPLAINED = ['discrepancy', 'gone'];

    /** What asks for somebody is told whatever is larger, up to so many. */
    private const ASKING = 20;

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly CaseDesk $desk, private readonly EntityClock $clock, private readonly WhoTellsIt $tellers)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_cases';
    }

    public function purpose(): string
    {
        return 'Where two sides that belong together do not say the same: an order and its bill, a payment and its payout, a payout and the bank, a refund, cash of a carrier, a fee. Each with what was expected, what was seen, the difference, what of it is known and since when. A difference is a question and not yet a loss.';
    }

    protected function takes(): array
    {
        return [
            'kind' => ['type' => 'string', 'enum' => FabricCase::KINDS, 'description' => 'Only this kind.'], 'state' => ['type' => 'string', 'enum' => self::STATES, 'description' => 'Only in this state. Usually what is not settled.'],
            'currency' => ['type' => 'string', 'description' => 'Only in this currency.'],
        ];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        MayRead::kinds($reader) === [] && throw ToolRefused::notPermitted(Permissions::ENTERPRISE_VIEW_TREASURY, $reader);

        $kind = self::choice($arguments, 'kind', FabricCase::KINDS);
        // A kind they may not read is not told to be empty.
        $lines->holdBack($kind === null ? count(MayRead::kinds($reader)) < count(FabricCase::KINDS) : ! in_array($kind, MayRead::kinds($reader), true));

        $asked = array_filter(['kind' => $kind, 'state' => self::choice($arguments, 'state', self::STATES) ?? 'unsettled', 'currency' => isset($arguments['currency']) ? strtoupper((string) $arguments['currency']) : null, 'sort' => 'amount'], static fn (?string $one): bool => $one !== null);
        $all = $this->desk->cases($reader, (int) $company->id, $asked);
        $number = (clone $all)->reorder()->count();
        $today = $this->clock->today($company)->toDateString();

        // What nobody can explain asks for somebody, and what is over its day. The rest is a matter of days.
        $asks = (clone $all)->reorder()->where(static fn (Builder $one): Builder => $one->whereIn('reason', self::UNEXPLAINED)
            ->orWhere(static fn (Builder $late): Builder => $late->where('due_on', '<', $today)->where('state', '<>', FabricCase::EXPLAINED)));
        $asking = (clone $asks)->count();
        $first = $asks->orderByRaw('due_on asc nulls last')->orderBy('on_day')->orderBy('id')->limit(self::ASKING)->get();
        // Amounts of two currencies are not larger or smaller than each other: the largest of each come first.
        $rest = $all->reorder()->whereKeyNot($first->modelKeys())->orderByRaw('row_number() over (partition by currency order by abs(difference) desc, id), currency')->limit(EnterpriseLines::MOST_ROWS - $first->count())->get();
        $told = $this->desk->told($company, [...$first->all(), ...$rest->all()]);

        // Asked for one kind, it says which: several of them stand beside each other in one result.
        [$of, $called] = $kind === null ? ['', static fn (string $words): array => EnterpriseLines::word($words)]
            : ['.'.$kind, static fn (string $words): Said => Said::of('enterprise_tools.of_a_kind', ['what' => Said::of('enterprise_tools.'.$words), 'kind' => MoneySaid::word('kinds', $kind)['title']])];
        $lines->about($kind);

        if ($number > 0) {
            $lines->figure('cases'.$of, $called('columns.cases'), $number);
            $asking > 0 && $lines->figure('asking'.$of, $called('columns.asking'), $asking);
        }

        $lines->thereIsMore($asking > $first->count());
        $lines->table('cases'.$of, $called('titles.cases'), array_combine($keys = ['kind', 'about', 'day', 'expected', 'observed', 'difference', 'state', 'reason', 'days'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys)),
            array_map(static fn (array $one): array => [
                'kind' => $one['kind']['title'], 'about' => $one['about']['name'], 'day' => $one['about']['day'], 'expected' => $one['expected'], 'observed' => $one['observed'], 'difference' => $one['difference'],
                'state' => $one['state']['title'], 'reason' => $one['reason']['title'], 'days' => $one['days'],
            ], $told), $number);

        foreach (array_slice($told, 0, $first->count()) as $one) {
            $lines->found('case.'.$one['id'], Said::of('enterprise_tools.case', ['kind' => $one['kind']['title'], 'name' => (string) ($one['about']['name'] ?? $one['about']['day']), 'days' => $one['days']]), 'notable', $one['difference']);
        }

        $this->tellers->ofCases($lines, $company, $kind === null ? MayRead::kinds($reader) : array_intersect([$kind], MayRead::kinds($reader)), $kind !== null, $number > 0);

        return null;
    }
}
