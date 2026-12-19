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
 * What counts as unusual, and — more importantly — what does not.
 *
 * The expensive failure in a detector like this is not the anomaly it misses; it is the three
 * it reports every month until the owner stops reading them. Most of these tests are
 * therefore about silence: a seasonal December, a steadily growing business and a quiet
 * series must all produce nothing at all.
 */
final class AnomalyDetectorTest extends TestCase
{
    private AnomalyDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new AnomalyDetector;
    }

    /** @param list<int|string> $values */
    private function monthly(array $values, int $startYear = 2024): Series
    {
        $points = [];
        $year = $startYear;
        $month = 1;

        foreach ($values as $value) {
            $points[sprintf('%04d-%02d-01', $year, $month)] = (string) $value;
            $month++;

            if ($month > 12) {
                $month = 1;
                $year++;
            }
        }

        return Series::of($points);
    }

    #[Test]
    public function one_month_far_from_the_rest_is_reported(): void
    {
        $series = $this->monthly([100, 102, 98, 101, 99, 103, 97, 500, 100, 102, 98, 101]);

        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertCount(1, $found);
        self::assertSame('2024-08-01', $found[0]->bucket);
        self::assertSame(Anomaly::HIGH, $found[0]->direction);
        self::assertSame('500', (string) $found[0]->observed);
        self::assertTrue($found[0]->deviation->isPositive());
    }

    #[Test]
    public function a_collapse_is_reported_as_readily_as_a_spike(): void
    {
        $series = $this->monthly([100, 102, 98, 101, 99, 103, 97, 2, 100, 102, 98, 101]);

        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertCount(1, $found);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertTrue($found[0]->deviation->isNegative());
    }

    #[Test]
    public function the_outlier_does_not_raise_the_bar_until_it_clears_it(): void
    {
        // The whole reason for a median and a MAD rather than a mean and a standard
        // deviation. Here the single 5,000 is 40 times the typical month: it drags a mean to
        // roughly 500 and inflates a standard deviation past 1,300, which is wide enough to
        // swallow the very point being looked for. The robust pair barely move.
        $series = $this->monthly([100, 102, 98, 101, 99, 103, 97, 5000, 100, 102, 98, 101]);

        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertCount(1, $found);
        self::assertSame('5000', (string) $found[0]->observed);

        $values = array_map(static fn ($value): float => (float) (string) $value, $series->values());
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(static fn (float $v): float => ($v - $mean) ** 2, $values)) / count($values);
        $naiveScore = (5000 - $mean) / sqrt($variance);

        // Under mean-and-sigma this point scores about 3.3 and would be missed at the usual
        // threshold of 3.5. Under the robust pair it scores in the hundreds.
        self::assertLessThan(3.5, $naiveScore);
        self::assertGreaterThan(100.0, (float) (string) $found[0]->score);
    }

    #[Test]
    public function a_season_the_business_has_every_year_is_not_a_surprise(): void
    {
        // December is three times a normal month, three years over. A detector without a
        // season reports all three Decembers; this one reports none of them.
        //
        // Three and not two, which is what this fixture used to hold. Two observations at a
        // position make the position's median their mean, and a mean is moved by the outlier
        // the scan exists to find — see `AnomalyDetector::SEASON_OBSERVATIONS` and
        // `SeasonalBaselineTest`, where a fortnight with one day shut used to report an
        // ordinary day against a baseline of 52.0000 that the business never recorded. The
        // season is now left in below three cycles, so this series has to carry three to be
        // about seasonality rather than about the guard.
        $pattern = [100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 300];
        $series = $this->monthly([...$pattern, ...$pattern, ...$pattern]);

        self::assertTrue($this->detector->removesSeason($series, Grain::MONTH));
        self::assertSame([], $this->detector->scan($series, Grain::MONTH));
    }

    #[Test]
    public function a_season_seen_only_once_is_not_yet_a_season(): void
    {
        // One year of history and one large December. It could be a season; it could be a
        // one-off. The detector does not get to decide, so it reports the bucket and leaves
        // the judgement to someone who knows the business.
        $series = $this->monthly([100, 101, 99, 102, 98, 103, 97, 104, 96, 105, 95, 300]);

        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertCount(1, $found);
        self::assertSame('2024-12-01', $found[0]->bucket);
    }

    #[Test]
    public function steady_growth_is_not_an_anomaly(): void
    {
        $series = $this->monthly(array_map(static fn (int $i): int => 1000 + $i * 50, range(0, 15)));

        // Every month is a record, and none of them is a surprise. A detector that cannot
        // tell growth from an event is one nobody will leave switched on.
        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertLessThanOrEqual(0, count($found));
    }

    #[Test]
    public function a_series_that_barely_moves_reports_nothing_rather_than_everything(): void
    {
        // Identical months: the typical deviation is zero, and dividing by it would make the
        // first flicker an infinite surprise.
        $series = $this->monthly(array_fill(0, 12, 400));

        self::assertSame([], $this->detector->scan($series, Grain::MONTH));
    }

    #[Test]
    public function too_little_history_reports_nothing_rather_than_guessing(): void
    {
        $series = $this->monthly([100, 100, 100, 900, 100]);

        self::assertSame([], $this->detector->scan($series, Grain::MONTH));
        self::assertSame(8, AnomalyDetector::FLOOR);
    }

    #[Test]
    public function the_threshold_can_be_tightened_or_loosened_by_the_reader(): void
    {
        // A genuinely variable business: months between 80 and 130, and one of 160. The
        // median is 106.5 and the median deviation 17.5, so 160 scores 0.6745 × 53.5 ÷ 17.5
        // — about 2.06. Notable, and well short of extraordinary.
        $series = $this->monthly([80, 120, 90, 130, 85, 125, 95, 160, 88, 122, 92, 118]);

        self::assertSame([], $this->detector->scan($series, Grain::MONTH));

        $loosened = $this->detector->scan($series, Grain::MONTH, '2');

        self::assertCount(1, $loosened);
        self::assertSame('2024-08-01', $loosened[0]->bucket);
        self::assertSame('2.06', (string) $loosened[0]->score);
    }

    #[Test]
    public function a_quiet_series_with_one_shock_is_still_reported(): void
    {
        // Eleven identical months make the median deviation zero, which is where a modified
        // z-score is undefined. Reporting nothing here would be the one failure nobody would
        // forgive, so the spread falls back to a mean and the month is found.
        $series = $this->monthly([100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100, 300]);

        $found = $this->detector->scan($series, Grain::MONTH);

        self::assertCount(1, $found);
        self::assertSame('2024-12-01', $found[0]->bucket);
        self::assertSame('300', (string) $found[0]->observed);
    }

    #[Test]
    public function an_anomaly_states_the_figure_the_baseline_and_the_gap_but_never_a_cause(): void
    {
        $series = $this->monthly([100, 102, 98, 101, 99, 103, 97, 500, 100, 102, 98, 101]);
        $payload = $this->detector->scan($series, Grain::MONTH)[0]->jsonSerialize();

        // `spread_basis` and `gap_share_percent` are asserted here rather than left out, which
        // strengthens this: a reader of the payload could not tell which spread the score was
        // divided by, and in the fallback branch that is the difference between a statistic and
        // a restatement of the bucket count.
        self::assertSame(
            ['bucket', 'direction', 'observed', 'expected', 'deviation', 'score', 'spread_basis', 'gap_share_percent'],
            array_keys($payload),
        );
        self::assertSame('500', $payload['observed']);
        self::assertSame('100.5000', $payload['expected']);
        self::assertSame('399.5000', $payload['deviation']);
        self::assertSame(Anomaly::MEDIAN_ABSOLUTE_DEVIATION, $payload['spread_basis']);
        // No field here says why, and none ever should: the brief forbids inferring a cause
        // from a correlation, and an unusual month is a question rather than an answer.
    }

    #[Test]
    public function the_fallback_branch_does_not_publish_a_score_that_cannot_tell_a_flicker_from_a_tripling(): void
    {
        /*
         * Where more than half the buckets are identical the median absolute deviation is zero and
         * the spread falls back to the mean absolute deviation. With exactly one of n buckets
         * differing by g, that mean is g/n, so the score is 0.7979 × g ÷ (g/n) = 0.7979n — 9.57 at
         * twelve buckets, whatever g is. A one per cent flicker and a tripling scored 9.57 alike,
         * beside a stated threshold of 3.5 and a method sentence naming the median deviation.
         */
        $flicker = $this->detector->scan($this->monthly([100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 101000]), Grain::MONTH);
        $tripling = $this->detector->scan($this->monthly([100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 300000]), Grain::MONTH);

        self::assertCount(1, $flicker);
        self::assertCount(1, $tripling);

        foreach ([$flicker[0], $tripling[0]] as $found) {
            $payload = $found->jsonSerialize();

            // The spread that was actually used is named, on the object and in the payload.
            self::assertSame(Anomaly::MEAN_ABSOLUTE_DEVIATION, $found->spreadBasis);
            self::assertSame(Anomaly::MEAN_ABSOLUTE_DEVIATION, $payload['spread_basis']);
            // And the score is withheld, because in this branch it measures the bucket count.
            self::assertNull($payload['score']);
        }

        // What is published instead does discriminate: one per cent against two hundred.
        self::assertSame('1.00', $flicker[0]->jsonSerialize()['gap_share_percent']);
        self::assertSame('200.00', $tripling[0]->jsonSerialize()['gap_share_percent']);
    }

    // ─── §15, FOR-01: nothing is not a baseline ───

    /** @param list<int|string> $values */
    private function daily(array $values, string $from = '2025-01-06'): Series
    {
        $points = [];
        $date = new \DateTimeImmutable($from);

        foreach ($values as $value) {
            $points[$date->format('Y-m-d')] = (string) $value;
            $date = $date->modify('+1 day');
        }

        return Series::of($points);
    }

    #[Test]
    public function a_period_that_is_mostly_closed_has_no_typical_figure_to_compare_against(): void
    {
        // Nine trading days in a month that is otherwise shut — a seasonal business between
        // seasons, a branch mid-refit. The median of the series is nothing, and the one large
        // day used to be reported against "a typical 0.0000": the absence of a baseline wearing
        // the shape of a measurement, which is exactly what §15 forbids.
        $series = $this->monthly([0, 0, 0, 0, 0, 0, 0, 1000, 0, 0, 0, 5000]);

        self::assertFalse($this->detector->hasBaseline($series, Grain::MONTH));
        self::assertSame([], $this->detector->scan($series, Grain::MONTH));
    }

    #[Test]
    public function no_finding_is_ever_reported_against_nothing(): void
    {
        $against = [];

        foreach ([
            [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 9000],
            [0, 0, 0, 0, 0, 0, 0, 100, 0, 0, 0, 5000],
            [0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0],
        ] as $case) {
            foreach ($this->detector->scan($this->monthly($case), Grain::MONTH) as $found) {
                $against[] = $found->observed.' against a typical '.$found->expected;
            }
        }

        // Listed rather than counted, so a failure names the card the owner would have read.
        self::assertSame([], $against);
    }

    #[Test]
    public function a_business_that_trades_most_days_still_has_one(): void
    {
        // The guard has to be narrow. A fortnight with both weekends shut is mostly trading,
        // and the Saturday collapse in the middle of it is still the finding worth showing.
        $series = $this->daily([
            1000, 1050, 980, 1020, 990, 0, 0,
            1010, 1040, 995, 1030, 20, 0, 0,
        ]);

        self::assertTrue($this->detector->hasBaseline($series, Grain::DAY));

        $found = $this->detector->scan($series, Grain::DAY);

        self::assertNotSame([], $found, 'the collapse on the 17th should still be reported');
        self::assertSame('2025-01-17', $found[0]->bucket);
        self::assertSame(Anomaly::LOW, $found[0]->direction);
        self::assertFalse($found[0]->expected->isZero());
    }

    #[Test]
    public function too_little_history_is_not_reported_as_a_missing_baseline(): void
    {
        // Below the floor there is nothing to say either way, and the caller already has a
        // sentence for that. `hasBaseline` must not claim a baseline it never looked for.
        self::assertFalse($this->detector->hasBaseline($this->monthly([100, 102, 98]), Grain::MONTH));
    }
}
