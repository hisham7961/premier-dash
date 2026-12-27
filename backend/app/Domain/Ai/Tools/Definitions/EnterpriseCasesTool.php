<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Reconciled\CaseDesk;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Said;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use App\Models\User;

/** Where two sides of the money do not say the same, or one of them is missing. */
final class EnterpriseCasesTool extends EnterpriseTool
{
    private const STATES = ['unsettled', FabricCase::OPEN, FabricCase::EXPLAINED, FabricCase::SETTLED, FabricCase::ACCEPTED];

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly CaseDesk $desk, private readonly EntityClock $clock)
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
        $told = $this->desk->told($company, $all->limit(EnterpriseLines::MOST_ROWS)->get()->all());

        if ($number > 0) {
            $lines->figure('cases', EnterpriseLines::word('columns.cases'), $number);
        }

        $lines->table('cases', EnterpriseLines::word('titles.cases'), array_combine($keys = ['kind', 'about', 'day', 'expected', 'observed', 'difference', 'state', 'reason', 'days'], array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), $keys)),
            array_map(static fn (array $one): array => [
                'kind' => $one['kind']['title'], 'about' => $one['about']['name'], 'day' => $one['about']['day'], 'expected' => $one['expected'], 'observed' => $one['observed'], 'difference' => $one['difference'],
                'state' => $one['state']['title'], 'reason' => $one['reason']['title'], 'days' => $one['days'],
            ], $told), $number);

        $today = $this->clock->today($company)->toDateString();

        foreach ($told as $one) {
            // What nobody can explain asks for somebody, and what is over its day. The rest is a matter of days.
            if (in_array($one['reason']['key'], ['discrepancy', 'gone'], true) || ($one['due_on'] !== null && $one['due_on'] < $today && $one['state']['key'] !== FabricCase::EXPLAINED)) {
                $lines->found('case.'.$one['id'], Said::of('enterprise_tools.case', ['kind' => $one['kind']['title'], 'name' => (string) ($one['about']['name'] ?? $one['about']['day']), 'days' => $one['days']]), 'notable', $one['difference']);
            }
        }

        return null;
    }
}
