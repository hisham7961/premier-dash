<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Goals\GoalForecast;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyKeyResult;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Each key result of a version as it stands: where it began, what is wanted, what is there, what may come, and what
 * lies between them. What may come is worked out of the past alone, so a target never becomes a forecast.
 *
 * A goal whose day has passed is told as it stood on that day. What came later stands beside it and changes nothing.
 */
final readonly class GoalsMeasured
{
    /** Two years of months say something about a season, and more make the answer slow. */
    private const MONTHS_READ = 24;

    public function __construct(private CompanyFigures $figures, private GoalForecast $forecast, private EntityClock $clock, private CompanyContext $companies) {}

    /**
     * @param  Collection<int, StrategyKeyResult>|null  $results  some of them, or every one its reader may see
     * @return list<array{result: StrategyKeyResult, baseline: Metric, actual: Metric, figure: Figure|null, days: DateRange|null, forecast: Metric, progress: GoalProgress, later: array{metric: Metric, days: DateRange}|null, readings: list<array{on: string, value: string|null, note: string|null}>}>
     */
    public function of(Knowledge $who, StrategyPlanVersion $version, ?Collection $results = null): array
    {
        $results ??= $version->keyResults()->with('person')->orderBy('position')->get();
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $readings = StrategyPlanReading::query()->where('strategy_plan_id', $version->strategy_plan_id)->whereIn('key_result_key', $results->pluck('key'))->orderBy('on_day')->orderBy('id')->get()->groupBy('key_result_key');

        return $results->map(function (StrategyKeyResult $one) use ($who, $today, $readings): array {
            $its = $readings->get($one->key, collect())->where('measured', PlanProgress::measured($one))->keyBy(static fn (StrategyPlanReading $of): string => $of->on_day->toDateString());
            $targetOn = CarbonImmutable::parse($one->target_on);
            $isOver = $today->isAfter($targetOn);
            [$actual, $before, $figure, $days] = $one->measure === StrategyKeyResult::METRIC ? $this->measured($who, $one, $today, $its) : self::counted($one, $isOver ? self::until($its, $targetOn) : $its);
            $baseline = self::kept($one->baseline);
            $forecast = $this->ahead($who, $one, $today, $its);

            return [
                'result' => $one, 'baseline' => $baseline, 'actual' => $actual, 'figure' => $figure, 'days' => $days, 'forecast' => $forecast,
                'progress' => GoalProgress::of($baseline, CarbonImmutable::parse($one->baseline_on), (string) $one->target, $targetOn, $actual, $before, $forecast,
                    // A span that is over is measured against the day it ended, and not against today.
                    $days === null ? $today : CarbonImmutable::parse(min($days->endDate(), $today->toDateString())), $one->better === StrategyKeyResult::UP, $one->currency, $today),
                'later' => $isOver ? $this->later($who, $one, $today, $its, $days) : null,
                'readings' => $its->map(static fn (StrategyPlanReading $of): array => ['on' => $of->on_day->toDateString(), 'value' => Metric::fromKept($of->figure)->decimal(), 'note' => $of->note])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * How the key results of a plan stand by their last readings, without asking the books: for lists and cards.
     *
     * @param  Collection<int, StrategyKeyResult>  $results
     * @return array{counts: array<string, int>, as_of: string|null} by the states of {@see GoalProgress}, and the day of the oldest reading that says how a goal still running stands
     */
    public function standing(Knowledge $who, StrategyPlanVersion $version, Collection $results): array
    {
        $counts = array_fill_keys(GoalProgress::STATES, 0);
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $all = StrategyPlanReading::query()->where('strategy_plan_id', $version->strategy_plan_id)->orderBy('on_day')->orderBy('id')->get()->groupBy('key_result_key');
        $days = [];

        foreach ($results as $one) {
            $targetOn = CarbonImmutable::parse($one->target_on);
            $isOver = $today->isAfter($targetOn);
            $its = $all->get($one->key, collect())->where('measured', PlanProgress::measured($one));
            $last = match (true) {
                ! $isOver => $its->last(),
                // Of a goal by the month its own month counts, and not whichever was read last before it.
                $one->over !== GoalSpan::DAY => $its->last(static fn (StrategyPlanReading $of): bool => $of->on_day->toDateString() === GoalSpan::endingBy($one->over, $targetOn)->endDate()),
                default => self::until($its, $targetOn)->last(),
            };
            $nothing = Metric::unavailable(Unavailable::NOTHING_TO_COMPARE);
            $state = GoalProgress::of(self::kept($one->baseline), CarbonImmutable::parse($one->baseline_on), (string) $one->target, $targetOn,
                $last === null ? Metric::unavailable(Unavailable::NOT_YET_MEASURED) : Metric::fromKept($last->figure), $nothing, $nothing,
                $last === null ? $today : CarbonImmutable::parse($last->on_day), $one->better === StrategyKeyResult::UP, $one->currency, $today)->state;
            $counts[$state]++;

            if (! $isOver && $last !== null && $state !== GoalProgress::NOT_KNOWN) {
                $days[] = $last->on_day->toDateString();
            }
        }

        return ['counts' => $counts, 'as_of' => $days === [] ? null : min($days)];
    }

    /**
     * @param  Collection<string, StrategyPlanReading>  $its
     * @return array{0: Metric, 1: Metric, 2: Figure|null, 3: DateRange|null}
     */
    private function measured(Knowledge $who, StrategyKeyResult $one, CarbonImmutable $today, Collection $its): array
    {
        $targetOn = CarbonImmutable::parse($one->target_on);
        $isOver = $today->isAfter($targetOn);

        // What stands as it is today cannot be asked of the books for a day that is gone. It was read then, or nobody knows.
        if ($isOver && $one->over === GoalSpan::DAY && CompanyFigures::standsOnOneDay($one->metric)) {
            [$last, $before, , $days] = self::counted($one, self::until($its, $targetOn));

            return [$days === null ? Metric::unavailable(Unavailable::NOT_YET_MEASURED) : $last, $before, null, $days];
        }

        $span = $isOver ? GoalSpan::endingBy($one->over, $targetOn) : self::now($one, $today);
        $figure = $this->figures->metric($who->company, $one->metric, $span);
        $metric = self::inItsCurrency($one, $figure->metric);

        $was = GoalSpan::before($one->over, $span);
        $kept = $its->last(static fn (StrategyPlanReading $of): bool => $of->on_day->toDateString() <= $was->endDate());

        return [$metric, match (true) {
            $kept !== null && ($one->over === GoalSpan::DAY || $kept->on_day->toDateString() === $was->endDate()) => Metric::fromKept($kept->figure),
            $one->over === GoalSpan::DAY => Metric::unavailable(Unavailable::NOT_YET_MEASURED),
            default => $this->figures->metric($who->company, $one->metric, $was)->metric,
        }, $figure, $span];
    }

    /**
     * @param  Collection<string, StrategyPlanReading>  $its
     * @return array{0: Metric, 1: Metric, 2: null, 3: DateRange|null}
     */
    private static function counted(StrategyKeyResult $one, Collection $its): array
    {
        [$before, $last] = array_slice([null, null, ...$its->values()->all()], -2);
        $nobody = Metric::unavailable(Unavailable::NOBODY_RECORDED_IT);

        return [$last === null ? $nobody : Metric::fromKept($last->figure), $before === null ? ($last === null ? $nobody : self::kept($one->baseline)) : Metric::fromKept($before->figure), null,
            $last === null ? null : DateRange::of($last->on_day->toDateString(), $last->on_day->toDateString())];
    }

    /**
     * What it came to after its day, where something is known of that.
     *
     * @param  Collection<string, StrategyPlanReading>  $its
     * @return array{metric: Metric, days: DateRange}|null
     */
    private function later(Knowledge $who, StrategyKeyResult $one, CarbonImmutable $today, Collection $its, ?DateRange $days): ?array
    {
        if ($one->measure === StrategyKeyResult::COUNTED) {
            $last = $its->last();

            return $last === null || $last->on_day->toDateString() <= $one->target_on->toDateString() ? null
                : ['metric' => Metric::fromKept($last->figure), 'days' => DateRange::of($last->on_day->toDateString(), $last->on_day->toDateString())];
        }

        $span = self::now($one, $today);
        $metric = $days !== null && $span->endDate() <= $days->endDate() ? null : self::inItsCurrency($one, $this->figures->metric($who->company, $one->metric, $span)->metric);

        return $metric === null || ! $metric->isAvailable() ? null : ['metric' => $metric, 'days' => $span];
    }

    /** The last span of a goal that is over by today. */
    private static function now(StrategyKeyResult $one, CarbonImmutable $today): DateRange
    {
        return GoalSpan::endingBy($one->over, $one->over === GoalSpan::DAY ? $today : $today->subDay());
    }

    /** An amount in another currency than the target is not laid beside it. */
    private static function inItsCurrency(StrategyKeyResult $one, Metric $metric): Metric
    {
        return $metric->isAvailable() && $one->currency !== null && $metric->money()?->currency !== $one->currency
            ? Metric::missing(Unavailable::MISSING_EXCHANGE_RATE, 'The books are told in another currency now than when this target was set.', 'الدفاتر تُعرض الآن بعملة غير التي وُضع بها هذا الهدف.')
            : $metric;
    }

    /**
     * @param  Collection<array-key, StrategyPlanReading>  $its
     * @return Collection<array-key, StrategyPlanReading>
     */
    private static function until(Collection $its, CarbonImmutable $day): Collection
    {
        return $its->filter(static fn (StrategyPlanReading $of): bool => $of->on_day->toDateString() <= $day->toDateString());
    }

    /** @param  Collection<string, StrategyPlanReading>  $its */
    private function ahead(Knowledge $who, StrategyKeyResult $one, CarbonImmutable $today, Collection $its): Metric
    {
        $reader = $this->companies->answersOnNobodysBehalf() ? null : $this->companies->user();

        // What may come takes a permission of its own, wherever it is told.
        if ($reader !== null && ! CompanyAuthority::holdsForEntity($reader, Permissions::DASHBOARD_VIEW_FORECASTS, (int) $who->company->id)) {
            return Metric::missing(Unavailable::NOT_PERMITTED, ...MissingPermission::said(Permissions::DASHBOARD_VIEW_FORECASTS, $reader));
        }

        $adds = $one->measure === StrategyKeyResult::METRIC && MeasuredBy::adds($one->metric);

        if ($one->over === GoalSpan::DAY) {
            $months = $its->map(static fn (StrategyPlanReading $of): array => ['on' => $of->on_day->toDateString(), 'value' => Metric::fromKept($of->figure)->decimal()])->values()->all();
        } else {
            $end = GoalSpan::lastWholeMonth($today->subDay());
            $line = $this->figures->series($who->company, $one->metric, 'month', DateRange::of($end->startOfMonth()->subMonthsNoOverflow(self::MONTHS_READ - 1)->toDateString(), $end->toDateString()));
            $months = array_map(static fn (Figure $of): array => ['on' => $of->days->startDate(), 'value' => $of->metric->decimal()], $line);
        }

        return $this->forecast->of($months, $one->over, CarbonImmutable::parse($one->target_on), $today, $adds, $one->currency);
    }

    /** @param  array<string, mixed>|null  $kept */
    private static function kept(?array $kept): Metric
    {
        return $kept === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::fromKept($kept);
    }
}
