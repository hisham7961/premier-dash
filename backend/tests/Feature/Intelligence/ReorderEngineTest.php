<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderPolicy;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Models\Product;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §34 end to end: four readers, one forecast and one recommendation.
 *
 * The arithmetic is pinned by `ReorderCalculatorTest`, which needs no database. What is pinned here
 * is the wiring — that the demand really comes from the sales history through §33's forecast, that
 * the wait really comes from the purchase history, that a rule an owner saved really reaches the
 * figure, that the cost is the last price actually paid, and that each of those arrives per company
 * rather than summed across the scope.
 *
 * The fixture is a flat twelve months of 300 units a month, a supplier who has twice taken ten days,
 * and fifty units on the shelf on 15 July 2026. Flat on purpose: a series with no error leaves the
 * safety stock at nought, so every figure below is the demand arithmetic alone and a change in it
 * is a change in this engine rather than in whichever method the forecast happened to choose.
 */
final class ReorderEngineTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-07-15 09:00:00';

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private int $productId;

    private ReorderEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse(self::TODAY, 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;
        $this->engine = app(ReorderEngine::class);

        $this->productId = $this->product(601, 'Amoxicillin 500mg');

        $this->balance('50');
        $this->flatMonths(24, '300');
        $this->completedPurchase(4001, '2026-04-01', '2026-04-11');
        $this->completedPurchase(4002, '2026-05-01', '2026-05-11');
    }

    #[Test]
    public function the_demand_behind_a_recommendation_is_the_measured_sales_history(): void
    {
        $result = $this->recommend();

        // Ten days of cover — the measured wait, with no review cycle configured — at 300 units
        // across a 31-day July. Nothing here is a parameter anybody typed.
        self::assertSame(10, $result->coverDays);
        self::assertSame('96.77419350', (string) $result->demandOverCover);
        self::assertSame('0.000000', (string) $result->safetyStock);
        self::assertSame(ReorderPolicy::SAFETY_MEASURED, $result->safetyBasis);
        self::assertSame('96.77419350', (string) $result->reorderPoint);

        // Fifty on the shelf against a reorder point of ninety-seven: short by forty-seven.
        self::assertSame('46.77419350', (string) $result->suggestedQuantity);
        // Critical rather than merely at risk: fifty units at ten a day is gone in five, and an
        // order placed today arrives on the tenth. The shelf is empty for the days in between
        // whatever anyone does now, which is a different thing to tell an owner.
        self::assertSame(ReorderRecommendation::CRITICAL, $result->risk);
    }

    #[Test]
    public function the_wait_is_the_one_the_purchase_history_shows(): void
    {
        $lead = $this->recommend()->leadTime;

        self::assertTrue($lead->measured);
        self::assertSame('10.00', $lead->jsonSerialize()['days']);
        self::assertSame(2, $lead->observations);
        self::assertSame('Wholesaler 700', $lead->supplierName);
    }

    #[Test]
    public function the_depletion_date_and_order_date_are_published(): void
    {
        $result = $this->recommend();

        // Fifty units at 300 a month runs out five days into the month; the order should have
        // gone in before that, which is why the recommended date is behind today.
        self::assertNotNull($result->depletionDate);
        self::assertNotNull($result->recommendedOrderDate);
        self::assertTrue($result->depletionDate >= '2026-07-15');
        self::assertTrue($result->recommendedOrderDate <= $result->depletionDate);
    }

    #[Test]
    public function a_coverage_rule_an_owner_saved_changes_the_quantity_and_not_the_point(): void
    {
        /*
         * §34's configurable coverage, proved through the whole chain rather than at the
         * calculator. Thirty days of cover does not move the reorder point — when to order is
         * still the wait — but it is what turns a 47-unit top-up into a month's worth.
         */
        $this->rule(['min_coverage_days' => 30]);

        $result = $this->recommend();

        self::assertSame('96.77419350', (string) $result->reorderPoint);
        self::assertSame(30, $result->targetDays);
        self::assertSame('290.32258050', (string) $result->orderUpTo);
        self::assertSame('240.32258050', (string) $result->suggestedQuantity);
        self::assertSame(30, $result->policy->minCoverageDays);
        self::assertSame('company', $result->policy->levelOf('min_coverage_days'));
    }

    #[Test]
    public function a_rule_saved_against_the_supplier_reaches_the_product_the_history_names(): void
    {
        /*
         * The reason the policy is resolved twice. Nothing on this rule names the product; it
         * names the supplier, and which supplier a product is bought from is something only the
         * purchase history knows. A single-pass engine would read this rule as applying to nothing.
         */
        $supplier = DB::table('partners')->where('odoo_id', 700)->value('id');

        $this->rule(['supplier_id' => $supplier, 'minimum_order_qty' => '500'], scope: 'supplier');

        $result = $this->recommend();

        self::assertSame('supplier', $result->policy->levelOf('minimum_order_qty'));
        // The arithmetic still asks for forty-seven; the supplier will not ship fewer than five
        // hundred, and §34 asks for the constraint to be applied rather than noted.
        self::assertSame('46.77419350', (string) $result->rawQuantity);
        self::assertSame('500.000000', (string) $result->suggestedQuantity);
    }

    #[Test]
    public function the_estimated_cost_is_the_last_price_actually_paid(): void
    {
        $result = $this->recommend();

        self::assertSame('KWD', $result->costCurrency);
        self::assertSame('2026-05-01', $result->costBasisDate);
        self::assertTrue(
            $result->estimatedCost->isEqualTo($result->suggestedQuantity->multipliedBy('1.500')),
            'The cost should be the suggested quantity at the last unit price paid.',
        );
    }

    #[Test]
    public function a_free_line_and_a_draft_order_are_not_what_a_product_costs(): void
    {
        /*
         * A sample shipped at nil and a quotation nobody confirmed are both prices in the mirror
         * and neither is a price this business agreed to pay. Either would be the newest row.
         */
        $this->completedPurchase(4003, '2026-06-01', '2026-06-11', price: '0');
        $this->completedPurchase(4004, '2026-06-20', '2026-06-30', price: '9.999', state: 'draft');

        $result = $this->recommend();

        self::assertSame('2026-05-01', $result->costBasisDate);
        self::assertTrue($result->estimatedCost->isEqualTo($result->suggestedQuantity->multipliedBy('1.500')));
    }

    #[Test]
    public function a_product_never_purchased_in_this_company_costs_nothing_it_can_name(): void
    {
        DB::table('purchase_orders')->update(['company_id' => $this->otherCompanyId]);
        DB::table('purchase_order_items')->update(['company_id' => $this->otherCompanyId]);

        $result = $this->recommend();

        self::assertNull($result->estimatedCost);
        self::assertNull($result->costCurrency);
        // And with no purchase history the wait is unknown, so no quantity is published at all.
        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertNull($result->suggestedQuantity);
        self::assertStringContainsString('no lead time to measure', (string) $result->reason);
        self::assertStringContainsString('مهلة', (string) $result->reasonAr);
    }

    #[Test]
    public function each_company_is_answered_on_its_own_stock_and_its_own_sales(): void
    {
        /*
         * The other company buys this product from the same wholesaler and has never sold one.
         * Added together the pair looks comfortable and settled; apart, one is critically short and
         * the other has no demand to project at all — and saying so is not the same as saying its
         * demand is nought, which would read as a product nobody wants.
         */
        $this->completedPurchase(4101, '2026-05-02', '2026-05-12', companyId: $this->otherCompanyId);

        $results = $this->recommendAcross([$this->companyId, $this->otherCompanyId]);

        self::assertSame('46.77419350', (string) $results[$this->companyId][$this->productId]->suggestedQuantity);

        $other = $results[$this->otherCompanyId][$this->productId];
        self::assertSame($this->otherCompanyId, $other->companyId);
        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $other->risk);
        self::assertSame('0.000', $other->position->jsonSerialize()['position']);
        self::assertTrue($other->leadTime->measured);
        self::assertStringContainsString('No sales of this product have been imported', (string) $other->reason);
        self::assertStringContainsString('لم تُستورد أي مبيعات', (string) $other->reasonAr);
    }

    #[Test]
    public function a_wait_an_owner_entered_answers_where_nothing_could_be_measured(): void
    {
        /*
         * §34's configurable supplier lead time, through the whole chain rather than at the reader.
         * Orders have been placed and none has been received in full, so there is a supplier and no
         * finished wait to measure. The twenty days an owner entered are what the reorder point is
         * built from — and the engine has to resolve the policy *before* it asks for the wait for
         * that to happen at all, which is the wiring under test.
         *
         * A measured wait would still beat this one: the figure is a stand-in for evidence, not an
         * override of it.
         */
        DB::table('shipments')->delete();
        $this->rule(['lead_time_days' => '20']);

        $result = $this->recommend();

        self::assertSame(LeadTime::CONFIGURED, $result->leadTime->source);
        self::assertSame(20, $result->coverDays);
        self::assertSame('193.54838700', (string) $result->demandOverCover);
        self::assertNotEmpty(array_filter(
            array_column($result->warnings, 'en'),
            static fn (string $w): bool => str_contains($w, 'figure entered for this product'),
        ));
    }

    #[Test]
    public function a_product_nobody_needs_to_order_carries_no_estimated_cost(): void
    {
        // A cost is what the recommended order would cost, and there is no recommended order.
        // Publishing one anyway would put a figure in a column next to the word "none".
        DB::table('inventory_balances')->update(['quantity' => '5000', 'available_quantity' => '5000']);

        $result = $this->recommend();

        self::assertFalse($result->actionable());
        self::assertSame(ReorderRecommendation::ADEQUATE, $result->risk);
        self::assertNull($result->estimatedCost);
        self::assertNull($result->costCurrency);
    }

    #[Test]
    public function a_sister_companys_full_shelf_does_not_hide_this_ones_empty_one(): void
    {
        /*
         * §58's rule that companies are never combined by default, in the place it hides best. This
         * company ran out in March. The other held a thousand units throughout, and a walk run over
         * the scope rather than the company reconstructs a pair that never dipped below a thousand
         * — so the stock-out disappears, and with it the warning that every figure on this product
         * is a floor. Nothing looks wrong: a figure is simply quieter than the truth.
         */
        $this->movement('2026-03-10 08:00:00', '400', out: true);
        $this->movement('2026-04-02 08:00:00', '50', out: false);
        $this->balance('1000', companyId: $this->otherCompanyId);

        $results = $this->recommendAcross([$this->companyId, $this->otherCompanyId]);

        self::assertNotEmpty(array_filter(
            array_column($results[$this->companyId][$this->productId]->warnings, 'en'),
            static fn (string $w): bool => str_contains($w, 'out of stock for part of the history'),
        ));
    }

    #[Test]
    public function a_month_the_engine_cannot_measure_is_a_hole_and_not_a_month_of_nought(): void
    {
        /*
         * §58: never treat missing data as zero. One month holds a line in a unit that does not
         * convert into the others, so that month has no single quantity to report and the engine
         * returns it as unmeasured. Read as nought instead, the same history would describe a
         * business that collapsed for a month and recovered — a perfectly ordinary-looking forecast
         * whose safety stock is sized for a variability that is an artefact of a unit of measure.
         *
         * Dropped, the hole lands next to the end of the history and §33's engine refuses to fit
         * across it. That refusal is the proof: a figure here would mean the month had been filled
         * in. The shelf and the wait are still answered, and the reason names the month.
         */
        $this->lineInAnIncompatibleUnit('2026-05-10 10:00:00');

        $result = $this->recommend();

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertNull($result->suggestedQuantity);
        self::assertStringContainsString('2026-05-01', (string) $result->reason);
        self::assertStringContainsString('not a bucket the business did not trade', (string) $result->reason);
        self::assertSame('50.000', $result->position->jsonSerialize()['position']);
        self::assertTrue($result->leadTime->measured);
    }

    #[Test]
    public function a_reader_without_the_sales_permission_is_told_which_one_was_missing(): void
    {
        /*
         * §27: an aggregate is a disclosure. The shelf is this reader's to see and the demand is
         * not, so the position and the supplier's wait are answered and every figure derived from
         * demand is refused by name — not returned as nought, which would read as a product
         * nobody wants.
         */
        $result = $this->recommend($this->userWith(
            [Permissions::INVENTORY_VIEW],
            [$this->companyId],
        ));

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $result->risk);
        self::assertSame('50.000', $result->position->jsonSerialize()['position']);
        self::assertTrue($result->leadTime->measured);
        self::assertNull($result->suggestedQuantity);
        self::assertStringContainsString('sales permission', (string) $result->reason);
        self::assertStringContainsString('صلاحية المبيعات', (string) $result->reasonAr);
    }

    #[Test]
    public function the_month_still_being_lived_through_is_not_a_month_of_collapsed_demand(): void
    {
        /*
         * Half of July is in the mirror and half has not happened. Read as a finished month it is
         * a 50% fall, and a forecast fitted to it would recommend half of what the business needs
         * — the single most expensive bug this engine could have, and invisible, because the
         * figure it produces looks like an ordinary forecast.
         */
        $this->salesOrder(9100, '2026-07-02 10:00:00', $this->companyId, 601, '140');

        self::assertSame('96.77419350', (string) $this->recommend()->demandOverCover);
    }

    #[Test]
    public function a_month_the_shelf_was_empty_is_published_as_a_floor_and_not_a_measurement(): void
    {
        /*
         * §33's stock-out flag, carried into §34's explanation. The shelf shows fifty units today
         * and every movement that led there, so walking back says March held none — and a month in
         * which nothing could be sold is not a month in which nothing was wanted.
         */
        $this->movement('2026-03-10 08:00:00', '400', out: true);
        $this->movement('2026-04-02 08:00:00', '50', out: false);

        $warnings = array_column($this->recommend()->warnings, 'en');

        self::assertNotEmpty(array_filter(
            $warnings,
            static fn (string $w): bool => str_contains($w, 'out of stock for part of the history'),
        ));
    }

    #[Test]
    public function a_history_too_short_to_measure_an_error_publishes_a_floor_and_calls_it_one(): void
    {
        /*
         * §34's uncertainty warning, and §33's refusal to fabricate. A safety stock is a forecast's
         * own measured error scaled to the cover window; a history too short for the backtest to
         * quote an error has no such measurement, and inventing one — a fortnight's cover, a flat
         * twenty per cent — would be an assumption wearing an exact decimal. So none is published,
         * the reorder point is the expected demand alone, and the warning says it is a floor.
         */
        DB::table('sales_orders')->where('date_order', '<', '2025-07-01')->delete();

        $result = $this->recommend();

        self::assertNull($result->safetyStock);
        self::assertSame(ReorderRecommendation::SAFETY_UNMEASURABLE, $result->safetyBasis);
        self::assertSame('96.77419350', (string) $result->reorderPoint);
        self::assertNotEmpty(array_filter(
            array_column($result->warnings, 'en'),
            static fn (string $w): bool => str_contains($w, 'floor rather than a target'),
        ));
    }

    #[Test]
    public function the_explanation_names_every_figure_in_both_languages(): void
    {
        // §34 asks for a calculation explanation beside the figures, which is the whole reason a
        // recommendation is trustworthy: an owner can follow it to the records.
        [$english, $arabic] = $this->recommend()->explain();

        self::assertStringContainsString('The wait is 10.0 days', $english);
        self::assertStringContainsString('96.774 units', $english);
        self::assertStringContainsString('reorder point at 96.774 against a position of 50.000', $english);
        self::assertStringContainsString('والانتظار 10.0 يوماً', $arabic);
        self::assertStringContainsString('96.774 وحدة', $arabic);
    }

    #[Test]
    public function more_products_than_one_answer_holds_are_cut_rather_than_half_answered(): void
    {
        $ids = range(900_000, 900_000 + ReorderEngine::MAX_PRODUCTS + 20);

        $results = $this->engine->recommend($ids, $this->context($this->userWithEverything([$this->companyId])));

        self::assertCount(ReorderEngine::MAX_PRODUCTS, $results[$this->companyId]);
    }

    #[Test]
    public function nothing_is_answered_for_a_reader_who_cannot_see_inventory(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        self::assertSame([], $this->engine->recommend([$this->productId], $this->context($user)));
        self::assertSame([], $this->engine->recommend([], $this->context($this->userWithEverything([$this->companyId]))));
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    private function recommend(?User $user = null): ReorderRecommendation
    {
        $user ??= $this->userWithEverything([$this->companyId]);

        $results = $this->engine->recommend([$this->productId], $this->context($user));

        self::assertArrayHasKey($this->companyId, $results);
        self::assertArrayHasKey($this->productId, $results[$this->companyId]);

        return $results[$this->companyId][$this->productId];
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<int, array<int, ReorderRecommendation>>
     */
    private function recommendAcross(array $companyIds): array
    {
        return $this->engine->recommend(
            [$this->productId],
            $this->context($this->userWithEverything($companyIds), $companyIds),
        );
    }

    /** @param list<int>|null $companyIds */
    private function context(User $user, ?array $companyIds = null): MetricContext
    {
        $companyIds ??= [$this->companyId];

        return MetricContext::from(
            app(CompanyContext::class)->resolve($user, $companyIds),
            // Deliberately a window this engine must ignore: a reorder question is about today.
            DateRange::of('2026-01-01', '2026-01-31'),
            'KWD',
        );
    }

    /** @param array<string, mixed> $columns */
    private function rule(array $columns, string $scope = 'company'): void
    {
        DB::table('inventory_thresholds')->insert([
            'company_id' => $scope === 'supplier' ? null : $this->companyId,
            'product_id' => null,
            'product_brand_id' => null,
            'warehouse_id' => null,
            'low_stock_qty' => null,
            'is_active' => true,
            'priority' => $scope === 'supplier' ? 20 : 40,
            'created_at' => now(),
            'updated_at' => now(),
            ...$columns,
        ]);
    }

    private function product(int $odooId, string $name): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
    }

    private function balance(string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 3001 + ($companyId ?? 0),
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Finished months of identical demand, ending with the month before today.
     *
     * Twenty-four of them because sixteen observations is what §33's backtest needs before it
     * will quote an error figure, and a safety stock is that error figure: a shorter history is
     * tested below, where it publishes no safety stock and says so.
     */
    private function flatMonths(int $count, string $monthly): void
    {
        $month = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait');

        for ($i = 0; $i < $count; $i++) {
            $this->salesOrder(
                9000 + $i,
                $month->subMonthsNoOverflow($i)->setTime(10, 0)->toDateTimeString(),
                $this->companyId,
                601,
                $monthly,
            );
        }
    }

    private function salesOrder(
        int $odooId,
        string $orderedAt,
        int $companyId,
        int $productOdooId,
        string $quantity,
    ): void {
        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $orderedAt, 'state' => 'sale',
            'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $companyId,
            'product_id' => $this->productId, 'product_odoo_id' => $productOdooId, 'name' => 'Line',
            // Delivered in full, so nothing is outstanding: the position under test is the shelf.
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $orderedAt,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completedPurchase(
        int $odooId,
        string $orderedOn,
        string $doneOn,
        string $price = '1.500',
        string $state = 'purchase',
        ?int $companyId = null,
    ): void {
        $companyId ??= $this->companyId;

        $partnerId = DB::table('partners')->where('odoo_id', 700)->value('id')
            ?? DB::table('partners')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 700, 'company_id' => null,
                'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
                'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'PO/'.$odooId, 'partner_id' => $partnerId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'state' => $state,
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'name' => 'Line', 'product_qty' => '100',
            // Received in full, so nothing of this is still incoming.
            'qty_received' => '100', 'qty_invoiced' => '100', 'price_unit' => $price,
            'discount' => '0', 'price_subtotal' => '0', 'price_total' => '0', 'price_tax' => '0',
            'currency_code' => 'KWD', 'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 5000,
            'company_id' => $companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A line measured in something that cannot be put on the same scale as the rest. */
    private function lineInAnIncompatibleUnit(string $at): void
    {
        $pieces = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 13, 'name' => 'Units',
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $litres = DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 21, 'name' => 'Litres',
            'category_odoo_id' => 2, 'unit_group' => 'category:2', 'reference_name' => 'Litres',
            'factor' => '1', 'factor_inv' => '1', 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->where('id', $this->productId)->update(['uom_id' => $pieces]);
        DB::table('sales_order_items')->update(['uom_id' => $pieces]);

        $this->salesOrder(9500, $at, $this->companyId, 601, '7');
        DB::table('sales_order_items')->where('odoo_id', 95000)->update(['uom_id' => $litres]);
    }

    private function movement(string $at, string $quantity, bool $out, ?int $companyId = null): void
    {
        DB::table('inventory_movements')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => (int) abs(crc32($at.($companyId ?? 0))) % 100000,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'quantity' => (string) BigDecimal::of($quantity)->abs(),
            'location_usage' => $out ? 'internal' : 'supplier',
            'location_dest_usage' => $out ? 'customer' : 'internal',
            'state' => 'done', 'date' => $at, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
