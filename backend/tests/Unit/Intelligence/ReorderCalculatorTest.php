<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Forecast\Accuracy;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Projection;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Reorder\DemandRate;
use App\Domain\Intelligence\Reorder\InventoryPosition;
use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Reorder\ReorderCalculator;
use App\Domain\Intelligence\Reorder\ReorderPolicy;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The arithmetic of V3 §34, checked against figures worked out by hand.
 *
 * No database: four measured inputs in, one recommendation out. Every refusal and every warning is
 * reachable from here, which is the reason the arithmetic is a class of its own. The application is
 * booted all the same, because a bucket's length is a question about the business timezone and
 * that is configuration rather than arithmetic — a month is 31 days in one zone and could cross a
 * boundary in another.
 *
 * The worked example throughout: 310 units projected for August, 300 for September, 310 for
 * October — ten a day in every one of them — read on 15 July, against a supplier measured at 7, 9
 * and 11 days, at the default 95% service level, with a forecast whose published RMSE is 10 a
 * month.
 */
final class ReorderCalculatorTest extends TestCase
{
    private const TODAY = '2026-07-15 09:00:00';

    private ReorderCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new ReorderCalculator;
    }

    #[Test]
    public function the_reorder_point_is_the_demand_over_the_wait_plus_a_measured_safety_stock(): void
    {
        /*
         * Worked by hand:
         *   per day            310 / 31                            = 10
         *   cover              ceil(9) + 0 review                  = 9 days
         *   expected demand    10 x 9                              = 90
         *   demand spread      10 x sqrt(9/31)                     = 5.388159
         *   wait spread        population sd of 7, 9, 11           = 1.6330
         *   wait term          10 x 1.6330                         = 16.3300
         *   safety stock       1.644854 x sqrt(5.388159² + 16.33²) = 28.284849
         *   reorder point      90 + 28.284849                      = 118.284849
         */
        $result = $this->decide(onHand: '100');

        self::assertSame(ReorderRecommendation::AT_RISK, $result->risk);
        self::assertSame(9, $result->coverDays);
        self::assertSame('90.000', $result->jsonSerialize()['expected_demand_over_cover']);
        self::assertSame('28.285', $result->jsonSerialize()['safety_stock']);
        self::assertSame(ReorderPolicy::SAFETY_MEASURED, $result->safetyBasis);
        self::assertSame('118.285', $result->jsonSerialize()['reorder_point']);
        self::assertSame('18.285', $result->jsonSerialize()['suggested_quantity']);
        self::assertSame('10.000', $result->jsonSerialize()['demand_per_day']);
        self::assertTrue($result->actionable());
        self::assertSame('2026-07-15', $result->recommendedOrderDate);

        [$english, $arabic] = $result->explain();
        self::assertStringContainsString('Demand is projected at 10.000 a day', $english);
        self::assertStringContainsString('The wait is 9.0 days, so 9 days have to be covered: 90.000 units.', $english);
        self::assertStringContainsString('95% service level', $english);
        self::assertStringContainsString('reorder point at 118.285 against a position of 100.000', $english);
        self::assertStringContainsString('مستوى خدمة 95%', $arabic);
    }

    #[Test]
    public function a_position_above_the_point_orders_nothing_and_says_when_it_will_need_to(): void
    {
        /*
         * 400 on hand against a point of 118.285 leaves 281.715 to run down at ten a day, so the
         * point is reached on the 29th day from today. Naming that day is the whole value of the
         * figure to somebody deciding what to do this morning.
         */
        $result = $this->decide(onHand: '400');

        self::assertSame(ReorderRecommendation::ADEQUATE, $result->risk);
        self::assertFalse($result->actionable());
        self::assertSame('0.000', $result->jsonSerialize()['suggested_quantity']);

        // And nought before the packaging too: a surplus is not a negative order.
        self::assertSame('0.000', $result->jsonSerialize()['quantity_before_packaging']);
        self::assertSame('2026-08-13', $result->recommendedOrderDate);
        self::assertStringContainsString('nothing needs ordering today', $result->explain()[0]);
    }

    #[Test]
    public function a_part_day_of_waiting_is_a_whole_day_of_cover(): void
    {
        /*
         * 7, 9 and 12 days average to 9.3333, and the cover is ten days rather than nine. Rounding
         * down would plan for an arrival the measurement says is as likely to be late as not, and
         * the error is one-sided: a day short of cover is a day of stock-out, a day over is a day
         * of stock.
         */
        $result = $this->decide(onHand: '100', waits: [7, 9, 12]);

        self::assertSame(10, $result->coverDays);
        self::assertSame('100.000', $result->jsonSerialize()['expected_demand_over_cover']);
        self::assertStringContainsString('The wait is 9.3 days, so 10 days have to be covered', $result->explain()[0]);
    }

    #[Test]
    public function the_days_until_the_list_is_read_again_are_covered_too(): void
    {
        /*
         * A reorder point that covers only the wait assumes somebody is looking every day. Where
         * the list is read weekly, the stock has to last the wait and the week — §34 asks for the
         * review frequency to be configurable, and this is what configuring it does.
         */
        $continuous = $this->decide(onHand: '100');
        $weekly = $this->decide(onHand: '100', policy: ['review_days' => 7]);

        self::assertSame(9, $continuous->coverDays);
        self::assertSame(16, $weekly->coverDays);
        self::assertSame('160.000', $weekly->jsonSerialize()['expected_demand_over_cover']);
        self::assertStringContainsString('the list is read every 7 days, so 16 days have to be covered', $weekly->explain()[0]);
    }

    #[Test]
    public function a_shelf_with_nothing_free_on_it_is_out_of_stock_whatever_is_on_its_way(): void
    {
        $result = $this->decide(onHand: '40', outstandingDemand: '40', incoming: '500');

        self::assertSame(ReorderRecommendation::OUT_OF_STOCK, $result->risk);

        // The incoming stock still counts towards the position, so there may be nothing to order.
        self::assertFalse($result->actionable());
    }

    #[Test]
    public function stock_that_will_not_last_until_a_new_order_arrives_is_critical(): void
    {
        /*
         * Fifty units at ten a day is five days, and this supplier takes nine. Ordering today does
         * not prevent the stock-out; it shortens it. That is a different thing to tell somebody
         * from "this is below its reorder point", which is also true.
         */
        $result = $this->decide(onHand: '50');

        self::assertSame(ReorderRecommendation::CRITICAL, $result->risk);
        self::assertSame('2026-07-20', $result->depletionDate);
        self::assertTrue($result->actionable());
    }

    #[Test]
    public function a_position_in_units_that_do_not_convert_is_not_assessable(): void
    {
        $position = InventoryPosition::unreadable(
            601, 7, 'Insulin pen', 'Units that do not convert.', 'وحدات لا تتحوّل.',
        );

        $result = $this->calculator->decide(
            'Insulin pen', $position, $this->lead(), ReorderPolicy::defaults(601, 7),
            $this->rate(), CarbonImmutable::parse(self::TODAY),
        );

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertSame('Units that do not convert.', $result->reason);
        self::assertNull($result->suggestedQuantity);
        self::assertNull($result->reorderPoint);
        self::assertFalse($result->actionable());
        self::assertStringContainsString('No order can be sized', $result->explain()[0]);
    }

    #[Test]
    public function a_wait_that_was_never_measured_or_entered_is_not_assessable(): void
    {
        /*
         * Not a quantity of nought. Every figure §34 asks for is a wait multiplied by a rate, so
         * without a wait there is no reorder point to be above or below — and a nought beside a
         * product nobody can size an order for reads as "needs nothing".
         */
        $result = $this->calculator->decide(
            'Insulin pen',
            $this->position('100'),
            LeadTime::unknown('Never bought.', 'لم يُشترَ قط.'),
            ReorderPolicy::defaults(601, 7),
            $this->rate(),
            CarbonImmutable::parse(self::TODAY),
        );

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertSame('Never bought.', $result->reason);
        self::assertNull($result->suggestedQuantity);
    }

    /**
     * A falling series is not a quiet one, and a negative rate is not a rate.
     *
     * `isQuiet()` tested `isPositive()`, which reads a negative projected rate as quiet as well as
     * a nought one — so a product whose sales fell from 100 to 2 over its history was reported as
     * having no demand. The refuter measured −0.4697 a day with `isQuiet()` true.
     */
    #[Test]
    public function a_demand_rate_below_nought_is_refused_rather_than_read_as_quiet(): void
    {
        $falling = $this->rate(['-20', '-20', '-20']);

        self::assertTrue($falling->isNegative());
        self::assertFalse($falling->isQuiet(), 'a falling line was reported as no demand');

        $result = $this->calculator->decide(
            'Insulin pen',
            $this->position('100'),
            $this->lead(),
            ReorderPolicy::defaults(601, 7),
            $falling,
            CarbonImmutable::parse(self::TODAY),
        );

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertStringContainsString('below nought', (string) $result->reason);
        self::assertNull($result->suggestedQuantity);
    }

    /** A measured nought is still quiet, and must stay that way. */
    #[Test]
    public function a_measured_nought_is_still_quiet(): void
    {
        $quiet = $this->rate(['0', '0', '0']);

        self::assertTrue($quiet->isQuiet());
        self::assertFalse($quiet->isNegative());
    }

    #[Test]
    public function a_forecast_for_a_quantity_is_floored_at_nought(): void
    {
        // A straight line through a declining history crosses zero; a quantity cannot.
        $history = Series::of([
            '2026-01-01' => '100', '2026-02-01' => '80', '2026-03-01' => '60',
            '2026-04-01' => '40', '2026-05-01' => '20', '2026-06-01' => '2',
        ]);

        $engine = app(ForecastEngine::class);

        // The trend method is forced: the engine's own scoring may prefer a flatter candidate on
        // six observations, and what is being pinned here is the floor, not the choice of method.
        $trend = ForecastMethod::LINEAR_TREND;

        $unfloored = $engine->project($history, Grain::MONTH, 6, $trend);
        $floored = $engine->project($history, Grain::MONTH, 6, $trend, nonNegative: true);

        self::assertTrue($floored->available, (string) $floored->reason);

        $negatives = array_filter(
            $unfloored->points,
            static fn (array $point): bool => $point['value']->isNegative(),
        );

        self::assertNotSame([], $negatives, 'the fixture does not drive the line below nought, so this proves nothing');

        foreach ($floored->points as $point) {
            self::assertFalse($point['value']->isNegative(), 'a projected quantity was below nought');
            self::assertFalse($point['lower']?->isNegative() ?? false, 'a band floor was below nought');
        }

        // And the reader is told, so a flat tail is not read as steady demand.
        self::assertNotNull($floored->floored);
        self::assertGreaterThan(0, $floored->floored['buckets']);
    }

    #[Test]
    public function a_demand_the_forecast_declined_to_project_is_not_assessable(): void
    {
        $result = $this->calculator->decide(
            'Insulin pen',
            $this->position('100'),
            $this->lead(),
            ReorderPolicy::defaults(601, 7),
            DemandRate::of(
                Projection::insufficient('Four measured months is too few.', 'أربعة أشهر مقاسة أقل من اللازم.'),
                Grain::MONTH,
            ),
            CarbonImmutable::parse(self::TODAY),
        );

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertSame('Four measured months is too few.', $result->reason);
    }

    #[Test]
    public function a_forecast_that_published_no_error_gets_no_safety_stock_and_a_warning(): void
    {
        /*
         * §33 withholds an error figure until it has measured over enough held-out windows, and a
         * safety stock is a multiple of that error. Standing in a nought would publish a reorder
         * point that looks like every other one; the point is published as the expected demand
         * alone and labelled a floor.
         */
        $result = $this->decide(onHand: '100', rmse: null);

        self::assertSame(ReorderRecommendation::SAFETY_UNMEASURABLE, $result->safetyBasis);
        self::assertNull($result->safetyStock);
        self::assertSame('90.000', $result->jsonSerialize()['reorder_point']);
        self::assertStringContainsString('No safety stock could be measured', $result->explain()[0]);
        self::assertTrue($this->hasWarning($result, 'published no error figure'));
    }

    #[Test]
    public function a_flat_cover_of_days_is_a_safety_stock_that_needs_no_measurement(): void
    {
        $result = $this->decide(onHand: '100', policy: [
            'safety_stock_method' => ReorderPolicy::SAFETY_COVERAGE_DAYS,
            'safety_stock_days' => 14,
        ]);

        self::assertSame(ReorderPolicy::SAFETY_COVERAGE_DAYS, $result->safetyBasis);
        self::assertSame('140.000', $result->jsonSerialize()['safety_stock']);
        self::assertSame('230.000', $result->jsonSerialize()['reorder_point']);
        self::assertStringContainsString('14 days of demand, as configured', $result->explain()[0]);
    }

    #[Test]
    public function no_safety_stock_by_choice_reads_differently_from_none_for_want_of_evidence(): void
    {
        $result = $this->decide(onHand: '100', policy: ['safety_stock_method' => ReorderPolicy::SAFETY_NONE]);

        self::assertSame(ReorderPolicy::SAFETY_NONE, $result->safetyBasis);
        self::assertSame('0.000', $result->jsonSerialize()['safety_stock']);
        self::assertSame('90.000', $result->jsonSerialize()['reorder_point']);
        self::assertStringContainsString('No safety stock is held, by configuration', $result->explain()[0]);
        self::assertFalse($this->hasWarning($result, 'published no error figure'));
    }

    #[Test]
    public function a_wait_with_no_measured_spread_leaves_that_term_out_and_says_so(): void
    {
        /*
         * Two deliveries give a wait and no spread. The term is omitted rather than set to nought,
         * which would read as a supplier who arrives on the same day every time — and the warning
         * is what stops the safety stock being taken for cover against a late one.
         */
        $result = $this->decide(onHand: '100', waits: [9, 9]);

        self::assertSame(ReorderPolicy::SAFETY_MEASURED, $result->safetyBasis);
        self::assertSame('8.863', $result->jsonSerialize()['safety_stock']);
        self::assertTrue($this->hasWarning($result, 'spread of the wait itself to be measured'));
        self::assertStringNotContainsString('and of this supplier\'s wait', $result->explain()[0]);
    }

    #[Test]
    public function a_cover_window_running_past_the_forecast_says_the_rest_is_an_extension(): void
    {
        $result = $this->decide(onHand: '100', policy: ['min_coverage_days' => 180]);

        self::assertSame(180, $result->targetDays);
        self::assertTrue($this->hasWarning($result, 'past the last bucket the forecast projected'));
    }

    #[Test]
    public function a_coverage_ceiling_shorter_than_the_wait_is_obeyed_and_reported(): void
    {
        /*
         * An order capped below the demand expected before it can be replaced guarantees a
         * shortfall. The configured ceiling is still obeyed — it is the owner's decision, and
         * §34 asks for it to be configurable — and the recommendation says what obeying it costs.
         */
        $result = $this->decide(onHand: '100', policy: ['max_coverage_days' => 4]);

        self::assertSame(4, $result->targetDays);
        self::assertSame(9, $result->coverDays);
        self::assertSame('68.285', $result->jsonSerialize()['order_up_to']);
        self::assertTrue($this->hasWarning($result, 'shorter than the 9 days'));
    }

    #[Test]
    public function a_coverage_floor_is_what_stops_the_order_being_the_reorder_point(): void
    {
        /*
         * With nothing configured the order-up-to level is the reorder point, which means ordering
         * a little, often. §34's coverage settings are how an owner says otherwise, and this is
         * the measurable difference: thirty days of cover turns an 18-unit order into 228.
         */
        $bare = $this->decide(onHand: '100');
        $covered = $this->decide(onHand: '100', policy: ['min_coverage_days' => 30]);

        self::assertSame('18.285', $bare->jsonSerialize()['suggested_quantity']);
        self::assertSame(9, $bare->targetDays);

        self::assertSame(30, $covered->targetDays);
        self::assertSame('328.285', $covered->jsonSerialize()['order_up_to']);
        self::assertSame('228.285', $covered->jsonSerialize()['suggested_quantity']);
        self::assertStringContainsString('30 days of cover', $covered->explain()[0]);
    }

    #[Test]
    public function packaging_rounds_the_order_up_and_the_sentence_says_it_did(): void
    {
        $result = $this->decide(onHand: '100', policy: [
            'min_coverage_days' => 30, 'order_multiple' => '50', 'minimum_order_qty' => '100',
        ]);

        self::assertSame('228.285', $result->jsonSerialize()['quantity_before_packaging']);
        self::assertSame('250.000', $result->jsonSerialize()['suggested_quantity']);
        self::assertStringContainsString('rounded up from 228.285 by the packaging configured', $result->explain()[0]);
    }

    #[Test]
    public function stock_reserved_beyond_any_open_order_makes_the_position_optimistic(): void
    {
        $result = $this->decide(onHand: '100', reserved: '30');

        self::assertTrue($this->hasWarning($result, 'optimistic by that much'));
        self::assertTrue($this->hasWarning($result, '30.000 units'));
    }

    #[Test]
    public function a_history_with_a_stock_out_in_it_makes_every_figure_a_floor(): void
    {
        /*
         * §33's scan feeds this. A month the shelf was empty records what could be sold rather than
         * what was wanted, so the forecast is low, the reorder point built on it is low, and next
         * month looks the same for the same reason. The warning is how that loop gets broken by
         * somebody reading it.
         */
        $result = $this->decide(onHand: '100', suppressed: true);

        self::assertTrue($this->hasWarning($result, 'a floor rather than a measurement'));
    }

    #[Test]
    public function an_entered_wait_and_a_supplier_wide_wait_each_say_what_they_are(): void
    {
        $entered = $this->calculator->decide(
            'Insulin pen',
            $this->position('100'),
            LeadTime::configured(BigDecimal::of('9'), 900, 'Wholesaler'),
            ReorderPolicy::defaults(601, 7),
            $this->rate(),
            CarbonImmutable::parse(self::TODAY),
        );

        $wide = $this->decide(onHand: '100', source: LeadTime::MEASURED_SUPPLIER);

        self::assertTrue($this->hasWarning($entered, 'figure entered for this product'));
        self::assertTrue($this->hasWarning($wide, 'orders of everything rather than of this product'));
        self::assertFalse($this->hasWarning($wide, 'figure entered for this product'));
    }

    #[Test]
    public function a_service_level_the_table_cannot_answer_gets_no_safety_stock(): void
    {
        $result = $this->decide(onHand: '100', policy: ['service_level' => '0.9630']);

        self::assertSame(ReorderRecommendation::SAFETY_UNMEASURABLE, $result->safetyBasis);
        self::assertSame('90.000', $result->jsonSerialize()['reorder_point']);
    }

    // ── The rate itself ────────────────────────────────────────────────────────────────

    #[Test]
    public function days_before_the_first_projected_bucket_take_its_rate(): void
    {
        /*
         * §33 trims the unfinished trailing bucket rather than reading it as a fall, so a monthly
         * forecast read mid-July begins on 1 August and the seventeen days between are not in it.
         * They take the first projected bucket's rate, which is the nearest thing the forecast
         * says about them.
         */
        $rate = $this->rate();
        $today = CarbonImmutable::parse(self::TODAY);

        self::assertSame('100', (string) $rate->over(10, $today)->strippedOfTrailingZeros());
        self::assertSame('10.00000000', (string) $rate->perDay());
        self::assertSame(31, $rate->bucketDays);
        self::assertFalse($rate->extendsBeyond(90, $today));
        self::assertTrue($rate->extendsBeyond(120, $today));
    }

    #[Test]
    public function an_error_measured_over_three_buckets_is_not_an_error_over_one(): void
    {
        /*
         * On a sparse series §33 compares methods on the total over a held-out window, so the
         * published error spans that window. Read as a per-bucket error it would understate the
         * safety stock by the square root of the span — a plausible figure, and a wrong one.
         */
        $one = $this->rate(rmse: BigDecimal::of('10'));
        $three = $this->rate(rmse: BigDecimal::of('10'), span: 3);

        self::assertSame('5.388159', (string) $one->spreadOver(9));
        self::assertSame('3.110855', (string) $three->spreadOver(9));
        self::assertSame(3, $three->errorSpan);
    }

    #[Test]
    public function a_product_with_no_projected_demand_has_no_depletion_date(): void
    {
        /*
         * Nought is a measured answer under §33 — a line that recorded nothing in every measured
         * bucket has a rate, and it is nought. What it does not have is a day it runs out, and
         * naming one, today or never, would be a claim about a shelf nothing is moving off.
         */
        $rate = $this->rate(monthly: ['0', '0', '0']);

        self::assertTrue($rate->isQuiet());
        self::assertNull($rate->daysToConsume(BigDecimal::of('100'), CarbonImmutable::parse(self::TODAY)));

        $result = $this->decide(onHand: '100', monthly: ['0', '0', '0']);

        self::assertSame(ReorderRecommendation::ADEQUATE, $result->risk);
        self::assertNull($result->depletionDate);
        self::assertNull($result->recommendedOrderDate);
        self::assertFalse($result->actionable());
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $monthly
     * @param  list<int>  $waits
     * @param  array<string, mixed>  $policy
     */
    private function decide(
        string $onHand,
        string $reserved = '0',
        string $outstandingDemand = '0',
        string $incoming = '0',
        array $monthly = ['310', '300', '310'],
        ?string $rmse = '10',
        array $waits = [7, 9, 11],
        string $source = LeadTime::MEASURED_PRODUCT,
        array $policy = [],
        bool $suppressed = false,
    ): ReorderRecommendation {
        return $this->calculator->decide(
            'Insulin pen',
            $this->position($onHand, $reserved, $outstandingDemand, $incoming),
            $this->lead($waits, $source),
            $this->policy($policy),
            $this->rate($monthly, $rmse === null ? null : BigDecimal::of($rmse), 1),
            CarbonImmutable::parse(self::TODAY),
            $suppressed,
        );
    }

    private function position(
        string $onHand,
        string $reserved = '0',
        string $outstandingDemand = '0',
        string $incoming = '0',
    ): InventoryPosition {
        return InventoryPosition::of(
            productId: 601,
            companyId: 7,
            productName: 'Insulin pen',
            onHand: BigDecimal::of($onHand),
            reserved: BigDecimal::of($reserved),
            odooAvailable: BigDecimal::of($onHand)->minus($reserved),
            outstandingDemand: BigDecimal::of($outstandingDemand),
            incoming: BigDecimal::of($incoming),
            unit: 'Units',
            nextIncomingDate: null,
        );
    }

    /**
     * @param  list<int>  $waits
     */
    private function lead(array $waits = [7, 9, 11], string $source = LeadTime::MEASURED_PRODUCT): LeadTime
    {
        return LeadTime::from($waits, $source, 900, 'Wholesaler', 0, 44);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function policy(array $fields = []): ReorderPolicy
    {
        $policy = ReorderPolicy::defaults(601, 7);

        return $fields === []
            ? $policy
            : $policy->filledFrom((object) (['id' => 1] + $fields), 'product', ReorderPolicy::FIELDS);
    }

    /**
     * @param  list<string>  $monthly
     */
    private function rate(array $monthly = ['310', '300', '310'], ?BigDecimal $rmse = null, int $span = 1): DemandRate
    {
        $points = [];
        $bucket = CarbonImmutable::parse('2026-08-01 00:00:00');

        foreach ($monthly as $value) {
            $points[] = [
                'bucket' => $bucket->toDateTimeString(),
                'value' => BigDecimal::of($value),
                'lower' => null,
                'upper' => null,
            ];
            $bucket = $bucket->addMonthNoOverflow();
        }

        return DemandRate::of(
            Projection::made(
                ForecastMethod::MOVING_AVERAGE,
                $points,
                $this->accuracy($rmse, $span),
                null,
                [],
                true,
            ),
            Grain::MONTH,
        );
    }

    private function accuracy(?BigDecimal $rmse, int $span): Accuracy
    {
        if ($rmse === null) {
            return Accuracy::unscoreable('One window only.', 'نافذة واحدة فقط.', 1, 30);
        }

        $pairs = array_fill(0, 4, [
            'actual' => BigDecimal::of('100'),
            'predicted' => BigDecimal::of('100')->minus($rmse),
        ]);

        return Accuracy::of($pairs, 4, $span > 1 ? ['en' => 'Window totals.', 'ar' => 'إجماليات النافذة.'] : null, $span);
    }

    private function hasWarning(ReorderRecommendation $result, string $needle): bool
    {
        foreach ($result->warnings as $warning) {
            if (str_contains($warning['en'], $needle)) {
                return true;
            }
        }

        return false;
    }
}
