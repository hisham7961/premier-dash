<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\Accuracy;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Projection;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the 95% band is, and when there is not enough evidence to draw one.
 *
 * The band is the only figure on the Outlook screen that tells the owner how much to trust the
 * line above it, and it was wrong in both directions at once. `backtest()` pooled every step of
 * every fold into one error set, so the RMSE behind the band was already an average across
 * distances; `band()` then widened that average again by the square root of the step. The
 * dependence on distance was therefore counted twice, and the result matched the measured error
 * at no distance at all — too narrow one step out and several times too wide further along.
 *
 * The fixture below is chosen so every residual is an integer a reader can check. Each expected
 * figure is worked out in the comment beside it.
 */
final class ForecastIntervalTest extends TestCase
{
    private ForecastEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new ForecastEngine;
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

    /**
     * Twelve months on a three-month cycle of 100, 100, 160 — with the last one at 150.
     *
     * Forced through `naive`, every backtest fold predicts the last value of its prefix, which
     * is always a 160, so the arithmetic of the whole backtest is on one page:
     *
     *   fold at cut 6: predicts 160, 160, 160 against 100, 100, 160 → errors 60, 60, 0
     *   fold at cut 9: predicts 160, 160, 160 against 100, 100, 150 → errors 60, 60, 10
     *
     * Per step, then: step 1 has errors 60 and 60, step 2 has 60 and 60, step 3 has 0 and 10.
     */
    private function threeMonthCycle(): Series
    {
        return $this->monthly([100, 100, 160, 100, 100, 160, 100, 100, 160, 100, 100, 150]);
    }

    /**
     * A perfectly seasonal series: every December 500, every other month 100.
     *
     * Chosen because the right answer needs no arithmetic at all. A December this series
     * projects as anything but 500 is wrong by inspection, and `seasonal_naive` is the only
     * method here that can produce one.
     */
    private function seasonal(int $months): Series
    {
        $values = [];

        for ($i = 0; $i < $months; $i++) {
            $values[] = ($i % 12) === 11 ? 500 : 100;
        }

        return $this->monthly($values);
    }

    /**
     * The same seasonal series with one bucket unmeasurable — absent, as `QueryEngine` leaves
     * it, rather than zero.
     */
    private function seasonalMissing(int $months, int $dropIndex): Series
    {
        $points = [];
        $date = new \DateTimeImmutable('2024-01-01');

        for ($i = 0; $i < $months; $i++) {
            if ($i !== $dropIndex) {
                $points[$date->format('Y-m-d')] = ($i % 12) === 11 ? '500' : '100';
            }

            $date = $date->modify('+1 month');
        }

        return Series::of($points);
    }

    private function accuracyOf(Projection $result, string $method): Accuracy
    {
        foreach ($result->considered as $entry) {
            if ($entry['method'] === $method) {
                return $entry['accuracy'];
            }
        }

        self::fail($method.' was not among the candidates considered.');
    }

    // ------------------------------------------- the band at each distance

    #[Test]
    public function each_band_is_the_spread_of_the_errors_measured_at_that_distance(): void
    {
        $result = $this->engine->project($this->threeMonthCycle(), Grain::MONTH, 3, ForecastMethod::NAIVE);

        self::assertTrue($result->available);
        self::assertTrue($result->intervalShown);
        self::assertSame(2, $result->accuracy->folds);

        // step 1: RMSE over 60 and 60 is 60; 1.96 × 60 = 117.6000.
        // step 2: the same two errors, so the same 117.6000 — the measured error does not grow
        //         with distance here, and a band that grows anyway is not measuring anything.
        // step 3: RMSE over 0 and 10 is √50 = 7.0711; 1.96 × 7.0711 = 13.8594.
        self::assertSame(
            ['117.6000', '117.6000', '13.8594'],
            array_map(
                static fn (array $point): string => (string) $point['upper']
                    ->minus($point['value'])
                    ->toScale(4, RoundingMode::HalfUp),
                $result->points,
            ),
        );
    }

    #[Test]
    public function the_old_band_counted_the_distance_twice_and_matched_no_step(): void
    {
        // Kept as arithmetic rather than as a story, because the size of the error is the
        // reason this was a P1. The pooled RMSE over all six residuals is
        // √((60² × 4 + 0² + 10²) ÷ 6) = √2416.666666666667 = 49.1596, and the band used to be
        // 1.96 × that × √step: 96.3528 at step 1 and 96.352816 × √3 = 166.8880 at step 3.
        // Against the measured figures above — 117.6000 and 13.8594 — that is 18% too narrow
        // one month out and twelve times too wide three months out.
        $result = $this->engine->project($this->threeMonthCycle(), Grain::MONTH, 3, ForecastMethod::NAIVE);

        $pooled = BigDecimal::of('2416.666666666667')->sqrt(4, RoundingMode::HalfUp);
        self::assertSame('49.1596', (string) $pooled);
        self::assertSame('49.1596', (string) $result->accuracy->rmse);

        $widthAtStepThree = $result->points[2]['upper']->minus($result->points[2]['value']);
        $oldWidth = $pooled->multipliedBy('1.96')
            ->multipliedBy(BigDecimal::of(3)->sqrt(12, RoundingMode::HalfUp))
            ->toScale(4, RoundingMode::HalfUp);

        self::assertSame('166.8880', (string) $oldWidth);
        self::assertTrue($oldWidth->compareTo($widthAtStepThree->multipliedBy(12)) > 0);

        // And too narrow where it mattered most: the first projected bucket is the one a
        // decision is usually sized against.
        self::assertSame(
            '96.3528',
            (string) $pooled->multipliedBy('1.96')->toScale(4, RoundingMode::HalfUp),
        );
        self::assertSame(
            '117.6000',
            (string) $result->points[0]['upper']->minus($result->points[0]['value'])->toScale(4, RoundingMode::HalfUp),
        );
    }

    #[Test]
    public function a_step_the_backtest_never_reached_carries_no_band(): void
    {
        // Six months asked for, from a history that can only hold out three at a time: the
        // backtest window is the horizon, so with twelve observations and a six-bucket window
        // only one fold fits and nothing is scored at all. Extrapolating a band into steps no
        // held-out bucket ever occupied is the thing this replaces.
        $result = $this->engine->project($this->threeMonthCycle(), Grain::MONTH, 6, ForecastMethod::NAIVE);

        self::assertTrue($result->available);
        self::assertFalse($result->intervalShown);

        foreach ($result->points as $point) {
            self::assertNull($point['lower']);
            self::assertNull($point['upper']);
        }
    }

    // ----------------------------------------------- how little is too little

    #[Test]
    public function two_held_out_windows_are_the_stated_minimum(): void
    {
        self::assertSame(2, ForecastEngine::MIN_FOLDS);
    }

    #[Test]
    public function a_band_is_never_built_from_a_single_held_out_bucket(): void
    {
        // Five monthly buckets at a horizon of one. The naive method needs four observations
        // before a fold may be cut, so exactly one fold fits: predict 130 against an actual of
        // 125, and every error measure on the card is that one subtraction. It used to publish
        // mae 5.0000, mape 4.00, rmse 5.0000 and a band of ±9.8000 from it.
        $result = $this->engine->project($this->monthly([100, 120, 110, 130, 125]), Grain::MONTH, 1);

        self::assertTrue($result->available);
        self::assertFalse($result->intervalShown);
        self::assertNull($result->points[0]['lower']);
        self::assertNull($result->points[0]['upper']);
        self::assertNull($result->accuracy->mae);
        self::assertNull($result->accuracy->mape);
        self::assertNull($result->accuracy->rmse);
    }

    #[Test]
    public function a_candidate_that_could_not_be_backtested_says_so_rather_than_nothing(): void
    {
        // Two years of a perfectly seasonal series: every December 500, every other month 100.
        // `seasonal_naive` is offered — twenty-four observations is its stated minimum — but a
        // backtest has to cut a fold at twenty-four and there is nothing left to score against,
        // so it loses to a moving average that projects 233.333333 for a January that has never
        // been anything but 100. The candidate table used to show that as a blank error, which
        // reads as a method that was tried and was no good.
        $values = [];

        for ($i = 0; $i < 24; $i++) {
            $values[] = ($i % 12) === 11 ? 500 : 100;
        }

        $result = $this->engine->project($this->monthly($values), Grain::MONTH, 3);
        $seasonal = null;

        foreach ($result->considered as $entry) {
            if ($entry['method'] === ForecastMethod::SEASONAL_NAIVE) {
                $seasonal = $entry['accuracy'];
            }
        }

        self::assertInstanceOf(Accuracy::class, $seasonal);
        self::assertNull($seasonal->mae);
        self::assertNotNull($seasonal->reason);
        // Its own minimum is 24, the window is the horizon of 3, and two windows must be held
        // out: 24 + 2 × 3 = 30 observations.
        self::assertSame(30, $seasonal->needs);
        self::assertStringContainsString('30 observations', $seasonal->reason['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $seasonal->reason['ar']);
    }

    #[Test]
    public function the_seasonal_method_wins_once_it_can_be_held_out_from(): void
    {
        $values = [];

        for ($i = 0; $i < 30; $i++) {
            $values[] = ($i % 12) === 11 ? 500 : 100;
        }

        $result = $this->engine->project($this->monthly($values), Grain::MONTH, 3);

        self::assertSame(ForecastMethod::SEASONAL_NAIVE, $result->method);
        self::assertSame('0.0000', (string) $result->accuracy->mae);
    }

    /**
     * Not publishing a one-fold error is not the same as not having measured one.
     *
     * Between a seasonal method's own minimum and the history that holds two windows, exactly
     * one window can be held out. That is weak evidence, which is why no figure is published
     * from it — but withholding it from the comparison as well is not neutrality. The
     * alternative method's error on the very same series was measured, and was far larger, so
     * declining to look at the one window is a decision to use the worse method.
     */
    #[Test]
    public function one_held_out_window_still_decides_between_the_methods(): void
    {
        $chosen = [];

        foreach (range(25, 29) as $months) {
            $chosen[$months] = (string) $this->engine->project($this->seasonal($months), Grain::MONTH, 3)->method;
        }

        // Twenty-five and twenty-six months cannot hold a seasonal window out at all: the
        // method's own minimum is twenty-four and the window is three, so the earliest origin
        // is at twenty-seven. Below that `naive` is chosen and is right for the three months
        // asked for, each of which is an ordinary 100.
        self::assertSame([
            25 => ForecastMethod::NAIVE,
            26 => ForecastMethod::NAIVE,
            27 => ForecastMethod::SEASONAL_NAIVE,
            28 => ForecastMethod::SEASONAL_NAIVE,
            29 => ForecastMethod::SEASONAL_NAIVE,
        ], $chosen);
    }

    #[Test]
    public function a_measured_december_is_not_projected_as_a_fifth_of_itself(): void
    {
        $chosen = [];

        foreach (range(30, 35) as $months) {
            $chosen[$months] = (string) $this->engine->project($this->seasonal($months), Grain::MONTH, 6)->method;
        }

        self::assertSame(array_fill_keys(range(30, 35), ForecastMethod::SEASONAL_NAIVE), $chosen);

        // Thirty months end in June 2026, so a horizon of six reaches the December that every
        // measured December of this series recorded 500 in.
        $result = $this->engine->project($this->seasonal(30), Grain::MONTH, 6);

        self::assertSame('2026-12-01', $result->points[5]['bucket']);
        self::assertSame('500.000', (string) $result->points[5]['value']->toScale(3, RoundingMode::HalfUp));

        // The method that wins when the one window is ignored, with its own measured error
        // beside it: a flat 100.000 for that December, an MAE of 100.0000 over four windows.
        $movingAverage = $this->accuracyOf($result, ForecastMethod::MOVING_AVERAGE);
        self::assertSame('100.0000', (string) $movingAverage->mae);
        self::assertSame(4, $movingAverage->folds);

        // The winner's own error is measured over one window, compared on, and published as
        // nothing at all — with the sentence saying which of the two happened to it.
        $seasonal = $this->accuracyOf($result, ForecastMethod::SEASONAL_NAIVE);
        self::assertSame('0.0000', (string) $seasonal->selectionMae);
        self::assertNull($seasonal->mae);
        self::assertNull($seasonal->rmse);
        self::assertSame(1, $seasonal->folds);
        self::assertSame(36, $seasonal->needs);
        self::assertStringContainsString('36 observations', (string) $seasonal->reason['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $seasonal->reason['ar']);

        // One origin gives no spread at any step, so there is still no band to draw.
        self::assertFalse($result->intervalShown);

        foreach ($result->points as $point) {
            self::assertNull($point['upper']);
        }
    }

    #[Test]
    public function the_chosen_method_carries_the_reason_its_error_is_not_published(): void
    {
        // Five monthly buckets at a horizon of one: one window fits, two are needed. The
        // headline card used to be `Accuracy::none()` — every field null and no sentence at
        // all — while all three candidates listed beside it carried the reason and the number
        // of observations it would take.
        $result = $this->engine->project($this->monthly([100, 120, 110, 130, 125]), Grain::MONTH, 1);

        self::assertNull($result->accuracy->mae);
        self::assertSame(1, $result->accuracy->folds);
        self::assertSame(6, $result->accuracy->needs);
        self::assertNotNull($result->accuracy->reason);
        self::assertStringContainsString('6 observations', $result->accuracy->reason['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $result->accuracy->reason['ar']);

        // And where not even one window fits, the headline carries the sentence the candidate
        // table shows for the method that was used: four buckets cannot be cut at all.
        $shortest = $this->engine->project($this->monthly([100, 120, 110, 130]), Grain::MONTH, 3);

        self::assertSame(ForecastMethod::NAIVE, $shortest->method);
        self::assertSame(0, $shortest->accuracy->folds);
        self::assertNotNull($shortest->accuracy->reason);
        self::assertSame($shortest->considered[0]['accuracy']->reason, $shortest->accuracy->reason);
    }

    // ------------------------------------------------------- a holed history

    #[Test]
    public function a_hole_is_not_fitted_across_and_does_not_cost_the_whole_projection(): void
    {
        // The promise `Series` has always carried, kept without throwing the rest away. A line
        // rising by exactly 100 a month with April absent was fitted as a line rising by
        // 110.9091 — the gap read as March and May being adjacent — and the third projected
        // bucket came out at 2460.000, sixty above the right answer. Refusing the question
        // instead discarded the eight consecutive months after the hole, which fit the line
        // exactly, and left the Outlook screen with a note about a chart that was not drawn.
        $points = [];

        for ($month = 1; $month <= 12; $month++) {
            $points[sprintf('2025-%02d-01', $month)] = (string) (1000 + 100 * ($month - 1));
        }

        $whole = $this->engine->project(Series::of($points), Grain::MONTH, 3, ForecastMethod::LINEAR_TREND);
        self::assertTrue($whole->available);
        self::assertSame('2200.000', (string) $whole->points[0]['value']->toScale(3, RoundingMode::HalfUp));

        unset($points['2025-04-01']);
        $holed = $this->engine->project(Series::of($points), Grain::MONTH, 3, ForecastMethod::LINEAR_TREND);

        self::assertTrue($holed->available);
        self::assertSame(
            ['2200.000', '2300.000', '2400.000'],
            array_map(
                static fn (array $point): string => (string) $point['value']->toScale(3, RoundingMode::HalfUp),
                $holed->points,
            ),
        );

        // The three measured buckets before the hole are named rather than silently dropped,
        // and the sentence beside them names the hole they sit behind.
        self::assertSame(['2025-01-01', '2025-02-01', '2025-03-01'], $holed->excluded);
        self::assertStringContainsString('2025-04-01', (string) $holed->excludedReason);
        self::assertStringContainsString('8', (string) $holed->excludedReason);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $holed->excludedReasonAr);
    }

    #[Test]
    public function a_missing_month_is_named_as_a_month_and_isolated_in_the_arabic_sentence(): void
    {
        // The engine groups a month with `date_trunc`, so the bucket key reaches this sentence
        // as '2025-04-01 00:00:00'. A note explaining why three buckets were dropped should
        // name the month; the midnight it was grouped at says nothing and reads as noise.
        $points = [];

        for ($month = 1; $month <= 12; $month++) {
            $points[sprintf('2025-%02d-01 00:00:00', $month)] = (string) (1000 + 100 * ($month - 1));
        }

        unset($points['2025-04-01 00:00:00']);
        $holed = $this->engine->project(Series::of($points), Grain::MONTH, 3, ForecastMethod::LINEAR_TREND);

        self::assertTrue($holed->available);
        self::assertStringContainsString('2025-04-01', (string) $holed->excludedReason);
        self::assertStringNotContainsString('00:00:00', (string) $holed->excludedReason);

        // And in Arabic the named month needs an isolate around it. Without one the three runs
        // of digits are reordered and the sentence names 01-04-2025 — a readable date, and the
        // wrong one.
        self::assertStringContainsString("\u{2066}2025-04-01\u{2069}", (string) $holed->excludedReasonAr);
        self::assertStringNotContainsString('00:00:00', (string) $holed->excludedReasonAr);
    }

    #[Test]
    public function a_hole_that_costs_the_history_its_season_is_refused_rather_than_answered_flat(): void
    {
        // Moving the fit onto the run that ends a history is only free where the run can still
        // do what the history could. Thirty-five months of this series project December 2026 at
        // the 500 it records every year; with July 2024 unmeasurable the run is twenty-eight
        // buckets, which is long enough for `seasonal_naive` to be fitted and one short of the
        // thirty it takes to hold a window out of — so it publishes no error, cannot win, and
        // the answer came back as a moving average projecting that December at 100.
        $whole = $this->engine->project($this->seasonal(35), Grain::MONTH, 6);

        self::assertSame(ForecastMethod::SEASONAL_NAIVE, $whole->method);
        self::assertSame('2026-12-01', $whole->points[0]['bucket']);
        self::assertSame(0, $whole->points[0]['value']->compareTo(BigDecimal::of('500')));

        $holed = $this->engine->project($this->seasonalMissing(35, 6), Grain::MONTH, 6);

        self::assertFalse($holed->available);
        self::assertSame([], $holed->points);
        self::assertSame(28, $holed->has);
        self::assertSame(30, $holed->needs);
        self::assertStringContainsString('2024-07-01', (string) $holed->reason);
        self::assertStringContainsString('28 buckets long against 34 measured', (string) $holed->reason);
        self::assertStringContainsString(
            ForecastMethod::label(ForecastMethod::SEASONAL_NAIVE)['en'],
            (string) $holed->reason,
        );
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $holed->reasonAr);

        // And a hole early enough to cost nothing is still fitted around rather than refused,
        // which is the whole reason the trim exists.
        $early = $this->engine->project($this->seasonalMissing(35, 1), Grain::MONTH, 6);

        self::assertTrue($early->available);
        self::assertSame(ForecastMethod::SEASONAL_NAIVE, $early->method);
    }

    #[Test]
    public function a_run_too_short_to_test_anything_is_refused_rather_than_fitted_untested(): void
    {
        // The same guard at the other end: with February 2026 unmeasurable the run is four
        // buckets, every method on it is unscoreable at a horizon of six, and what comes back
        // from a run that can test nothing is the simplest method on a seventh of the history.
        $result = $this->engine->project($this->seasonalMissing(30, 25), Grain::MONTH, 6);

        self::assertFalse($result->available);
        self::assertSame([], $result->points);
        self::assertSame(4, $result->has);
        self::assertSame(10, $result->needs);
        self::assertStringContainsString('2026-02-01', (string) $result->reason);
        self::assertStringContainsString('too short to fit and test', (string) $result->reason);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $result->reasonAr);
    }

    #[Test]
    public function a_named_method_refused_on_the_run_still_says_where_the_history_went(): void
    {
        // `observations_available` is the run, not the measurement count, and this branch used
        // to return it with nothing to account for the difference: a 4 beside a period of 29
        // measured months, in a payload that carries both.
        $result = $this->engine->project(
            $this->seasonalMissing(30, 25),
            Grain::MONTH,
            6,
            ForecastMethod::SEASONAL_NAIVE,
        );

        self::assertFalse($result->available);
        self::assertSame(4, $result->has);
        self::assertSame(24, $result->needs);
        self::assertStringContainsString('2026-02-01', (string) $result->reason);
        self::assertStringContainsString('25 measured buckets behind it', (string) $result->reason);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $result->reasonAr);
    }

    #[Test]
    public function a_history_too_broken_to_fit_is_refused_with_the_cause_rather_than_advice(): void
    {
        // Four consecutive months, then every other month. Seven measured buckets clear the
        // engine's floor, but the run that *ends* the history is one bucket long, and a
        // projection extends the end of a history rather than the middle of it.
        $series = Series::of([
            '2025-01-01' => '100', '2025-02-01' => '110', '2025-03-01' => '120',
            '2025-04-01' => '130', '2025-06-01' => '140', '2025-08-01' => '150',
            '2025-10-01' => '160',
        ]);

        self::assertSame(['2025-05-01', '2025-07-01', '2025-09-01'], $series->gaps(Grain::MONTH));

        $result = $this->engine->project($series, Grain::MONTH, 3);

        self::assertFalse($result->available);
        self::assertSame([], $result->points);
        self::assertSame(ForecastEngine::FLOOR, $result->needs);
        self::assertSame(1, $result->has);
        self::assertStringContainsString('2025-05-01', (string) $result->reason);
        // The advice the sentence used to give — narrow the period to a continuous run — is
        // what the engine now does by itself, and it never addressed the cause: a bucket the
        // engine could not measure stays unmeasurable in a narrower window.
        self::assertStringNotContainsString('Narrow the period', (string) $result->reason);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $result->reasonAr);
    }

    #[Test]
    public function the_run_that_ends_a_series_is_what_a_projection_is_fitted_on(): void
    {
        // `contiguousTail` is the trim itself, and it answers about the end of the series
        // rather than the longest run anywhere in it: the first three months below are a
        // longer run, and projecting from them would date the answer inside measured history.
        $series = Series::of([
            '2025-01-01' => '1', '2025-02-01' => '2', '2025-03-01' => '3',
            '2025-05-01' => '5', '2025-06-01' => '6',
        ]);

        self::assertSame(['2025-05-01', '2025-06-01'], $series->contiguousTail(Grain::MONTH)->buckets());
        // A series with no hole in it is its own tail, and nothing is trimmed off it.
        self::assertSame(12, $this->threeMonthCycle()->contiguousTail(Grain::MONTH)->count());
    }

    #[Test]
    public function a_contiguous_series_reports_no_gaps(): void
    {
        self::assertSame([], $this->threeMonthCycle()->gaps(Grain::MONTH));

        $daily = Series::of([
            '2026-06-01' => '1', '2026-06-02' => '2', '2026-06-03' => '3', '2026-06-05' => '5',
        ]);
        self::assertSame(['2026-06-04'], $daily->gaps(Grain::DAY));
    }

    // -------------------------------------------------- MAPE near zero

    #[Test]
    public function a_near_dead_bucket_is_counted_rather_than_turned_into_a_six_figure_percentage(): void
    {
        // Eleven buckets near 5,000 and one at 0.500. The median actual is 5,000 and the floor
        // is a hundredth of it, so 0.500 is below it and is counted rather than divided by.
        $pairs = [];

        for ($i = 0; $i < 11; $i++) {
            $pairs[] = ['actual' => BigDecimal::of('5000'), 'predicted' => BigDecimal::of('5100')];
        }

        $pairs[] = ['actual' => BigDecimal::of('0.500'), 'predicted' => BigDecimal::of('5100')];

        $accuracy = Accuracy::of($pairs, folds: 2);

        // Each of the eleven is 100 out on 5,000, which is 2%.
        self::assertSame('2.00', (string) $accuracy->mape);
        self::assertSame(1, $accuracy->skipped);
        self::assertSame(12, $accuracy->scored);
        // MAE and RMSE still carry every bucket, including the one MAPE cannot describe: the
        // forecast really was 5,099.500 out on that month and nothing should hide it.
        self::assertSame('516.6250', (string) $accuracy->mae);
    }

    /**
     * A floor measured against a zero median is not a floor.
     *
     * The guard existed for exactly this series and this series disarmed it: a book that has gone
     * quiet has a median of nought, so the floor became nought, and the one near-dead bucket was
     * divided into. The refuter measured a published MAPE of 333,300.65%.
     */
    #[Test]
    public function a_floor_measured_against_a_zero_median_is_not_a_floor(): void
    {
        $pairs = [];

        foreach (['0', '0', '0', '0', '0', '0.5', '5000', '5100'] as $actual) {
            $pairs[] = ['actual' => BigDecimal::of($actual), 'predicted' => BigDecimal::of('5000')];
        }

        $accuracy = Accuracy::of($pairs, folds: 2);

        // Five zeros are skipped by the percentage whatever the floor is; the 0.5 must be skipped
        // too, because the floor is now a share of the scale the percentage actually sees.
        self::assertSame(6, $accuracy->skipped, 'the near-dead bucket was divided into');

        self::assertTrue(
            $accuracy->mape === null || $accuracy->mape->isLessThan(BigDecimal::of('1000')),
            'a percentage error of '.(string) $accuracy->mape.' was published as a measurement',
        );

        // MAE and RMSE are untouched and still carry every bucket: the forecast really was
        // 5,000 out on five of these months and nothing should hide it.
        self::assertNotNull($accuracy->mae);
    }

    #[Test]
    public function an_ordinary_series_is_not_touched_by_the_floor(): void
    {
        // The floor is a share of the series' own median, so a series of small figures is
        // scored exactly as a series of large ones is. Actuals of 1, 2 and 3 have a median of
        // 2 and a floor of 0.02; all three clear it.
        $accuracy = Accuracy::of([
            ['actual' => BigDecimal::of('1'), 'predicted' => BigDecimal::of('2')],
            ['actual' => BigDecimal::of('2'), 'predicted' => BigDecimal::of('2')],
            ['actual' => BigDecimal::of('4'), 'predicted' => BigDecimal::of('2')],
        ], folds: 2);

        self::assertSame(0, $accuracy->skipped);
        // (100% + 0% + 50%) ÷ 3.
        self::assertSame('50.00', (string) $accuracy->mape);
    }
}
