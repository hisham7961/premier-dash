<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\Anomaly;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * How much history a seasonal baseline needs before it is allowed to move a figure.
 *
 * The defect these tests were written for is worth stating plainly, because it is the failure
 * mode a robust statistic is supposed to be immune to. The baseline for a seasonal position was
 * the median of the observations at that position, and at exactly two cycles there are two
 * observations, so the "median" is their mean. A day that collapses then drags its own baseline
 * half-way down to meet it — and lifts the one partner it shares a position with by the same
 * amount. On a fortnight of a business trading 100 to 102 a day with one day shut, the detector
 * reported *two* anomalies: the shut day, against an invented baseline of 52.0000 that no day
 * in the series came near, and an ordinary 102.000 day beside it.
 *
 * Every expected figure below is worked by hand from the fixture, and the arithmetic is written
 * out where it is not obvious.
 */
final class SeasonalBaselineTest extends TestCase
{
    private AnomalyDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new AnomalyDetector;
    }

    /** @param list<int|string> $values */
    private function daily(array $values, string $start = '2026-06-01'): Series
    {
        $points = [];
        $date = new \DateTimeImmutable($start);

        foreach ($values as $value) {
            $points[$date->format('Y-m-d')] = (string) $value;
            $date = $date->modify('+1 day');
        }

        return Series::of($points);
    }

    /** @param list<int|string> $values */
    private function monthly(array $values, int $startYear = 2024): Series
    {
        $points = [];
        $year = $startYear;
        $month = 1;

        foreach ($values as $value) {
            $points[sprintf('%04d-%02d-01', $year, $month)] = (string) $value;

            if (++$month > 12) {
                $month = 1;
                $year++;
            }
        }

        return Series::of($points);
    }

    /** Fourteen days of 100 to 102, with the shop shut on the thirteenth. */
    private function fortnightWithOneCollapse(): Series
    {
        return $this->daily([100, 101, 102, 100, 101, 102, 100, 101, 102, 100, 101, 102, 2, 102]);
    }

    /**
     * A fortnight of a business trading seven days a week that took nothing on the last day.
     *
     * The takings cycle through five figures, so the fourteenth day is a Sunday whose only
     * partner — the seventh — took 1,080.000. Sorted, the thirteen trading days are 960 twice,
     * 1,000 three times, 1,040 twice, 1,080 three times and 1,150 three times, so the median is
     * the seventh of them, 1,040, and the median absolute deviation is 40.
     */
    private function fortnightWithOneDayAtNothing(): Series
    {
        return $this->daily([1000, 1080, 1150, 1040, 960, 1000, 1080, 1150, 1040, 960, 1000, 1080, 1150, 0]);
    }

    /**
     * A fortnight of a business shut on Friday and Saturday, the closed days present as zeros.
     *
     * This is the series the Outlook chart scans: the query engine fills the time axis so a
     * chart has no holes in it, so a day with no orders arrives as an available 0.000 rather
     * than as an absent bucket. 1 June 2026 is a Monday, so the zeros fall on the 5th, 6th,
     * 12th and 13th, and the ten trading days take 960.000 to 1,150.000.
     */
    private function fortnightWithTheWeekendShut(): Series
    {
        return $this->daily([1000, 1080, 1150, 1040, 0, 0, 960, 1000, 1080, 1150, 1040, 0, 0, 960]);
    }

    // -------------------------------------------------- the stated minimum

    #[Test]
    public function three_observations_per_position_is_the_stated_minimum(): void
    {
        // Three, because a median of two observations is their mean, and a mean is moved by
        // every point in it — including the outlier the detector exists to find. Three is the
        // fewest at which the middle value survives one bad observation.
        self::assertSame(3, AnomalyDetector::SEASON_OBSERVATIONS);
    }

    #[Test]
    public function two_cycles_are_not_enough_and_the_detector_says_which_it_did(): void
    {
        $fortnight = $this->fortnightWithOneCollapse();

        // Fourteen daily buckets is two weeks: two observations at each weekday.
        self::assertFalse($this->detector->removesSeason($fortnight, Grain::DAY));

        // Three weeks of the same pattern is three, and the season may be measured.
        $threeWeeks = $this->daily(array_merge(
            [100, 101, 102, 100, 101, 102, 100],
            [101, 102, 100, 101, 102, 2, 102],
            [100, 101, 102, 100, 101, 102, 100],
        ));
        self::assertTrue($this->detector->removesSeason($threeWeeks, Grain::DAY));
    }

    // ----------------------------------------- what the fortnight now says

    #[Test]
    public function the_one_collapsed_day_in_a_flat_fortnight_is_the_only_thing_reported(): void
    {
        $found = $this->detector->scan($this->fortnightWithOneCollapse(), Grain::DAY);

        self::assertCount(1, $found);
        self::assertSame('2026-06-13', $found[0]->bucket);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertSame('2', (string) $found[0]->observed);
    }

    #[Test]
    public function the_baseline_it_is_judged_against_is_a_figure_the_series_actually_reached(): void
    {
        // With no season removed the baseline is the median of the measured series. Sorted,
        // the fourteen values are 2, then 100 four times, 101 four times, 102 five times; the
        // two middle values are both 101, so the median is 101 — a figure this business
        // recorded four times, rather than the 52.0000 it never recorded at all.
        $found = $this->detector->scan($this->fortnightWithOneCollapse(), Grain::DAY);

        self::assertSame('101.0000', (string) $found[0]->expected);
        self::assertSame('-99.0000', (string) $found[0]->deviation);
        // 0.6745 × (2 − 101) ÷ 1, the median absolute deviation being exactly 1 here.
        self::assertSame('-66.78', (string) $found[0]->score);
    }

    #[Test]
    public function an_ordinary_day_is_never_reported_because_its_partner_collapsed(): void
    {
        $buckets = array_map(
            static fn (Anomaly $anomaly): string => $anomaly->bucket,
            $this->detector->scan($this->fortnightWithOneCollapse(), Grain::DAY),
        );

        // 2026-06-06 is the Saturday a week before the shut one. It took 102.000, which is the
        // most this business ever took, and it used to be reported as unusually *high*
        // against a baseline of 52.0000 — purely because its partner at the same weekday
        // position had collapsed and the two were averaged.
        self::assertNotContains('2026-06-06', $buckets);
    }

    // ---------------------------------------- the season still works above it

    #[Test]
    public function a_collapse_is_still_found_once_the_season_can_be_measured(): void
    {
        // Three weeks: each weekday has three observations, so the Saturday position is the
        // median of 102, 2 and 102 — which is 102. The collapse cannot move its own baseline
        // any more, so it is judged against what its own weekday normally takes.
        $threeWeeks = $this->daily(array_merge(
            [100, 101, 102, 100, 101, 102, 100],
            [101, 102, 100, 101, 102, 2, 102],
            [100, 101, 102, 100, 101, 102, 100],
        ));

        $found = $this->detector->scan($threeWeeks, Grain::DAY);

        self::assertCount(1, $found);
        self::assertSame('2026-06-13', $found[0]->bucket);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertSame('2', (string) $found[0]->observed);
    }

    #[Test]
    public function a_season_repeated_three_times_is_removed_and_reported_as_nothing(): void
    {
        // December is three times a normal month, three years running. Each position now has
        // three observations, the December median is 300 against an overall median of 100, so
        // the offset is 200 and every deseasonalised month is 100. A flat series has no
        // anomalies in it.
        $pattern = [100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 300];
        $series = $this->monthly([...$pattern, ...$pattern, ...$pattern]);

        self::assertTrue($this->detector->removesSeason($series, Grain::MONTH));
        self::assertSame([], $this->detector->scan($series, Grain::MONTH));
    }

    // ---------------------------------- positions follow the date, not the index

    #[Test]
    public function a_weekday_keeps_its_position_when_the_closed_days_are_absent(): void
    {
        // A business shut on Friday and Saturday. The caller leaves those buckets out — a day
        // the shop was closed is not a day it sold nothing — so the series is no longer one
        // row per calendar day. Keyed by array position, the Sunday of week two would land on
        // the Friday slot of week one and the season would be meaningless. Keyed by the
        // bucket's own date, every Sunday is still a Sunday.
        $points = [];
        $date = new \DateTimeImmutable('2026-06-07'); // A Sunday.
        $byWeekday = ['Sun' => 500, 'Mon' => 600, 'Tue' => 700, 'Wed' => 800, 'Thu' => 900];

        for ($day = 0; $day < 28; $day++) {
            $name = $date->format('D');

            if (isset($byWeekday[$name])) {
                $points[$date->format('Y-m-d')] = (string) $byWeekday[$name];
            }

            $date = $date->modify('+1 day');
        }

        $series = Series::of($points);

        self::assertSame(20, $series->count());
        // Four observations at each of the five trading weekdays.
        self::assertTrue($this->detector->removesSeason($series, Grain::DAY));
        // Every week is identical, so once the weekday season is removed there is nothing
        // left to be surprised by. Under index-based positions the weekdays shuffle every
        // week and the series looks wildly irregular instead.
        self::assertSame([], $this->detector->scan($series, Grain::DAY));
    }

    // ------------------------------------------ a zero is a measurement too

    #[Test]
    public function a_day_the_business_took_nothing_is_the_finding_and_not_a_silence(): void
    {
        // The one bucket a scan must never drop. A shop that trades every day and takes
        // 0.000 on one of them has had the worst day in the series, and a scan that answers
        // nothing at all on it leaves the screen reading "nothing unusual happened" — the
        // failure this class exists to prevent.
        $found = $this->detector->scan($this->fortnightWithOneDayAtNothing(), Grain::DAY);

        self::assertCount(1, $found);
        self::assertSame('2026-06-14', $found[0]->bucket);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertSame('0', (string) $found[0]->observed);
        // 0.6745 × (0 − 1,040) ÷ 40, the two figures worked out over the fixture above.
        self::assertSame('1040.0000', (string) $found[0]->expected);
        self::assertSame('-17.54', (string) $found[0]->score);
    }

    #[Test]
    public function the_days_of_the_week_the_shop_is_always_shut_are_not_four_findings(): void
    {
        // The same zero, four times, on the two weekdays it falls on every week. Reported, it
        // is four cards saying the shop was shut on the days it is shut every week — and each
        // of them names an expected 1,000.000 the business was never going to take on a
        // Friday. A fortnight is two observations per weekday, one short of the minimum at
        // which a seasonal baseline may be computed, so nothing above this decides the case.
        $fortnight = $this->fortnightWithTheWeekendShut();

        self::assertFalse($this->detector->removesSeason($fortnight, Grain::DAY));
        self::assertSame([], $this->detector->scan($fortnight, Grain::DAY));
    }

    #[Test]
    public function a_third_week_of_the_same_closures_still_reports_nothing(): void
    {
        // Three weeks is three observations per weekday, so the season may be measured and the
        // Friday position's baseline is the 0.000 it has always been. The two routes to
        // silence have to agree, because the reader cannot see which one was taken: the rule
        // above is what the seasonal baseline concludes, applied where there is not yet enough
        // history to compute one.
        $threeWeeks = $this->daily([
            1000, 1080, 1150, 1040, 0, 0, 960,
            1000, 1080, 1150, 1040, 0, 0, 960,
            1000, 1080, 1150, 1040, 0, 0, 960,
        ]);

        self::assertTrue($this->detector->removesSeason($threeWeeks, Grain::DAY));
        self::assertSame([], $this->detector->scan($threeWeeks, Grain::DAY));
    }

    #[Test]
    public function one_closed_weekday_among_many_open_ones_is_still_reported(): void
    {
        // The rule is about a position whose figures are usually nothing, not about zeros in
        // general. A single shut Saturday in a fortnight whose other Saturday traded is one
        // closure the series gives no precedent for, and it is reported — against the median
        // of the fortnight, which is what the card says it was measured against.
        $found = $this->detector->scan(
            $this->daily([1000, 1080, 1150, 1040, 960, 0, 1000, 1080, 1150, 1040, 960, 1000, 1080, 1150]),
            Grain::DAY,
        );

        self::assertCount(1, $found);
        self::assertSame('2026-06-06', $found[0]->bucket);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
    }

    #[Test]
    public function two_quiet_days_on_a_weekday_the_business_trades_are_two_findings(): void
    {
        // The rule asks the majority at a position, not a count of its zeros, and the
        // difference is a whole finding. Five weeks from a Monday, shut every Friday and
        // Saturday; two of the five Mondays took nothing and the other three traded. Counting
        // zeros marked Monday shut on the strength of those two alone and reported neither —
        // from this card and the Outlook rings at once, because the rule sits in the one place
        // both callers share. The median of the five Mondays is 1000.000, which is a figure the
        // business does take on a Monday, so nothing is not what a Monday here records and both
        // quiet ones are reported against it.
        $found = $this->detector->scan(
            $this->daily([
                1000, 1080, 1150, 1040, 0, 0, 960,
                0, 1000, 1080, 1150, 0, 0, 1040,
                0, 960, 1000, 1080, 0, 0, 1150,
                1040, 960, 1000, 1080, 0, 0, 1150,
                1000, 1080, 1150, 1040, 0, 0, 960,
            ]),
            Grain::DAY,
        );

        self::assertSame(
            ['2026-06-08', '2026-06-15'],
            array_map(static fn (Anomaly $a): string => $a->bucket, $found),
        );
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertSame(Anomaly::LOW, $found[1]->direction);

        // Against the Monday baseline, not the median of the five weeks: the card says which,
        // and a reader who opens 2026-06-08 is comparing it with the other Mondays.
        self::assertSame('1000.0000', (string) $found[0]->expected);
        self::assertSame('-16.86', (string) $found[0]->score);

        // And the three Mondays that traded are not findings for sitting on that baseline,
        // which is the failure the count rule traded this one away to avoid.
        self::assertCount(2, $found);
    }

    // ----------------------------------------------- the materiality floor

    #[Test]
    public function a_flicker_on_an_otherwise_identical_series_is_not_an_event(): void
    {
        // Eleven identical months make the median absolute deviation zero, so the spread falls
        // back to the mean deviation. In that branch the score is 0.7979 × n whatever the gap
        // is — 9.57 for twelve buckets, against a threshold of 3.5 — so a difference of one
        // thousandth of a dinar used to be reported in the same breath as a tripling.
        $flicker = $this->monthly([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, '100.001']);

        self::assertSame([], $this->detector->scan($flicker, Grain::MONTH));

        // The floor is a stated share of the median: 1% of 100.000 is 1.000, so 100.500 is
        // still beneath it and 102.000 clears it.
        $beneath = $this->monthly([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, '100.500']);
        self::assertSame([], $this->detector->scan($beneath, Grain::MONTH));

        $above = $this->monthly([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 102]);
        self::assertCount(1, $this->detector->scan($above, Grain::MONTH));
    }

    #[Test]
    public function the_shock_the_fallback_exists_for_is_still_reported(): void
    {
        // The case the mean-deviation fallback was written for: eleven identical months and
        // one at three times the rest. 200.000 against a median of 100.000 is two hundred
        // times the 1% floor, so nothing about the floor touches it.
        $found = $this->detector->scan(
            $this->monthly([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 300]),
            Grain::MONTH,
        );

        self::assertCount(1, $found);
        self::assertSame('2024-12-01', $found[0]->bucket);
        self::assertSame('300', (string) $found[0]->observed);
    }
}
