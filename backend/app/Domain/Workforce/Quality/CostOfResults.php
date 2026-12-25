<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the runs of an office cost, by the currency they were billed in, beside the results that count. Two currencies
 * are never added, and a run whose cost nobody knows is counted as that and not as nothing.
 */
final readonly class CostOfResults
{
    /** @param  Collection<int, object>  $runs */
    private function __construct(private Collection $runs) {}

    public static function in(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $until): self
    {
        return new self(DB::table('workforce_runs as r')->where('r.office_id', $office->id)->where('r.state', 'ended')->where('r.ended_at', '>=', $from->utc()->toDateTimeString())->where('r.ended_at', '<', $until->utc()->toDateTimeString())
            ->get(['r.deployment_id', 'r.version_id', 'r.cost', 'r.cost_currency', DB::raw("exists (select 1 from workforce_deliverables d where d.run_id = r.id and d.state = 'passed') as counts")]));
    }

    /** @return array{runs: int, unknown: int, results: int, spent: list<array{currency: string, amount: string, per_result: string|null}>} */
    public function of(int $deployment, ?int $version = null): array
    {
        $its = $this->runs->where('deployment_id', $deployment)->when($version !== null, static fn (Collection $of) => $of->where('version_id', $version));
        $known = $its->filter(static fn (object $one): bool => $one->cost !== null && $one->cost_currency !== null);
        $results = $its->where('counts', true)->count();
        // A cost for each result is only said where every run is known and all were billed in one currency.
        $isWhole = $known->count() === $its->count() && $known->pluck('cost_currency')->unique()->count() === 1 && $results > 0;

        return ['runs' => $its->count(), 'unknown' => $its->count() - $known->count(), 'results' => $results, 'spent' => $known->groupBy('cost_currency')->sortKeys()->map(static function (Collection $of, string $currency) use ($isWhole, $results): array {
            $all = $of->reduce(static fn (BigDecimal $sum, object $one): BigDecimal => $sum->plus($one->cost), BigDecimal::zero());

            return ['currency' => $currency, 'amount' => (string) $all, 'per_result' => $isWhole ? (string) $all->dividedBy($results, 6, RoundingMode::HalfUp) : null];
        })->values()->all()];
    }
}
