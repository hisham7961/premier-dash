<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Analytics\Support\DateRange;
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
}
