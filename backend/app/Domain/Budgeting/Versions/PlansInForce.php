<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetSubject;
use App\Models\Budget;
use App\Models\BudgetVersion;
use Illuminate\Support\Collection;

/**
 * What is measured against: the approved version of each budget, and what stands on the page of budgets without one. What
 * nobody approved yet is in neither.
 *
 * A revision holds from the first period that was not over when it was approved. The periods before it keep the amount
 * they were measured against, so a report about them says tomorrow what it says today. Asked for a day, it is what was
 * known on that day.
 */
final class PlansInForce
{
    private const FINER = ['month' => 0, 'quarter' => 1, 'year' => 2];

    /**
     * @param  array<int, list<int>>  $companies  the books of each company of the center
     * @param  ?callable(PlanSubject): bool  $isWanted
     * @return list<HeldPlan>
     */
    public static function of(array $companies, string $from, string $to, ?string $asOf = null, ?callable $isWanted = null): array
    {
        $approved = self::approved(array_keys($companies), $from, $to, $asOf);
        $all = [...$approved, ...self::byHand($companies, $approved, $from, $to)];

        return $isWanted === null ? $all : array_values(array_filter($all, static fn (HeldPlan $one): bool => $isWanted($one->subject)));
    }

    /**
     * @param  list<int>  $entities
     * @return list<HeldPlan>
     */
    private static function approved(array $entities, string $from, string $to, ?string $asOf): array
    {
        return BudgetVersion::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $entities)->whereIn('state', [BudgetVersion::APPROVED, BudgetVersion::REPLACED])
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->with(['periods' => static fn ($its) => $its->withoutGlobalScopes()])->orderBy('legal_entity_id')->orderBy('measure')->orderBy('scope')->orderBy('member_key')->orderBy('starts_on')->orderBy('number')->get()
            ->filter(static fn (BudgetVersion $one): bool => $asOf === null || $one->decided_at === null || $one->decided_at->setTimezone(BusinessTime::zone())->toDateString() <= $asOf)
            ->groupBy('series')->map(self::together(...))->filter()->values()->all();
    }

    /**
     * One plan out of its versions: each period as the last one said it that held by then.
     *
     * @param  Collection<int, BudgetVersion>  $versions  of one budget, the first one first
     */
    public static function together(Collection $versions): ?HeldPlan
    {
        $periods = [];

        foreach ($versions as $one) {
            foreach ($one->periods as $period) {
                if ($one->holds_from === null || $period->period_end->greaterThanOrEqualTo($one->holds_from)) {
                    $periods[$period->period_start->toDateString()] = new HeldPeriod($period->period_start->toDateString(), $period->period_end->toDateString(), (string) $period->amount, $period->pieces, $one->number);
                }
            }
        }

        ksort($periods);
        $last = $versions->last();

        return $last === null ? null : new HeldPlan('version:'.$last->series, PlanSubject::ofVersion($last), $last->member_label, $last->member_label_ar, $last->period_type, $last->starts_on->toDateString(), $last->ends_on->toDateString(), trim($last->currency_code),
            $last->alert_at_percent, $last->minds_the_pace, $last->counted_by, $last->rates, array_values($periods), (int) $last->id, $last->number, $last->decided_at?->setTimezone(BusinessTime::zone())->toDateString());
    }

    /**
     * @param  array<int, list<int>>  $companies
     * @param  list<HeldPlan>  $approved
     * @return list<HeldPlan>
     */
    private static function byHand(array $companies, array $approved, string $from, string $to): array
    {
        $whose = [];

        foreach ($companies as $entity => $books) {
            $whose += array_fill_keys($books, $entity);
        }

        $rows = $whose === [] ? collect() : Budget::query()->withoutGlobalScopes()->whereIn('company_id', array_keys($whose))->whereNull('budget_version_id')->whereIn('measure', PlanBasis::measures())
            ->where('period_start', '>=', substr($from, 0, 4).'-01-01')->where('period_start', '<=', substr($to, 0, 4).'-12-31')->orderBy('company_id')->orderBy('measure')->orderBy('scope')->orderBy('member_key')->orderBy('period_start')->get();
        $subject = static fn (Budget $one): PlanSubject => new PlanSubject($whose[(int) $one->company_id], (int) $one->company_id, $one->measure, $one->scope, $one->member_key);
        $about = static fn (Budget $one): string => $subject($one)->about().'|'.$one->period_start->year;
        $taken = [];

        foreach ($approved as $one) {
            $taken[$one->subject->about()][] = $one;
        }

        $groups = $rows->groupBy(static fn (Budget $one): string => implode('|', [$one->company_id, $one->measure, $one->scope, $one->member_key, $one->period_start->year, $one->period_type, trim($one->currency_code)]));
        // The finest counts. What a source tells is of the whole company, so that of two of its books only the first one's does.
        $counts = $rows->groupBy($about)->map(static fn (Collection $its): array => $its->map(static fn (Budget $one): array => [self::FINER[$one->period_type], (int) $one->company_id])->min());

        return $groups->map(static function (Collection $its) use ($subject, $taken, $about, $counts, $from, $to): ?HeldPlan {
            /** @var Budget $first */
            $first = $its->first();
            $year = $first->period_start->year;
            $isFor = $subject($first);
            $periods = $its->map(static fn (Budget $one): HeldPeriod => new HeldPeriod($one->period_start->toDateString(), $one->period_end->toDateString(), (string) $one->amount))->values()->all();

            if (! array_any($periods, static fn (HeldPeriod $one): bool => $one->start <= $to && $one->end >= $from)) {
                return null;
            }

            $isBeside = $counts[$about($first)] !== [self::FINER[$first->period_type], (int) $first->company_id]
                || array_any($taken[$isFor->about()] ?? [], static fn (HeldPlan $one): bool => $one->startsOn <= $year.'-12-31' && $one->endsOn >= $year.'-01-01');

            return new HeldPlan('budget:'.$first->id, $isFor, $first->member_label ?? $first->member_key, BudgetSubject::of((int) $first->company_id, $first->measure, $first->scope, $first->member_key)->memberLabelAr(), $first->period_type,
                $year.'-01-01', $year.'-12-31', trim($first->currency_code), (int) $its->min('alert_at_percent'), false, null, [], $periods, isBeside: $isBeside);
        })->filter()->values()->all();
    }

    /** Whether what one reader may see holds a budget at all: its figure, and the pay of people where that is in it. */
    public static function mayBeRead(PlanSubject $one, callable $holds): bool
    {
        return BudgetMeasure::has($one->measure) && array_all($one->needs(), static fn (string $right): bool => (bool) $holds($right));
    }
}
