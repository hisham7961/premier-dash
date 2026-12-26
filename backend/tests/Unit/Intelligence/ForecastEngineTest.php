<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\Accuracy;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The arithmetic of a projection, against series whose right answer is known by construction.
 *
 * Every expected figure below was computed by hand or is exact by the shape of the input: a
 * line projected from a line, a season projected from a season, a mean from numbers that
 * average cleanly. A forecast test that asserts "close enough" proves nothing, so none here
 * does — where the method is exact, the assertion is exact.
 */
final class ForecastEngineTest extends TestCase
{
    private ForecastEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new ForecastEngine;
    }

    /** Consecutive months from January 2025, each 100 more than the last: 1000, 1100, … */
    private function straightLine(int $months = 12, int $start = 1000, int $step = 100): Series
    {
        return $this->monthly(
            array_map(static fn (int $index): int => $start + $index * $step, range(0, $months - 1)),
            startYear: 2025,
        );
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

    private function values(array $points): array
    {
        return array_map(static fn (array $point): string => $point['value']->toScale(3, RoundingMode::HalfUp)->__toString(), $points);
    }

    // ----------------------------------------------------------- the methods

    #[Test]
    public function a_straight_line_is_projected_as_the_line_it_is(): void
    {
        $projected = ForecastMethod::project(ForecastMethod::LINEAR_TREND, $this->straightLine(), 3, 12);

        // 1000 + 100n for n = 12, 13, 14. Least squares through an exact line is that line.
        self::assertSame(['2200.000', '2300.000', '2400.000'], array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $projected,
        ));
    }

    #[Test]
    public function the_moving_average_is_the_mean_of_the_window_and_carries_no_trend(): void
    {
        $projected = ForecastMethod::project(ForecastMethod::MOVING_AVERAGE, $this->straightLine(), 2, 12);

        // The last three are 1900, 2000, 2100; their mean is 2000, repeated. A rising series
        // is under-forecast by this method, which the methodology says in so many words.
        self::assertSame(['2000.000', '2000.000'], array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $projected,
        ));
    }

    #[Test]
    public function the_seasonal_method_repeats_the_cycle_rather_than_running_off_the_end(): void
    {
        // Two years of a four-bucket cycle: 10, 20, 30, 40 repeated.
        $series = Series::of([
            '2025-01-01' => '10', '2025-04-01' => '20', '2025-07-01' => '30', '2025-10-01' => '40',
            '2026-01-01' => '10', '2026-04-01' => '20', '2026-07-01' => '30', '2026-10-01' => '40',
        ]);

        $projected = ForecastMethod::project(ForecastMethod::SEASONAL_NAIVE, $series, 6, 4);

        // Six buckets from a four-bucket cycle: the cycle starts again rather than
        // over-running the history, which was the bug the loop's modulo exists to prevent.
        self::assertSame(['10.000', '20.000', '30.000', '40.000', '10.000', '20.000'], array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $projected,
        ));
    }

    #[Test]
    public function a_season_with_no_trend_is_projected_back_exactly(): void
    {
        // Three identical cycles of 10/20/30/40. The season carries all the variation and
        // the trend carries none, so the method must return the cycle digit for digit —
        // anything else means the decomposition is leaking one into the other.
        $series = Series::of([
            '2024-01-01' => '10', '2024-04-01' => '20', '2024-07-01' => '30', '2024-10-01' => '40',
            '2025-01-01' => '10', '2025-04-01' => '20', '2025-07-01' => '30', '2025-10-01' => '40',
            '2026-01-01' => '10', '2026-04-01' => '20', '2026-07-01' => '30', '2026-10-01' => '40',
        ]);

        $projected = ForecastMethod::project(ForecastMethod::SEASONAL_TREND, $series, 4, 4);

        self::assertSame(['10.000', '20.000', '30.000', '40.000'], array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $projected,
        ));
    }

    /**
     * A trend with no season must be given no season.
     *
     * The decomposition measured each cycle position against the mean of the **raw** series, so on
     * a clean straight line with a whole number of cycles the positional means carried the trend's
     * own within-cycle drift: position p came out b·(p − (season−1)/2) from the mean, which is the
     * slope and not a season. The method then subtracted that pseudo-season before fitting, which
     * flattened the line. Three years of monthly history on a line rising by 10 a month projected
     * 1284.571 where the truth — and `linear_trend`'s own answer — is 1360.
     *
     * Asserted digit for digit against `linear_trend` rather than as a tolerance, because the two
     * methods must agree exactly when there is no season to tell them apart.
     */
    #[Test]
    public function a_trend_with_no_season_is_given_no_season(): void
    {
        $line = $this->straightLine(months: 36, start: 1000, step: 10);

        $seasonal = ForecastMethod::project(ForecastMethod::SEASONAL_TREND, $line, 6, 12);
        $trend = ForecastMethod::project(ForecastMethod::LINEAR_TREND, $line, 6, 12);

        $round = static fn (array $values): array => array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $values,
        );

        self::assertSame($round($trend), $round($seasonal));

        // And the truth, written out, so a future change that makes both wrong together is caught.
        self::assertSame(
            ['1360.000', '1370.000', '1380.000', '1390.000', '1400.000', '1410.000'],
            $round($seasonal),
        );
    }

    /**
     * A rising line with one heavy month: the step-one projection must land near the truth.
     *
     * The companion to the case above. With the season measured on the residuals the trend is no
     * longer flattened, so the first projected bucket is close rather than 75 low.
     */
    #[Test]
    public function a_trend_with_a_real_season_projects_close_to_the_truth(): void
    {
        // 1,000 rising by 10 a month, with every December 300 heavier. Three whole years.
        $values = [];

        for ($index = 0; $index < 36; $index++) {
            $values[] = 1000 + 10 * $index + ($index % 12 === 11 ? 300 : 0);
        }

        $series = $this->monthly($values, startYear: 2024);

        // Bucket 36 is a January: 1000 + 360, no December uplift.
        $projected = ForecastMethod::project(ForecastMethod::SEASONAL_TREND, $series, 1, 12);
        $truth = BigDecimal::of(1360);

        $error = $projected[0]->minus($truth)->abs();

        self::assertTrue(
            $error->isLessThanOrEqualTo(BigDecimal::of(20)),
            'step-one projection was '.$projected[0]->toScale(3, RoundingMode::HalfUp).' against a truth of 1360',
        );
    }

    #[Test]
    public function a_growing_season_is_projected_above_the_cycle_before_it(): void
    {
        // The same rising shape on a level that climbs every bucket. What is held is the property
        // that matters: the shape survives, and every position comes out above the one a cycle
        // earlier. The exact arithmetic is pinned by the two cases above.
        $series = Series::of([
            '2024-01-01' => '70', '2024-04-01' => '100', '2024-07-01' => '130', '2024-10-01' => '160',
            '2025-01-01' => '110', '2025-04-01' => '140', '2025-07-01' => '170', '2025-10-01' => '200',
            '2026-01-01' => '150', '2026-04-01' => '180', '2026-07-01' => '210', '2026-10-01' => '240',
        ]);

        $projected = ForecastMethod::project(ForecastMethod::SEASONAL_TREND, $series, 4, 4);
        $lastCycle = array_slice($series->values(), -4);

        foreach ($projected as $position => $value) {
            self::assertTrue(
                $value->compareTo($lastCycle[$position]) > 0,
                'Position '.$position.' of the next cycle must exceed the same position of the last.',
            );
        }

        // And the within-cycle shape is still rising, as every measured cycle does.
        self::assertTrue($projected[3]->compareTo($projected[0]) > 0);
    }

    #[Test]
    public function the_naive_method_repeats_the_last_measured_bucket(): void
    {
        $projected = ForecastMethod::project(ForecastMethod::NAIVE, $this->straightLine(), 2, 12);

        self::assertSame(['2100.000', '2100.000'], array_map(
            static fn (BigDecimal $value): string => $value->toScale(3, RoundingMode::HalfUp)->__toString(),
            $projected,
        ));
    }

    // ------------------------------------------------- choosing between them

    #[Test]
    public function the_method_is_chosen_by_backtest_not_by_preference(): void
    {
        // On a clean rising line the trend is exactly right and everything else lags, so the
        // backtest must pick it. Nothing in the engine prefers it a priori.
        $result = $this->engine->project($this->straightLine(18), Grain::MONTH, 3);

        self::assertTrue($result->available);
        self::assertSame(ForecastMethod::LINEAR_TREND, $result->method);
        self::assertSame('0.0000', (string) $result->accuracy->mae, 'An exact line is predicted exactly on held-out buckets.');
    }

    #[Test]
    public function a_flat_series_is_projected_flat_by_the_simplest_method_that_fits(): void
    {
        $result = $this->engine->project($this->monthly(array_fill(0, 14, 500)), Grain::MONTH, 2);

        self::assertTrue($result->available);
        self::assertSame(['500.000', '500.000'], $this->values($result->points));
        // Every method is perfect here, and ties go to the simplest: the candidate order runs
        // from naive upward, so complexity is never bought for nothing.
        self::assertSame(ForecastMethod::NAIVE, $result->method);
    }

    #[Test]
    public function every_candidate_is_reported_with_its_own_error(): void
    {
        $result = $this->engine->project($this->straightLine(18), Grain::MONTH, 3);
        $methods = array_map(static fn (array $entry): string => $entry['method'], $result->considered);

        // Eighteen monthly buckets is not two years, so the seasonal methods are not offered
        // at all — they are absent rather than scored badly. Nor are the intermittent ones: this
        // series sells in every bucket, and Croston divides a demand size by the number of
        // buckets between demands, of which there are none.
        self::assertSame(
            [
                ForecastMethod::NAIVE,
                ForecastMethod::MOVING_AVERAGE,
                ForecastMethod::EXPONENTIAL_SMOOTHING,
                ForecastMethod::LINEAR_TREND,
            ],
            $methods,
        );

        foreach ($result->considered as $entry) {
            self::assertInstanceOf(Accuracy::class, $entry['accuracy']);
            self::assertNotNull($entry['accuracy']->mae, 'A candidate that was offered must also have been scored.');
        }
    }

    #[Test]
    public function a_named_method_is_used_when_the_history_supports_it(): void
    {
        $result = $this->engine->project($this->straightLine(18), Grain::MONTH, 2, ForecastMethod::NAIVE);

        self::assertSame(ForecastMethod::NAIVE, $result->method);
        self::assertSame(['2700.000', '2700.000'], $this->values($result->points));
    }

    #[Test]
    public function a_named_method_the_history_cannot_support_is_refused_rather_than_approximated(): void
    {
        // Seasonal monthly needs two full years; this has eighteen months.
        $result = $this->engine->project($this->straightLine(18), Grain::MONTH, 2, ForecastMethod::SEASONAL_NAIVE);

        self::assertFalse($result->available);
        self::assertSame(24, $result->needs);
        self::assertSame(18, $result->has);
        self::assertNotNull($result->reasonAr);
    }

    // --------------------------------------------------- not enough history

    #[Test]
    public function too_little_history_is_told_in_plain_words_that_count_what_is_there(): void
    {
        $said = fn (array $values, string $grain): array => [($none = $this->engine->project($this->monthly($values), $grain, 3))->reason, $none->reasonAr];

        self::assertSame([
            'There is not enough recorded history for a forecast yet. It takes at least 4 full months, and 2 months are recorded.',
            'لا يكفي المسجَّل حتى الآن لإعطاء توقّع. يلزم ما لا يقل عن 4 أشهر مكتملة، والمسجَّل شهران.',
        ], $said([100, 200], Grain::MONTH));
        self::assertSame([
            'There is not enough recorded history for a forecast yet. It takes at least 4 full weeks, and 1 week is recorded.',
            'لا يكفي المسجَّل حتى الآن لإعطاء توقّع. يلزم ما لا يقل عن 4 أسابيع مكتملة، والمسجَّل أسبوع واحد.',
        ], $said([100], Grain::WEEK));
        self::assertStringEndsWith('والمسجَّل لا شيء بعد.', $said([], Grain::DAY)[1]);
    }

    #[Test]
    public function too_little_history_is_a_stated_shortfall_not_a_zero(): void
    {
        $result = $this->engine->project($this->monthly([100, 200, 300]), Grain::MONTH, 3);

        self::assertFalse($result->available);
        self::assertSame(ForecastEngine::FLOOR, $result->needs);
        self::assertSame(3, $result->has);
        self::assertStringContainsString('4', (string) $result->reason);
        self::assertNotSame($result->reason, $result->reasonAr);
        self::assertSame([], $result->points);
    }

    #[Test]
    public function a_yearly_series_is_never_given_a_season(): void
    {
        self::assertNull(ForecastMethod::seasonFor(Grain::YEAR));

        $result = $this->engine->project($this->straightLine(6), Grain::YEAR, 2);
        $methods = array_map(static fn (array $entry): string => $entry['method'], $result->considered);

        self::assertNotContains(ForecastMethod::SEASONAL_NAIVE, $methods);
        self::assertNotContains(ForecastMethod::SEASONAL_TREND, $methods);
        self::assertNull($result->season);
    }

    // ------------------------------------------------------------ the bands

    #[Test]
    public function the_band_is_built_from_the_error_measured_at_its_own_distance(): void
    {
        // A series with real noise in it, so the backtest has errors to measure. It used to be
        // asserted here that each band is √2 and then √3 times the first, which is the defect
        // rather than the requirement: the backtest already measures a step-2 error over two
        // buckets, so widening a step-averaged RMSE by √2 on top of that counts the dependence
        // on distance twice. On this fixture the half-widths the measured residuals support are
        // 61.1749, 51.7752 and 79.3392 — a straight line through a zig-zag is wrong in whichever
        // direction the zig fell, not progressively wronger.
        //
        // `ForecastIntervalTest` holds the arithmetic digit by digit on a fixture whose
        // residuals are whole numbers; what is held here is the property that a monotonic √h
        // band cannot have.
        $result = $this->engine->project(
            $this->monthly([100, 140, 90, 160, 110, 150, 95, 165, 105, 155, 92, 158, 108, 149]),
            Grain::MONTH,
            3,
        );

        self::assertTrue($result->available);
        self::assertTrue($result->intervalShown);

        $widths = array_map(
            static fn (array $point): BigDecimal => $point['upper']->minus($point['lower']),
            $result->points,
        );

        foreach ($widths as $width) {
            self::assertTrue($width->isPositive(), 'A measured error of zero would show no band at all.');
        }

        self::assertTrue(
            $widths[1]->compareTo($widths[0]) < 0,
            'This history is more accurate two steps out than one, and the band has to be able to say so.',
        );

        // And emphatically not √2 of the first, which is what it used to be.
        self::assertNotSame(
            $widths[0]->multipliedBy('1.41421356')->toScale(0, RoundingMode::HalfUp)->__toString(),
            $widths[1]->toScale(0, RoundingMode::HalfUp)->__toString(),
        );
    }

    #[Test]
    public function a_series_with_no_measured_error_shows_no_band_rather_than_a_false_one(): void
    {
        // Perfectly flat: every backtest fold is exact, so there is no spread of errors to
        // build a band from. Drawing one would be inventing a confidence nothing supports.
        $result = $this->engine->project($this->monthly(array_fill(0, 14, 500)), Grain::MONTH, 2);

        self::assertFalse($result->intervalShown);
        self::assertNull($result->points[0]['lower']);
        self::assertNull($result->points[0]['upper']);
    }

    // ------------------------------------------------------- what it answers

    #[Test]
    public function the_answer_names_its_method_its_caveat_and_both_languages(): void
    {
        $payload = $this->engine->project($this->straightLine(18), Grain::MONTH, 3)->jsonSerialize();

        self::assertSame('linear_trend', $payload['method']);
        self::assertSame('Straight-line trend', $payload['method_label']);
        self::assertSame('الاتجاه الخطي', $payload['method_label_ar']);
        self::assertNotSame('', $payload['methodology_ar']);
        // Said on every projection, not left to the interface to remember.
        self::assertStringContainsString('not a commitment', $payload['caveat']);
        self::assertStringContainsString('ليس التزاماً', $payload['caveat_ar']);
    }

    #[Test]
    public function the_buckets_projected_follow_the_grain_rather_than_the_calendar_day(): void
    {
        $monthly = $this->engine->project($this->straightLine(18), Grain::MONTH, 3);
        self::assertSame(
            ['2026-07-01', '2026-08-01', '2026-09-01'],
            array_map(static fn (array $point): string => $point['bucket'], $monthly->points),
        );

        $weekly = $this->engine->project(
            Series::of(array_combine(
                array_map(static fn (int $week): string => (new \DateTimeImmutable('2026-01-05'))->modify("+{$week} week")->format('Y-m-d'), range(0, 9)),
                array_map(static fn (int $week): string => (string) (100 + $week * 10), range(0, 9)),
            )),
            Grain::WEEK,
            2,
        );
        self::assertSame(
            ['2026-03-16', '2026-03-23'],
            array_map(static fn (array $point): string => $point['bucket'], $weekly->points),
        );
    }

    // ------------------------------------------------------------- accuracy

    #[Test]
    public function the_percentage_error_says_how_many_buckets_it_could_not_score(): void
    {
        $accuracy = Accuracy::of([
            ['actual' => BigDecimal::of('100'), 'predicted' => BigDecimal::of('110')],
            ['actual' => BigDecimal::of('0'), 'predicted' => BigDecimal::of('5')],
            ['actual' => BigDecimal::of('200'), 'predicted' => BigDecimal::of('180')],
        ], folds: 1);

        // MAE over all three: (10 + 5 + 20) / 3.
        self::assertSame('11.6667', (string) $accuracy->mae);
        // MAPE over the two it could: (10% + 10%) / 2. The zero actual is not scored as 0%,
        // and it is not scored as infinity either — it is counted and named.
        self::assertSame('10.00', (string) $accuracy->mape);
        self::assertSame(1, $accuracy->skipped);
        self::assertSame(3, $accuracy->scored);

        // RMSE over all three: √((100 + 25 + 400) / 3) = √175.
        self::assertSame('13.2288', (string) $accuracy->rmse);
    }

    #[Test]
    public function an_error_measure_with_nothing_to_measure_is_null_rather_than_zero(): void
    {
        $accuracy = Accuracy::of([], folds: 0);

        self::assertNull($accuracy->mae);
        self::assertNull($accuracy->mape);
        self::assertNull($accuracy->rmse);
    }
}
