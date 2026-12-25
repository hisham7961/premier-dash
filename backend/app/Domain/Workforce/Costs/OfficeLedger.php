<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Workforce\Contracts\Ledger;
use App\Models\AiSpend;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePurse;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What an office paid and for what, added up from `ai_spend` and from nothing else. What a provider charged, what
 * stands at an estimate because no bill named a price, and what is held for calls under way are three figures and are
 * never told as one. Everything is asked for one office; no other office is ever part of an answer.
 */
final readonly class OfficeLedger implements Ledger
{
    /** @var array<string, string> what can be told apart, by the column that says it */
    public const BY = [
        'department' => 'workforce_department_id', 'deployment' => 'workforce_deployment_id', 'role' => 'workforce_role', 'project' => 'workforce_project_id', 'order' => 'workforce_order_id', 'run' => 'workforce_run_id',
        'model' => 'ai_model_id', 'provider' => 'provider', 'skill' => 'workforce_skill', 'source' => 'module', 'purpose' => 'purpose',
    ];

    private const ACTUAL = "case when state = 'settled' and cost_known then coalesce(actual_cost, estimated_cost) else 0 end";

    private const ESTIMATED = "case when state = 'settled' and not cost_known then estimated_cost else 0 end";

    private const HELD = "case when state = 'reserved' then estimated_cost else 0 end";

    public function of(WorkforceOffice $office, string $what, int $id): Bill
    {
        $sum = $this->sum($this->rows($office, $what, $id), $this->purses($office, $what, $id));
        $money = static fn (string $amount): array => BigDecimal::of($amount)->isZero() ? [] : [['currency' => InDollars::CURRENCY, 'amount' => $amount]];

        return new Bill(
            $money($sum['actual']), $money(BigDecimal::of($sum['estimated'])->plus($sum['held'])->__toString()),
            new Amounts($sum['total'], InDollars::CURRENCY, $sum['tokens'], $sum['pages'], $sum['calls'], $sum['seconds']),
        );
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $between  two moments, the second not in it
     * @return Builder<AiSpend> what counts, of the office or of one part of its work. An order and a project hold what was cut from them
     */
    public function rows(WorkforceOffice $office, string $what = 'office', ?int $id = null, ?array $between = null): Builder
    {
        $rows = AiSpend::query()->counted()->where('workforce_office_id', $office->id)
            ->when($between !== null, static fn (Builder $in): Builder => $in->where('reserved_at', '>=', $between[0]->utc())->where('reserved_at', '<', $between[1]->utc()));

        return match (true) {
            $what === 'office' => $rows,
            $what === 'order' => $rows->whereRaw('workforce_orders @> ?::jsonb', [json_encode([$id])]),
            $what === 'project' => $rows->whereRaw('workforce_projects @> ?::jsonb', [json_encode([$id])]),
            isset(self::BY[$what]) && in_array($what, ['department', 'deployment', 'run'], true) => $rows->where(self::BY[$what], $id),
            default => throw new InvalidArgumentException("Nothing is told of '{$what}' by itself."),
        };
    }

    /**
     * @param  Builder<AiSpend>  $rows
     * @param  Builder<WorkforcePurse>|null  $purses
     * @return array{actual: string, estimated: string, held: string, total: string, calls: int, tokens: int, entries: int, unmeasured: int, unpriced: int, billed_late: int, searches: int, pages: int, seconds: int, runs: int}
     */
    public function sum(Builder $rows, ?Builder $purses = null): array
    {
        $sum = $rows->toBase()->selectRaw(self::columns())->first();
        $open = $purses?->toBase()->selectRaw('coalesce(sum(pages), 0) as pages, coalesce(sum(searches), 0) as searches, count(*) as runs,
            coalesce(sum(seconds + case when closed_at is null then greatest(0, extract(epoch from (heard_at - opened_at))) else 0 end), 0)::bigint as seconds')->first();

        return [...self::told($sum), 'pages' => (int) ($open->pages ?? 0), 'searches' => (int) ($open->searches ?? 0), 'seconds' => (int) ($open->seconds ?? 0), 'runs' => (int) ($open->runs ?? 0)];
    }

    /**
     * The same, told apart by one thing. What names none of it stands in a line of its own, so that the lines come to
     * the whole.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return list<array<string, mixed>> the dearest first
     */
    public function by(WorkforceOffice $office, string $what, array $between): array
    {
        $column = self::BY[$what] ?? throw new InvalidArgumentException("Nothing is told apart by '{$what}'.");

        return $this->rows($office, between: $between)->toBase()->selectRaw($column.' as of, '.self::columns())->groupBy($column)
            ->orderByRaw('sum('.AiSpend::CHARGE.') desc, '.$column.' nulls last')->get()
            ->map(static fn (object $row): array => ['of' => is_numeric($row->of) && $what !== 'role' ? (int) $row->of : $row->of, ...self::told($row)])->all();
    }

    /**
     * What each of these runs came to as the ledger has it now, a bill that came later in it.
     *
     * @param  list<int>  $runs
     * @return array<int, array<string, mixed>> by the run; one that asked for nothing that costs is not among them
     */
    public function ofRuns(WorkforceOffice $office, array $runs): array
    {
        return $this->rows($office)->whereIn('workforce_run_id', $runs)->toBase()->selectRaw('workforce_run_id as of, '.self::columns())->groupBy('workforce_run_id')->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->of => self::told($row)])->all();
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}|null  $between
     * @return Builder<WorkforcePurse>
     */
    public function purses(WorkforceOffice $office, string $what = 'office', ?int $id = null, ?array $between = null): Builder
    {
        $purses = WorkforcePurse::query()->whateverTheOffice()->where('office_id', $office->id)
            ->when($between !== null, static fn (Builder $in): Builder => $in->where('created_at', '>=', $between[0]->utc())->where('created_at', '<', $between[1]->utc()));

        return match ($what) {
            'office' => $purses,
            'order' => $purses->whereIn('order_id', array_map(static fn (object $row): int => (int) $row->id, DB::select(
                'with recursive under as (select id from workforce_orders where id = ? and office_id = ? union select one.id from workforce_orders one join under on one.parent_id = under.id where one.office_id = ?) select id from under',
                [$id, $office->id, $office->id],
            ))),
            'project' => $purses->whereRaw('projects @> ?::jsonb', [json_encode([$id])]),
            default => $purses->where($what.'_id', $id),
        };
    }

    private static function columns(): string
    {
        return 'coalesce(sum('.self::ACTUAL.'), 0) as actual, coalesce(sum('.self::ESTIMATED.'), 0) as estimated, coalesce(sum('.self::HELD.'), 0) as held,
            coalesce(sum(calls), 0) as calls, coalesce(sum('.AiSpend::TOKENS."), 0) as tokens, count(*) as entries,
            count(*) filter (where state = 'settled' and not cost_known) as unmeasured, count(*) filter (where state = 'settled' and not cost_known and estimated_cost = 0) as unpriced, count(*) filter (where billed_at is not null) as billed_late";
    }

    /** @return array{actual: string, estimated: string, held: string, total: string, calls: int, tokens: int, entries: int, unmeasured: int, unpriced: int, billed_late: int} */
    private static function told(object $row): array
    {
        [$actual, $estimated, $held] = array_map(static fn (mixed $one): BigDecimal => BigDecimal::of((string) $one)->toScale(6), [$row->actual, $row->estimated, $row->held]);

        return ['actual' => $actual->__toString(), 'estimated' => $estimated->__toString(), 'held' => $held->__toString(), 'total' => $actual->plus($estimated)->plus($held)->__toString(),
            'calls' => (int) $row->calls, 'tokens' => (int) $row->tokens, 'entries' => (int) $row->entries, 'unmeasured' => (int) $row->unmeasured, 'unpriced' => (int) $row->unpriced, 'billed_late' => (int) $row->billed_late];
    }
}
