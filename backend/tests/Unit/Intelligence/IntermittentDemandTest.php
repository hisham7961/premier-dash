<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Projection;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §33's intermittent demand: the shape a long tail actually has.
 *
 * A medical or wholesale catalogue is mostly slow movers — a product sold eight times in sixty
 * days is not a noisy continuous series, it is a different shape, and the five continuous methods
 * read it badly. The last value repeated projects nought whenever the series happens to end on a
 * quiet bucket; a least-squares line through mostly-zeros fits the quiet rather than the demand;
 * and a moving average over a window containing two zeros and one order divides the order by
 * three, which is a rate but conflates "fewer, larger orders" with "more, smaller ones" — not the
 * same thing at all to anyone ordering stock.
 *
 * Croston reads the two questions separately, and `decompose()` is what makes that inspectable:
 * the answer is not only a rate but the size and the spacing it came from.
 */
final class IntermittentDemandTest extends TestCase
{
    #[Test]
    public function a_sparse_series_is_recognised_and_a_dense_one_is_not(): void
    {
        // The gate: at least one bucket in four recording nothing. Below that the continuous
        // methods read the series correctly and Croston degenerates into exponential smoothing
        // of the sizes, so it is a candidate that cannot be better and can win on noise.
        self::assertTrue($this->series([40, 0, 0, 50, 0, 0, 45, 0])->isIntermittent());
        self::assertTrue($this->series([10, 0, 12, 0])->isIntermittent());
        // Exactly at the gate: one bucket in four recorded nothing.
        self::assertTrue($this->series([10, 11, 12, 0])->isIntermittent());
        // One in five, and one in none.
        self::assertFalse($this->series([10, 11, 12, 13, 0])->isIntermittent());
        self::assertFalse($this->series([10, 11, 12, 13])->isIntermittent());
    }

    #[Test]
    public function a_series_with_a_negative_bucket_is_not_intermittent_at_any_density(): void
    {
        /*
         * Croston decomposes a series into demand sizes and the intervals between them, and a
         * negative is neither. A month whose returns outran its sales is not a smaller order, and
         * dividing a smoothed mixture of the two by an interval produces a rate of nothing in
         * particular. Refused outright rather than gated on density.
         */
        self::assertFalse($this->series([40, 0, 0, -10, 0, 0, 45, 0])->isIntermittent());
    }

    #[Test]
    public function the_decomposition_is_the_size_and_the_spacing_it_was_measured_from(): void
    {
        /*
         * Checkable by hand. Demands of 40, 50 and 45 at buckets 0, 3 and 6:
         *
         *   size     starts at 40, then 40 + 0.2 × (45 − 40) = 41
         *   interval starts at 3 (the gap from the first demand to the second),
         *            then 3 + 0.2 × (3 − 3)                  = 3
         *
         * The second demand sets the opening interval and the third is the only update, which is
         * why three events are the floor: at two there is nothing to smooth, only one observation
         * divided by one interval.
         */
        [$size, $interval] = ForecastMethod::decompose($this->series([40, 0, 0, 50, 0, 0, 45, 0]));

        self::assertSame('41.000', (string) $size?->toScale(3));
        self::assertSame('3.000', (string) $interval?->toScale(3));
    }

    #[Test]
    public function the_opening_interval_is_measured_between_demands_and_not_from_the_window(): void
    {
        /*
         * The same three orders, asked about over a window that opens two buckets earlier. Taking
         * the opening interval from the start of the window would make the answer depend on where
         * the window happened to open — the same product asked about over ninety days and over
         * sixty would report different rates with the same orders in them — and that is a property
         * of the question, not of the demand.
         */
        $narrow = ForecastMethod::decompose($this->series([40, 0, 0, 50, 0, 0, 45, 0]));
        $wide = ForecastMethod::decompose($this->series([0, 0, 40, 0, 0, 50, 0, 0, 45, 0]));

        self::assertSame((string) $narrow[0], (string) $wide[0]);
        self::assertSame((string) $narrow[1], (string) $wide[1]);
    }

    #[Test]
    public function the_projection_is_the_size_divided_by_the_interval(): void
    {
        // 41 ÷ 3 = 13.666..., flat going forward: a rate per bucket, which is what a sparse series
        // supports. It says nothing about when the next order lands, and the methodology says so.
        $points = ForecastMethod::project(
            ForecastMethod::CROSTON,
            $this->series([40, 0, 0, 50, 0, 0, 45, 0]),
            3,
            null,
        );

        self::assertNotNull($points);
        self::assertCount(3, $points);
        self::assertSame('13.667', (string) $points[0]->toScale(3, RoundingMode::HalfUp));
        self::assertSame('13.667', (string) $points[2]->toScale(3, RoundingMode::HalfUp));
    }

    #[Test]
    public function the_bias_correction_is_exactly_one_less_half_the_smoothing_weight(): void
    {
        /*
         * Croston's estimator is biased upwards because the average of a size divided by an
         * interval is not the average size divided by the average interval. Syntetos and Boylan's
         * correction removes a known amount of that — 1 − α/2, which at α = 0.2 is 0.9 — and on a
         * slow-moving line the difference between 13.667 and 12.300 a bucket is the difference
         * between a reorder suggestion and an overstock.
         */
        $series = $this->series([40, 0, 0, 50, 0, 0, 45, 0]);

        $plain = ForecastMethod::project(ForecastMethod::CROSTON, $series, 1, null);
        $corrected = ForecastMethod::project(ForecastMethod::CROSTON_SBA, $series, 1, null);

        self::assertNotNull($plain);
        self::assertNotNull($corrected);

        $ratio = $corrected[0]->dividedBy($plain[0], 6, RoundingMode::HalfUp);
        self::assertSame('0.900000', (string) $ratio);
        self::assertSame('12.300', (string) $corrected[0]->toScale(3, RoundingMode::HalfUp));
    }

    #[Test]
    public function a_dense_series_is_refused_by_the_method_itself_and_not_only_by_the_gate(): void
    {
        // Belt and braces on purpose: the engine gates the candidate, and the method refuses the
        // series. The gate is about which methods are offered; this is about what the arithmetic
        // is defined on, and a caller reaching the method directly gets the same answer.
        self::assertNull(ForecastMethod::project(ForecastMethod::CROSTON, $this->series([10, 11, 12, 13]), 2, null));
        self::assertNull(ForecastMethod::project(ForecastMethod::CROSTON, $this->series([40, 0, 0, 50]), 2, null));
    }

    #[Test]
    public function the_engine_offers_the_intermittent_methods_only_on_a_sparse_series(): void
    {
        $engine = new ForecastEngine;

        $sparse = $engine->project($this->series(self::SPARSE), Grain::MONTH, 2);
        $dense = $engine->project($this->series(self::DENSE), Grain::MONTH, 2);

        self::assertContains(ForecastMethod::CROSTON, $this->considered($sparse));
        self::assertContains(ForecastMethod::CROSTON_SBA, $this->considered($sparse));
        self::assertNotContains(ForecastMethod::CROSTON, $this->considered($dense));
        self::assertNotContains(ForecastMethod::CROSTON_SBA, $this->considered($dense));
    }

    #[Test]
    public function a_candidate_that_was_never_applicable_is_absent_rather_than_badly_scored(): void
    {
        /*
         * The reason the gate is in the engine rather than left to the backtest. A null projection
         * is already skipped fold by fold, so letting Croston through on a dense series would be
         * safe and would read wrong: it would be listed among the candidates carrying "could not
         * be backtested on this history", which says the history was too short when what happened
         * is that the series was never this method's shape. A reader checking why it lost would be
         * given a reason that is not the reason.
         */
        $dense = (new ForecastEngine)->project($this->series(self::DENSE), Grain::MONTH, 2);

        foreach ($dense->considered as $entry) {
            self::assertFalse(
                ForecastMethod::needsIntermittence($entry['method']),
                $entry['method'].' should not be among the candidates for a dense series.',
            );
        }
    }

    #[Test]
    public function forcing_an_intermittent_method_on_a_dense_series_says_what_is_wrong(): void
    {
        // Not "that method needs more history". It needs a different shape of history, and telling
        // the caller to fetch more would send them after something that would not help.
        $result = (new ForecastEngine)->project($this->series(self::DENSE), Grain::MONTH, 2, ForecastMethod::CROSTON);

        self::assertFalse($result->available);
        self::assertStringContainsString('mostly nothing', (string) $result->reason);
        self::assertStringContainsString('three buckets in four', (string) $result->reason);
        self::assertNotNull($result->reasonAr);
    }

    #[Test]
    public function an_intermittent_projection_carries_the_two_numbers_it_was_built_from(): void
    {
        $result = (new ForecastEngine)->project($this->series(self::SPARSE), Grain::MONTH, 2, ForecastMethod::CROSTON);

        self::assertTrue($result->available);
        self::assertNotNull($result->decomposition);
        self::assertSame(count(array_filter(self::SPARSE)), $result->decomposition['events']);
        self::assertSame(count(self::SPARSE), $result->decomposition['buckets']);
        self::assertArrayHasKey('basis_ar', $result->jsonSerialize()['demand']);
    }

    #[Test]
    public function a_continuous_projection_reports_no_demand_decomposition_at_all(): void
    {
        // Null and not an empty object: there is no demand size to report for a series that sells
        // in every bucket, and a nought there would read as one.
        $result = (new ForecastEngine)->project($this->series(self::DENSE), Grain::MONTH, 2);

        self::assertNull($result->decomposition);
        self::assertNull($result->jsonSerialize()['demand']);
    }

    #[Test]
    public function a_reliable_slow_mover_is_not_projected_at_nothing(): void
    {
        /*
         * The regression this work exists for, and the answer the engine gave before it.
         *
         * Eighteen months recording 40 to 50 units every third month, asked three months ahead,
         * chose "last value repeated" and projected **0.000** — the series ends on a quiet bucket,
         * so the last value is nought, and nought scored the lowest mean absolute error of any
         * candidate because two buckets in three really are nought. A reorder built on that would
         * have ordered nothing for a line that has sold reliably for a year and a half.
         *
         * The series records 271 units over 18 buckets, which is a rate of about 15 a month.
         */
        $result = (new ForecastEngine)->project($this->series(self::SPARSE), Grain::MONTH, 3);

        self::assertTrue($result->available);

        foreach ($result->points as $point) {
            self::assertTrue($point['value']->isPositive(), 'A reliably selling line was projected at nought.');
            self::assertTrue(
                $point['value']->toScale(0, RoundingMode::HalfUp)->isGreaterThan(10),
                'Projected at '.$point['value']->toScale(3, RoundingMode::HalfUp).' against a measured rate near 15.',
            );
        }
    }

    #[Test]
    public function a_method_that_repeats_one_bucket_is_withdrawn_from_a_series_that_is_mostly_quiet(): void
    {
        /*
         * What makes "repeat the last bucket" inadmissible on a sparse series is not that it loses
         * the comparison — on eighteen buckets it loses badly either way — but that when it wins,
         * it wins for a reason that is a property of where the window was cut. Eight monthly
         * buckets recording 40, 50 and 45, asked six months ahead: with the method on the table it
         * is chosen and projects **0.000**, because the history ends on a quiet bucket. The same
         * eight buckets read one month earlier would have projected 45.
         *
         * Measured: the five answers this withdrawal changes are all short sparse histories, where
         * the folds are few enough for a flat nought to survive the window total.
         */
        $result = (new ForecastEngine)->project($this->series([40, 0, 0, 50, 0, 0, 45, 0]), Grain::MONTH, 6);

        self::assertTrue($result->available);
        self::assertNotContains(ForecastMethod::NAIVE, $this->considered($result));
        self::assertNotContains(ForecastMethod::SEASONAL_NAIVE, $this->considered($result));
        self::assertSame(ForecastMethod::MOVING_AVERAGE, $result->method);
        self::assertSame('15.000', (string) $result->points[0]['value']->toScale(3, RoundingMode::HalfUp));
    }

    #[Test]
    public function a_single_demand_is_refused_a_rate_because_it_has_no_interval(): void
    {
        /*
         * The refusal §33 asks for where the evidence is not weak but absent. Before it, eight
         * buckets recording one order of 40 published 13.333 a month: the mean of the last three
         * buckets, which is two and a half times the 5 a month the series records, and which moves
         * with where the window was cut rather than with anything the business did.
         */
        $result = (new ForecastEngine)->project($this->series([0, 0, 0, 0, 0, 40, 0, 0]), Grain::MONTH, 3);

        self::assertFalse($result->available);
        self::assertSame([], $result->points);
        self::assertSame(2, $result->needs);
        self::assertSame(1, $result->has);
        self::assertStringContainsString('One demand gives a size and no interval', (string) $result->reason);
        self::assertStringContainsString('الطلب الواحد يعطي حجماً', (string) $result->reasonAr);
    }

    #[Test]
    public function a_line_that_sold_nothing_at_all_is_answered_and_not_refused(): void
    {
        /*
         * The other side of that rule, and the reason it is written on the count of demands rather
         * than on sparsity. A line recording nothing in every measured bucket has a rate, and it is
         * nought — a measured nought, because this mirror fills a bucket with a zero only inside
         * imported history. Refusing here would withhold the one forecast the data fully supports.
         */
        $result = (new ForecastEngine)->project($this->series([0, 0, 0, 0, 0, 0, 0, 0]), Grain::MONTH, 3);

        self::assertTrue($result->available);
        self::assertSame('0.000', (string) $result->points[0]['value']->toScale(3, RoundingMode::HalfUp));
    }

    #[Test]
    public function methods_are_compared_on_the_total_over_a_window_wide_enough_to_hold_a_demand(): void
    {
        /*
         * Why the published error is not a per-bucket error on a sparse series.
         *
         * Scored bucket by bucket, the mean absolute error of a flat rate r on this series is
         * (12r + 6|45 − r|) ÷ 18, which for r below 45 is (6r + 270) ÷ 18 — strictly increasing
         * in r. The comparison therefore prefers the lowest rate on offer and would prefer nought
         * if nought were on the table, which is not a flaw in the measure: mean absolute error is
         * minimised by the median, and the median of a series that is mostly nothing is nothing.
         * It is a question none of these methods claims to answer — Croston's own description says
         * it tells you the rate and says nothing about when the next demand lands.
         *
         * Over a window of three the quantity scored is the total, which is minimised at about
         * fifteen a month: what the series records.
         */
        $result = (new ForecastEngine)->project($this->series(self::SPARSE), Grain::MONTH, 1);

        self::assertNotNull($result->accuracy->basis);
        self::assertStringContainsString('TOTAL over a held-out window of 3 buckets', $result->accuracy->basis['en']);
        self::assertNotSame('', $result->accuracy->basis['ar']);
        self::assertSame($result->accuracy->basis['en'], $result->jsonSerialize()['accuracy']->jsonSerialize()['basis']);
    }

    #[Test]
    public function a_sparse_projection_does_not_publish_a_zero_error_beside_a_wide_band(): void
    {
        /*
         * The two halves of the Outlook card have to be measurements of the same quantity.
         *
         * On 100, 0, 100, 0 … at a horizon of 2 the comparison is the total over a two-bucket
         * window: predicted 2 × 50 against an actual 100 + 0, so the window error is exactly zero
         * at every fold and the published RMSE is an honest 0.0000. The per-bucket residuals are
         * +50 and −50, so a band built from those came to 1.96 × 50 = 98 — a ribbon from −48 to
         * 148 around a projected 50, beside an error figure of nought. A zero error reads as a
         * method that is never wrong and a band four times the width of the forecast reads as one
         * that knows nothing; they cannot both be acted on, and the reader was given no way to
         * choose.
         */
        $result = (new ForecastEngine)->project(
            $this->series([100, 0, 100, 0, 100, 0, 100, 0, 100, 0, 100, 0]),
            Grain::MONTH,
            2,
        );

        self::assertTrue($result->available);
        self::assertSame(ForecastMethod::CROSTON, $result->method);

        // Either the band is consistent with the published error or no band is drawn. It is the
        // second: the per-bucket spread measures the question the method does not answer.
        self::assertFalse($result->intervalShown);

        foreach ($result->points as $point) {
            self::assertNull($point['lower']);
            self::assertNull($point['upper']);
        }

        // And the reader is told why, in the place the band's own sentence would have gone,
        // rather than left with an error of nought and no account of it.
        $payload = $result->jsonSerialize();

        self::assertStringContainsString('No band is drawn', (string) $payload['interval_basis']);
        self::assertStringContainsString('rate rather than a schedule', (string) $payload['interval_basis']);
        self::assertNotSame('', (string) $payload['interval_basis_ar']);
    }

    #[Test]
    public function a_sparse_series_still_reports_no_negative_lower_bound(): void
    {
        // The other half of what the card used to show: a lower bound of −48 on a demand quantity.
        // Nothing is drawn now, and the floor still holds for the projected value itself.
        $result = (new ForecastEngine)->project(
            $this->series([100, 0, 100, 0, 100, 0, 100, 0, 100, 0, 100, 0]),
            Grain::MONTH,
            2,
            nonNegative: true,
        );

        foreach ($result->points as $point) {
            self::assertFalse($point['value']->isNegative());
            self::assertNull($point['lower']);
        }
    }

    #[Test]
    public function the_window_is_widened_only_for_a_sparse_series(): void
    {
        // The one place this engine lets the scoring window part company with the horizon. On a
        // dense series it does not: each figure is the error in one bucket and needs no explaining.
        $dense = (new ForecastEngine)->project($this->series(self::DENSE), Grain::MONTH, 1);

        self::assertNull($dense->accuracy->basis);
        self::assertNull($dense->jsonSerialize()['accuracy']->jsonSerialize()['basis']);
    }

    #[Test]
    public function the_average_spacing_is_one_on_a_series_that_sells_in_every_bucket(): void
    {
        // Which is the answer that makes the widening a no-op rather than a special case.
        self::assertSame(1, $this->series(self::DENSE)->averageDemandInterval());
        self::assertSame(3, $this->series(self::SPARSE)->averageDemandInterval());
        self::assertSame(0, $this->series([0, 0, 0, 0])->averageDemandInterval());
    }

    #[Test]
    public function exponential_smoothing_moves_the_level_towards_each_bucket_in_turn(): void
    {
        /*
         * Checkable by hand at α = 0.3, from a level of 10:
         *   10 + 0.3 × (20 − 10) = 13
         *   13 + 0.3 × (30 − 13) = 18.1
         *   18.1 + 0.3 × (40 − 18.1) = 24.67
         *
         * It is the three-bucket moving average with the oldest buckets fading rather than
         * dropping off a cliff, which is why the two sit beside each other as candidates: a
         * reader comparing their errors is comparing two readings of the same history.
         */
        $points = ForecastMethod::project(
            ForecastMethod::EXPONENTIAL_SMOOTHING,
            $this->series([10, 20, 30, 40]),
            2,
            null,
        );

        self::assertNotNull($points);
        self::assertSame('24.670', (string) $points[0]->toScale(3));
        self::assertSame('24.670', (string) $points[1]->toScale(3));
    }

    #[Test]
    public function every_method_names_itself_and_explains_itself_in_both_languages(): void
    {
        foreach (ForecastMethod::ALL as $method) {
            self::assertNotSame($method, ForecastMethod::label($method)['ar'], $method);
            self::assertNotSame('', ForecastMethod::methodology($method, 12)['en'], $method);
            self::assertNotSame('', ForecastMethod::methodology($method, 12)['ar'], $method);
        }
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /** Eighteen months, selling in six of them: the long tail this work exists for. */
    private const SPARSE = [40, 0, 0, 50, 0, 0, 45, 0, 0, 48, 0, 0, 42, 0, 0, 46, 0, 0];

    /** Eighteen months, selling in every one. */
    private const DENSE = [10, 12, 11, 13, 12, 14, 13, 15, 14, 16, 15, 17, 16, 18, 17, 19, 18, 20];

    /** @param list<int> $values */
    private function series(array $values): Series
    {
        $byBucket = [];
        $cursor = CarbonImmutable::parse('2025-01-01 00:00:00');

        foreach ($values as $value) {
            $byBucket[$cursor->toDateTimeString()] = BigDecimal::of($value);
            $cursor = $cursor->addMonthNoOverflow();
        }

        return Series::of($byBucket);
    }

    /** @return list<string> */
    private function considered(Projection $projection): array
    {
        return array_map(static fn (array $entry): string => $entry['method'], $projection->considered);
    }
}
