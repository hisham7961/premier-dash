<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Costs\InDollars;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the runs of an office cost, out of the one ledger, beside the results that count. A run that asked for nothing
 * that costs was free; one with a call nobody was told the price of is counted as that and not as nothing.
 */
final readonly class CostOfResults
{
    /**
     * @param  Collection<int, Collection<int, object>>  $runs  by the employee
     * @param  array<int, array<string, mixed>>  $spent  by the run
     */
    private function __construct(private Collection $runs, private array $spent) {}

    /** Of everybody in the office, or of this one employee alone. */
    public static function in(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $until, ?int $deployment = null): self
    {
        $runs = DB::table('workforce_runs as r')->where('r.office_id', $office->id)->when($deployment !== null, static fn ($of) => $of->where('r.deployment_id', $deployment))->where('r.state', 'ended')->where('r.ended_at', '>=', $from->utc()->toDateTimeString())->where('r.ended_at', '<', $until->utc()->toDateTimeString())
            ->get(['r.id', 'r.deployment_id', 'r.version_id', DB::raw("exists (select 1 from workforce_deliverables d where d.run_id = r.id and d.state = 'passed') as counts")]);

        return new self($runs->groupBy('deployment_id'), app(OfficeLedger::class)->ofRuns($office, $runs->pluck('id')->map(static fn (mixed $one): int => (int) $one)->all()));
    }

    /** @return array{runs: int, unknown: int, results: int, spent: list<array{currency: string, amount: string, per_result: string|null}>} */
    public function of(int $deployment, ?int $version = null): array
    {
        $its = $this->runs->get($deployment, new Collection)->when($version !== null, static fn (Collection $of) => $of->where('version_id', $version));
        $lines = $its->map(fn (object $one): ?array => $this->spent[(int) $one->id] ?? null)->filter();
        // What stands at an estimate or is held for a call under way is not yet what it cost.
        $unknown = $lines->filter(static fn (array $one): bool => $one['unmeasured'] > 0 || ! BigDecimal::of($one['held'])->isZero())->count();
        $results = $its->where('counts', true)->count();
        $all = $lines->reduce(static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one['actual']), BigDecimal::zero()->toScale(6));

        return ['runs' => $its->count(), 'unknown' => $unknown, 'results' => $results, 'spent' => $all->isZero() ? [] : [
            // A cost for each result is only said where every run is known.
            ['currency' => InDollars::CURRENCY, 'amount' => (string) $all, 'per_result' => $unknown === 0 && $results > 0 ? (string) $all->dividedBy($results, 6, RoundingMode::HalfUp) : null],
        ]];
    }
}
