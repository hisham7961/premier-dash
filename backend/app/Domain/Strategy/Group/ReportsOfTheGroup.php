<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Said;
use App\Models\ConsolidationRun;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/**
 * The finished reports of a group that add up companies in view, and no other company.
 *
 * A total over companies is theirs alone: they took out what the companies did with each other, and an
 * accounting one says what belongs to outside owners. A report that holds a company besides those in view is
 * not told of here, because its total less the ones in view is the books of that company.
 */
final readonly class ReportsOfTheGroup
{
    private const MOST = 6;

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array{run: ConsolidationRun, companies: list<int>, in_part: list<int>, not_in_it: list<int>, said: Said}>
     */
    public function over(Collection $companies): array
    {
        $behind = $companies->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => CompanyAuthority::companiesBehind((int) $one->id)])->all();
        $books = array_values(array_unique(array_merge(...array_values($behind))));

        if ($books === []) {
            return [];
        }

        $runs = ConsolidationRun::query()->where('state', ConsolidationRun::COMPLETED)
            ->whereHas('companies')->whereDoesntHave('companies', static fn ($others) => $others->whereNotIn('company_id', $books))
            ->with(['companies', 'group', 'requester:id,name,deleted_at'])->orderByDesc('period_to')->orderByDesc('id')->limit(self::MOST * 4)->get()
            // One book by itself is no report of several.
            ->filter(static fn (ConsolidationRun $one): bool => $one->companies->count() > 1)
            // The newest of each kind over the same days and companies counts.
            ->unique(static fn (ConsolidationRun $one): string => implode('|', [$one->consolidation_group_id, $one->kind, $one->period_from->toDateString(), $one->period_to->toDateString(), $one->companies->pluck('company_id')->sort()->implode(',')]))
            ->take(self::MOST);

        return $runs->map(static function (ConsolidationRun $run) use ($behind): array {
            $added = $run->companies->pluck('company_id')->map(intval(...))->all();
            $whole = array_keys(array_filter($behind, static fn (array $of): bool => $of !== [] && array_diff($of, $added) === []));
            $touched = array_keys(array_filter($behind, static fn (array $of): bool => array_intersect($of, $added) !== []));

            return [
                'run' => $run, 'companies' => $whole, 'in_part' => array_values(array_diff($touched, $whole)), 'not_in_it' => array_values(array_diff(array_keys($behind), $touched)),
                'said' => Said::of($run->isFormal() ? 'strategy_group.reports.formal' : 'strategy_group.reports.management'),
            ];
        })->values()->all();
    }
}
