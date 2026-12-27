<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Models\Budget;
use App\Models\BudgetVersion;
use App\Models\BudgetVersionPeriod;
use Illuminate\Support\Collection;

/**
 * The bridge between the versions and the rows of `budgets`, which every older page, alert and report reads, and the
 * release before this one too. What was approved is written there, and what stood there becomes the first version.
 */
final class OnTheBudgetsPage
{
    /**
     * What stands there for this budget and nobody approved, or nothing.
     *
     * @return Collection<int, Budget>
     */
    public static function standing(PlanSubject $subject, string $periodType, string $startsOn, string $endsOn): Collection
    {
        return ! $subject->isKnownToTheBudgetsPage() ? collect() : Budget::query()->withoutGlobalScopes()->where('company_id', $subject->company)->where('measure', $subject->measure)->where('scope', $subject->scope)
            ->where('member_key', $subject->member)->where('period_type', $periodType)->whereNull('budget_version_id')->where('period_start', '>=', $startsOn)->where('period_end', '<=', $endsOn)->orderBy('period_start')->get();
    }

    /**
     * It becomes version 1 of itself, so that what was measured against so far stands beside what comes. Nobody approved
     * it, and it says so. Written once the next one holds, and from then on kept like every other version.
     *
     * @param  Collection<int, Budget>  $rows  as {@see self::standing()} gives them, in one currency
     */
    public static function becomesTheFirst(BudgetVersion $next, Collection $rows): ?BudgetVersion
    {
        if ($rows->isEmpty()) {
            return null;
        }

        $first = $rows->first();
        $was = new BudgetVersion([
            ...$next->only(['legal_entity_id', 'company_id', 'series', 'measure', 'scope', 'member_key', 'member_label', 'member_label_ar', 'period_type', 'starts_on', 'ends_on', 'basis', 'with_tax']),
            'number' => 1, 'spread' => Spread::BY_HAND, 'currency_code' => trim($first->currency_code), 'total' => '0', 'alert_at_percent' => $rows->min('alert_at_percent'),
            'minds_the_pace' => false, 'why' => (string) $first->note, 'origin' => BudgetVersion::WAS_THERE, 'written_by' => $first->created_by, 'writers' => $rows->pluck('created_by')->filter()->unique()->values()->all(),
        ]);
        $was->total = array_reduce($rows->all(), static fn (string $sum, Budget $one): string => bcadd($sum, (string) $one->amount, 6), '0');
        $was->save();
        BudgetVersionPeriod::query()->insert($rows->map(static fn (Budget $one): array => [
            'legal_entity_id' => $was->legal_entity_id, 'budget_version_id' => $was->id, 'period_start' => $one->period_start->toDateString(), 'period_end' => $one->period_end->toDateString(), 'amount' => (string) $one->amount,
        ])->all());
        // Only now, because the amounts of one that is no draft any more are not written.
        $was->forceFill(['state' => BudgetVersion::REPLACED, 'replaced_at' => now()])->save();
        Budget::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('id'))->update(['budget_version_id' => $was->id]);

        return $was;
    }

    /**
     * The versions some rows of that page say again. Whoever may see a row may know which version it is.
     *
     * @param  list<int>  $ids
     * @return array<int, BudgetVersion>
     */
    public static function versions(array $ids): array
    {
        return $ids === [] ? [] : BudgetVersion::query()->withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'legal_entity_id', 'number', 'decided_at'])->keyBy('id')->all();
    }

    /**
     * Writes the plan that holds. Asked for a second time it changes nothing, unless somebody changed a row in between
     * with a release that knows no versions: then what was approved stands there again.
     *
     * @param  Collection<int, BudgetVersion>  $versions  all that were approved of one budget, the first one first
     * @return int how many rows are another now
     */
    public static function write(Collection $versions): int
    {
        $held = PlansInForce::together($versions);

        if ($held === null || ! $held->subject->isKnownToTheBudgetsPage()) {
            return 0;
        }

        $its = $versions->keyBy('number');
        $changed = 0;

        foreach ($held->periods as $period) {
            if (! YearInPeriods::isOfTheCalendar($period->start, $held->periodType)) {
                continue;
            }

            $row = Budget::query()->withoutGlobalScopes()->firstOrNew([
                'company_id' => $held->subject->company, 'measure' => $held->subject->measure, 'scope' => $held->subject->scope, 'member_key' => $held->subject->member, 'period_start' => $period->start, 'period_end' => $period->end,
            ]);
            $row->fill([
                'member_label' => mb_substr($held->label, 0, 190), 'period_type' => $held->periodType, 'amount' => $period->amount, 'currency_code' => $held->currency, 'budget_version_id' => $its[$period->version]->id, 'alert_at_percent' => $its[$period->version]->alert_at_percent,
            ]);
            $row->exists || $row->fill(['created_by' => $versions->last()->written_by]);
            $changed += $row->isDirty() ? 1 : 0;
            $row->save();
        }

        return $changed;
    }
}
