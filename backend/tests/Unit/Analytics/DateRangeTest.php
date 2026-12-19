<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Grain;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The windows every "vs. previous period" figure is measured against.
 *
 * A comparison window that overlaps the current period compares a period partly against
 * itself, which inflates or flattens growth for no reason the reader can see.
 */
final class DateRangeTest extends TestCase
{
    #[Test]
    public function a_custom_range_covers_the_same_instants_as_the_matching_preset(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-30 23:00:00', 'Asia/Kuwait'));

        $preset = DateRange::preset('month_to_date');
        $custom = DateRange::of('2026-06-01', '2026-06-30');

        self::assertSame($preset->utcStart()->toDateTimeString(), $custom->utcStart()->toDateTimeString());
        self::assertSame($preset->utcEndExclusive()->toDateTimeString(), $custom->utcEndExclusive()->toDateTimeString());
        self::assertSame('2026-05-31 21:00:00', $custom->utcStart()->toDateTimeString());
        self::assertSame('2026-06-30 21:00:00', $custom->utcEndExclusive()->toDateTimeString());

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function the_previous_month_window_does_not_run_into_the_current_one(): void
    {
        // 31 March is the case that breaks: 31 days back-dated into a 28-day February ran to
        // 3 March, so three days of March were counted as last month's trading.
        $range = DateRange::of('2027-03-01', '2027-03-31', 'this_month');
        $previous = $range->previous();

        self::assertSame('2027-02-01', $previous->startDate());
        self::assertSame('2027-02-28', $previous->endDate());
    }

    #[Test]
    public function no_month_of_any_year_compares_against_part_of_itself(): void
    {
        foreach (['this_month', 'month_to_date'] as $preset) {
            foreach (range(1, 12) as $month) {
                $start = CarbonImmutable::create(2028, $month, 1, 0, 0, 0, 'Asia/Kuwait');
                $range = DateRange::of($start, $start->endOfMonth(), $preset);
                $previous = $range->previous();

                self::assertTrue(
                    $previous->end->lessThan($range->start),
                    sprintf(
                        '%s for %s compares against %s – %s, which reaches into the period itself.',
                        $preset,
                        $start->format('F Y'),
                        $previous->startDate(),
                        $previous->endDate(),
                    ),
                );
            }
        }
    }

    #[Test]
    public function a_leap_year_does_not_compare_against_its_own_first_day(): void
    {
        $range = DateRange::of('2028-01-01', '2028-12-31', 'this_year');
        $previous = $range->previous();

        self::assertSame('2027-01-01', $previous->startDate());
        self::assertSame('2027-12-31', $previous->endDate());
    }

    #[Test]
    public function a_part_month_still_compares_against_the_same_days_of_the_month_before(): void
    {
        $range = DateRange::of('2027-03-01', '2027-03-09', 'month_to_date');
        $previous = $range->previous();

        self::assertSame('2027-02-01', $previous->startDate());
        self::assertSame('2027-02-09', $previous->endDate());
        self::assertSame(9, $previous->days());
    }

    /**
     * One ladder, not two.
     *
     * `DateRange::granularity()` used to carry a four-rung copy whose week rung ran to 370 days,
     * while `Grain::suggest()` moved to month at 181. For every range between the two,
     * `last_365_days` was fifty-two weekly points to the dashboard trend and the assistant's
     * stated granularity, and twelve monthly ones to the Statistics Centre, the report
     * definitions and the forecast — the same days, the same engine, two answers.
     */
    #[Test]
    public function the_range_and_the_grain_vocabulary_agree_on_every_length(): void
    {
        $disagreed = [];

        foreach ([1, 2, 3, 31, 62, 63, 180, 181, 200, 300, 365, 370, 371, 800, 801, 1000, 2400, 2401, 4000] as $days) {
            $range = DateRange::of('2026-01-01', CarbonImmutable::parse('2026-01-01')->addDays($days - 1)->toDateString(), 'custom');

            self::assertSame($days, $range->days(), "fixture length for {$days}");

            if ($range->granularity() !== Grain::suggest($range)) {
                $disagreed[] = "{$days} days: range says {$range->granularity()}, grain says ".Grain::suggest($range);
            }
        }

        self::assertSame([], $disagreed);
    }

    /** The rung that caught it: a year reads as months, not weeks. */
    #[Test]
    public function a_year_long_range_is_bucketed_by_month(): void
    {
        self::assertSame('month', DateRange::of('2026-01-01', '2026-12-31', 'this_year')->granularity());
        self::assertSame('week', DateRange::of('2026-01-01', '2026-06-29', 'custom')->granularity());
        self::assertSame('quarter', DateRange::of('2024-01-01', '2026-12-31', 'custom')->granularity());
    }

    /**
     * Every rung the ladder can return is a bucket the trend query knows how to walk.
     *
     * `SalesMetrics` matched hour, week and month and let everything else fall to `default =>
     * 'day'`. Once the ladder could return quarter and year, that fall-through would have
     * bucketed a three-year range into a thousand daily points.
     */
    #[Test]
    public function every_rung_of_the_ladder_is_a_bucket_the_trend_query_names(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3).'/app/Domain/Analytics/Kpi/SalesMetrics.php');
        $unnamed = [];

        foreach (Grain::all() as $grain) {
            if (! str_contains($source, "'{$grain}' => '{$grain}'") && $grain !== 'day') {
                $unnamed[] = $grain;
            }
        }

        self::assertSame([], $unnamed, 'a grain the range can return but the trend query does not name falls to daily buckets');
    }
}
