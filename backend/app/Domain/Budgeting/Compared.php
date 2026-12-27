<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What a planned amount and an actual one say of each other: the difference, its share, what is left, whether it is
 * welcome and how the period is going. One place for every page that lays a plan beside what happened.
 */
final class Compared
{
    /** Behind an even run-rate by more than this, past the half-way point, is "at risk". */
    private const AT_RISK_BEHIND_PERCENT = '-10';

    /**
     * @param  array<string, mixed>  $shape
     * @return array<string, mixed>
     */
    public static function of(Metric $planned, Metric $actual, string $direction, array $shape, int $alertAt): array
    {
        $share = $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent';

        if (! $planned->isAvailable() || ! $actual->isAvailable()) {
            $because = self::because($planned, $actual);

            return [
                'variance' => $because,
                'variance_percent' => $because,
                $share => $because,
                'remaining' => $because,
                'expected_to_date' => $because,
                'favourable' => null,
                'status' => 'unknown',
            ];
        }

        /** @var Money $plannedMoney */
        $plannedMoney = $planned->money();
        /** @var Money $actualMoney */
        $actualMoney = $actual->money();

        $variance = $actualMoney->minus($plannedMoney);
        $ratio = self::ratio($actualMoney, $plannedMoney)->asSureAs($planned, $actual);
        $expected = self::expectedToDate($plannedMoney, $shape);

        return [
            'variance' => Metric::ok($variance)->asSureAs($planned, $actual),
            'variance_percent' => self::percentOf($variance, $plannedMoney)->asSureAs($planned, $actual),
            $share => $ratio,
            'remaining' => Metric::ok($plannedMoney->minus($actualMoney))->asSureAs($planned, $actual),
            'expected_to_date' => $expected,
            'favourable' => self::isFavourable($direction, $variance),
            'status' => self::status($direction, $ratio, $actualMoney, $expected, $shape, $alertAt),
        ];
    }

    /**
     * Where this period sits relative to today.
     *
     * A finished period is judged on its final figure; one still running is judged against an even
     * run-rate, because a marketing budget 40% spent on the third of the month is not 40% spent.
     *
     * @return array<string, mixed>
     */
    public static function shape(string $periodType, string $from, string $to, ?CarbonImmutable $today = null): array
    {
        $today ??= BusinessTime::today();
        $start = CarbonImmutable::parse($from, BusinessTime::zone());
        $end = CarbonImmutable::parse($to, BusinessTime::zone());

        $totalDays = (int) $start->diffInDays($end) + 1;
        $elapsed = match (true) {
            $today->lessThan($start) => 0,
            $today->greaterThanOrEqualTo($end) => $totalDays,
            default => (int) $start->diffInDays($today) + 1,
        };

        return [
            'type' => $periodType,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'days_total' => $totalDays,
            'days_elapsed' => $elapsed,
            'is_complete' => $elapsed >= $totalDays,
            'is_future' => $elapsed === 0,
        ];
    }

    /**
     * What an even run-rate would have spent or earned by now.
     *
     * Straight-line, and labelled as such wherever it is published: real trading is seasonal, so
     * this answers "am I where an even month would put me", not "will I come in on budget". A
     * finished period has no "to date" — its expectation is the whole budget — and a period that
     * has not started has nothing to expect yet.
     */
    public static function expectedToDate(Money $planned, array $shape): Metric
    {
        if ((bool) $shape['is_future']) {
            return Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                'This period has not begun.',
                ['period_start' => $shape['start']],
                'لم تبدأ هذه الفترة بعد.',
            );
        }

        if ((bool) $shape['is_complete']) {
            return Metric::ok($planned, ['basis' => 'whole_period']);
        }

        $value = $planned->amount
            ->multipliedBy((string) $shape['days_elapsed'])
            ->dividedBy((string) $shape['days_total'], Money::SCALE, RoundingMode::HalfUp);

        return Metric::estimated(
            Money::of((string) $value, $planned->currency),
            'Straight-line: '.$shape['days_elapsed'].' of '.$shape['days_total'].' days of this period have passed.',
            ['basis' => 'straight_line', 'days_elapsed' => $shape['days_elapsed'], 'days_total' => $shape['days_total']],
            'خطّي: مضى '.$shape['days_elapsed'].' من '.$shape['days_total'].' يوماً من هذه الفترة.',
        );
    }

    /**
     * How the period is going, in one word.
     *
     * A spending budget is over when it is spent, at risk when it has passed its own alert share,
     * and on track otherwise. An earning budget is met when it is reached, at risk when it is more
     * than ten points behind an even run-rate with the period more than half gone, and on track
     * otherwise — the same threshold and the same half-way rule `TargetDetector` already applies to
     * sales targets, because two different answers to "is this behind" would be worse than either.
     */
    public static function status(
        string $direction,
        Metric $ratio,
        Money $actual,
        Metric $expected,
        array $shape,
        int $alertAt,
    ): string {
        if (! $ratio->isAvailable()) {
            return 'unknown';
        }

        $percent = BigDecimal::of((string) $ratio->decimal());
        $hundred = BigDecimal::of('100');

        if ($direction === BudgetMeasure::DIRECTION_SPEND) {
            /*
             * `over` at exactly 100 and not above it. A budget that has been spent is spent, and
             * the default alert share is 100 — "tell me when it is gone" — which would otherwise
             * fall into the warning band and be announced as "nearly spent" on the day it ran out.
             * With the default the warning band is empty and there is one alert, at 100, which is
             * what that setting asks for.
             */
            return match (true) {
                $percent->compareTo($hundred) >= 0 => 'over',
                $percent->compareTo(BigDecimal::of((string) $alertAt)) >= 0 => 'at_risk',
                default => 'on_track',
            };
        }

        if ($percent->compareTo($hundred) >= 0) {
            return 'met';
        }

        if ((bool) $shape['is_future'] || ! $expected->isAvailable()) {
            return 'on_track';
        }

        $expectedMoney = $expected->money();

        if ($expectedMoney === null || $expectedMoney->isZero()) {
            return 'on_track';
        }

        // Half the period must be gone before "behind" means anything: an empty first week is
        // normal, and an alert on it is noise an owner learns to ignore.
        if ((int) $shape['days_elapsed'] * 2 < (int) $shape['days_total']) {
            return 'on_track';
        }

        $pace = $actual->amount->minus($expectedMoney->amount)
            ->multipliedBy(100)
            ->dividedBy($expectedMoney->amount, 2, RoundingMode::HalfUp);

        return $pace->compareTo(BigDecimal::of(self::AT_RISK_BEHIND_PERCENT)) <= 0 ? 'at_risk' : 'on_track';
    }

    /** Whether a distance from plan is welcome: under it where the money is spent, over it where it is earned, and on it for both. */
    public static function isFavourable(string $direction, Money $variance): bool
    {
        return $direction === BudgetMeasure::DIRECTION_EARN ? ! $variance->isNegative() : ! $variance->isPositive();
    }

    /** `actual ÷ budget` as a percentage to two places, or why it cannot be taken. */
    public static function ratio(Money $actual, Money $planned): Metric
    {
        if ($planned->isZero()) {
            return Metric::unavailable(
                Unavailable::NO_TARGET_SET,
                'The budget for this period is zero, so there is no share of it to report.',
                detailAr: 'موازنة هذه الفترة صفر، فلا توجد نسبة تُحتسب منها.',
            );
        }

        return Metric::ok(
            $actual->amount
                ->multipliedBy(100)
                ->dividedBy($planned->amount, 2, RoundingMode::HalfUp),
            ['unit' => 'percent'],
        );
    }

    /** A money difference as a percentage of the plan. */
    public static function percentOf(Money $difference, Money $planned): Metric
    {
        if ($planned->isZero()) {
            return Metric::unavailable(
                Unavailable::NO_TARGET_SET,
                'The budget for this period is zero, so a variance has no percentage.',
                detailAr: 'موازنة هذه الفترة صفر، فلا يمكن التعبير عن الفرق بنسبة مئوية.',
            );
        }

        return Metric::ok(
            $difference->amount
                ->multipliedBy(100)
                ->dividedBy($planned->amount, 2, RoundingMode::HalfUp),
            ['unit' => 'percent'],
        );
    }

    /**
     * The reason a derived figure is absent, taken from whichever part is missing.
     *
     * The composite carries the component's own reason and not a generic one, for the reason
     * `TargetMetrics` gives: telling a reader no budget is set, when one is and the rate is
     * missing, points them at the wrong fix.
     */
    public static function because(Metric ...$parts): Metric
    {
        foreach ($parts as $part) {
            if (! $part->isAvailable()) {
                return self::withhold($part);
            }
        }

        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
    }

    public static function withhold(Metric $metric): Metric
    {
        return Metric::missingAs($metric, $metric->meta);
    }
}
