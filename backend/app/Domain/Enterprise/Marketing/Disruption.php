<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * A budget that was changed sharply, or again and again, and how the days went before, during and after.
 *
 * Pure: changes and days in, a comparison out. The days of a change itself are in none of the spans, since part of them
 * went the old way. Every day is compared with the same weekday of the days before the first change, so a span that ends
 * in the middle of a week is no better or worse for that. What it finds went together in time; why, and how long
 * anything takes to come back, cannot be known from it and is not said.
 */
final class Disruption
{
    /** Out of a hundred: a smaller change than this is what everybody does each week. */
    public const SHARP = 30;

    /** Days between two changes that are still one episode. */
    public const TOGETHER = 14;

    /** Days a span looks at, and the fewest that carry a comparison. */
    public const LONGEST = 28;

    public const SHORTEST = 7;

    /** Claimed orders in a span and in what it is compared with. Fewer move by themselves. */
    public const LEAST_CLAIMS = 30;

    /** Out of a hundred: less than this is told as hardly different. */
    public const MOVED = 15;

    public const TOO_LITTLE = 'too_little';

    public const HARDLY = 'hardly';

    public const WENT_TOGETHER = 'went_together';

    /** What can be added up over days; the others follow from these. */
    public const ADDED = ['ad_spend', 'attributed_orders', 'attributed_revenue', 'ad_impressions', 'ad_clicks'];

    /**
     * @param  list<array{day: string, was: string, is: string}>  $changes  of one thing in one currency, the oldest first
     * @param  array<string, array<string, Metric>>  $days  what each day told, by day and figure; a day that is not known is not in it
     * @param  string  $until  the last day that is whole and will not be corrected any more
     * @return list<Disrupted>
     */
    public static function of(array $changes, array $days, string $until): array
    {
        $found = [];

        foreach (self::episodes($changes) as $nth => [$episode, $before]) {
            $next = self::episodes($changes)[$nth + 1][0][0]['day'] ?? null;
            $found[] = self::look($episode, $before, $next, $days, $until);
        }

        return $found;
    }

    /**
     * Sharp changes, and those that are sharp only together: a budget cut in four steps was cut all the same.
     *
     * @param  list<array{day: string, was: string, is: string}>  $changes
     * @return list<array{0: non-empty-list<array{day: string, was: string, is: string}>, 1: ?string}> with the day of the change before it
     */
    private static function episodes(array $changes): array
    {
        $groups = [];

        foreach ($changes as $change) {
            $last = array_key_last($groups);

            if ($last !== null && self::apart(end($groups[$last])['day'], $change['day']) <= self::TOGETHER) {
                $groups[$last][] = $change;
            } else {
                $groups[] = [$change];
            }
        }

        $found = [];

        foreach ($groups as $nth => $group) {
            $levels = [$group[0]['was'], ...array_column($group, 'is')];
            $isSharp = false;

            foreach ($levels as $at => $one) {
                foreach (array_slice($levels, $at + 1) as $other) {
                    $isSharp = $isSharp || self::percent($one, $other)?->abs()->isGreaterThanOrEqualTo(self::SHARP) === true || BigDecimal::of($one)->isZero();
                }
            }

            if ($isSharp) {
                $found[] = [$group, $nth === 0 ? null : end($groups[$nth - 1])['day']];
            }
        }

        return $found;
    }

    /**
     * @param  non-empty-list<array{day: string, was: string, is: string}>  $episode
     * @param  array<string, array<string, Metric>>  $days
     */
    private static function look(array $episode, ?string $before, ?string $next, array $days, string $until): Disrupted
    {
        [$first, $last] = [$episode[0]['day'], end($episode)['day']];
        $ground = self::span($before === null ? null : self::plus($before, 1), self::plus($first, -1), $days, fromTheEnd: true);
        $spans = [];

        if ($last !== $first) {
            $spans['during'] = self::span(self::plus($first, 1), min(self::plus($last, -1), $until), array_diff_key($days, array_flip(array_column($episode, 'day'))), whole: false);
        }

        $spans['after'] = self::span(self::plus($last, 1), min($until, $next === null ? $until : self::plus($next, -1)), $days);
        $told = [];

        foreach ($spans as $name => $span) {
            $told[$name] = self::beside($span, $ground, $days);
        }

        return new Disrupted($episode, $before !== null && self::apart($before, $first) <= self::LONGEST, $ground === [] ? null : [$ground[0], end($ground)], $told);
    }

    /**
     * The known days between two, no more than four weeks and by whole weeks where there is at least one.
     *
     * @param  array<string, mixed>  $days
     * @return list<string>
     */
    private static function span(?string $from, string $to, array $days, bool $fromTheEnd = false, bool $whole = true): array
    {
        $known = array_values(array_filter(array_keys($days), static fn (string $day): bool => ($from === null || $day >= $from) && $day <= $to));
        sort($known);
        $many = min(count($known), self::LONGEST);
        $many = $whole && $many >= self::SHORTEST ? $many - $many % 7 : $many;

        return $many === 0 ? [] : ($fromTheEnd ? array_slice($known, -$many) : array_slice($known, 0, $many));
    }

    /**
     * @param  list<string>  $span
     * @param  list<string>  $ground
     * @param  array<string, array<string, Metric>>  $days
     * @return array{from: ?string, to: ?string, days: int, of: array<string, Metric>, against: array<string, Metric>, moved: array<string, ?BigDecimal>, verdict: string}
     */
    private static function beside(array $span, array $ground, array $days): array
    {
        $same = [];

        foreach ($ground as $day) {
            $same[self::weekday($day)][] = $day;
        }

        $of = $against = [];
        $compared = array_values(array_filter($span, static fn (string $day): bool => isset($same[self::weekday($day)])));

        foreach (self::ADDED as $figure) {
            $of[$figure] = Pooled::ratio(Pooled::sum(array_map(static fn (string $day): Metric => $days[$day][$figure] ?? self::untold(), $compared)), Metric::ok(max(1, count($compared))));
            // A weekday that stands three times in the days before counts as the middle of the three.
            $against[$figure] = Pooled::ratio(Pooled::sum(array_map(static fn (string $day): Metric => Pooled::ratio(
                Pooled::sum(array_map(static fn (string $one): Metric => $days[$one][$figure] ?? self::untold(), $same[self::weekday($day)])), Metric::ok(count($same[self::weekday($day)])),
            ), $compared)), Metric::ok(max(1, count($compared))));
        }

        foreach ([&$of, &$against] as &$side) {
            $side['ad_cost_per_claimed_order'] = Pooled::ratio($side['ad_spend'], $side['attributed_orders']);
            $side['platform_roas'] = Pooled::ratio($side['attributed_revenue'], $side['ad_spend']);
            $side['ad_click_rate'] = Pooled::ratio($side['ad_clicks'], $side['ad_impressions'], 100);
        }

        unset($side);
        $moved = array_map(static fn (string $figure): ?BigDecimal => Pooled::moved($against[$figure], $of[$figure]), array_combine(array_keys($of), array_keys($of)));
        $claims = static fn (Metric $aDay): BigDecimal => BigDecimal::of($aDay->decimal() ?? '0')->multipliedBy(count($compared));
        $isEnough = count($compared) >= self::SHORTEST && count($ground) >= self::SHORTEST
            && $claims($of['attributed_orders'])->plus($claims($against['attributed_orders']))->isGreaterThanOrEqualTo(2 * self::LEAST_CLAIMS);
        $isApart = array_any(['attributed_orders', 'ad_cost_per_claimed_order'], static fn (string $figure): bool => $moved[$figure]?->abs()->isGreaterThanOrEqualTo(self::MOVED) === true);

        return [
            'from' => $compared[0] ?? null, 'to' => $compared === [] ? null : end($compared), 'days' => count($compared), 'of' => $of, 'against' => $against, 'moved' => $moved,
            'verdict' => match (true) {
                ! $isEnough => self::TOO_LITTLE, $isApart => self::WENT_TOGETHER, default => self::HARDLY
            },
        ];
    }

    /** By how many of a hundred, to a tenth. Null from nought, where every change is without measure. */
    public static function percent(string $was, string $is): ?BigDecimal
    {
        $from = BigDecimal::of($was);

        return $from->isZero() ? null : BigDecimal::of($is)->minus($from)->multipliedBy(100)->dividedBy($from, 1, RoundingMode::HalfUp);
    }

    /** What a day is that was read and tells of nothing: the campaign stood still. @return array<string, Metric> */
    public static function stoodStill(string $currency): array
    {
        return ['ad_spend' => Metric::ok(Money::zero($currency)), 'attributed_orders' => Metric::ok(0), 'attributed_revenue' => Metric::ok(Money::zero($currency)), 'ad_impressions' => Metric::ok(0), 'ad_clicks' => Metric::ok(0)];
    }

    private static function untold(): Metric
    {
        return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
    }

    private static function plus(string $day, int $days): string
    {
        return CarbonImmutable::parse($day, 'UTC')->addDays($days)->toDateString();
    }

    private static function apart(string $one, string $other): int
    {
        return (int) CarbonImmutable::parse($one, 'UTC')->diffInDays(CarbonImmutable::parse($other, 'UTC'), true);
    }

    private static function weekday(string $day): int
    {
        return CarbonImmutable::parse($day, 'UTC')->dayOfWeekIso;
    }
}
