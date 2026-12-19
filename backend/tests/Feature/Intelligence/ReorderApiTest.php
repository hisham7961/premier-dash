<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §34 over HTTP: the route, its permissions, its grouping and what its envelope promises.
 *
 * The arithmetic is pinned by `ReorderCalculatorTest` and the wiring by `ReorderEngineTest`. What is
 * pinned here is everything a client sees: who may ask, which products are answered when none are
 * named, how a supplier-grouped report adds up, and the two sentences the envelope carries — that
 * nothing here raises a purchase order, and that a budget is reported rather than enforced.
 */
final class ReorderApiTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $productId;

    private int $quietProductId;

    private int $supplierId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->productId = $this->product(601, 'Amoxicillin 500mg');
        $this->quietProductId = $this->product(602, 'Paracetamol 500mg');

        $this->supplierId = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 700, 'company_id' => null,
            'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
            'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->balance($this->productId, 3001, '50');
        $this->balance($this->quietProductId, 3002, '900');

        for ($i = 0; $i < 24; $i++) {
            $this->monthlySale(9000 + $i, $i, $this->productId, 601, '300');
        }

        $this->completedPurchase(4001, '2026-05-01', '2026-05-11', $this->productId);
    }

    #[Test]
    public function a_reader_without_the_inventory_permission_is_refused_the_route(): void
    {
        Sanctum::actingAs($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        ));

        $this->getJson($this->url())->assertForbidden();
    }

    #[Test]
    public function the_answer_carries_every_figure_section_34_asks_to_be_shown(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson($this->url(['products' => [$this->productId]]))->assertOk();

        $row = $response->json('data.0');

        foreach ([
            'product', 'risk', 'on_hand', 'incoming', 'inventory_position', 'expected_demand_over_cover',
            'depletion_date', 'reorder_point', 'suggested_quantity', 'recommended_order_date',
            'estimated_cost', 'cost_currency', 'explanation', 'explanation_ar', 'warnings',
        ] as $field) {
            self::assertArrayHasKey($field, $row, "§34 asks for '{$field}' beside the figure.");
        }

        self::assertSame($this->companyId, $row['company_id']);
        self::assertSame(ReorderRecommendation::CRITICAL, $row['risk']);
        self::assertSame('50.000', $row['inventory_position']);
        self::assertSame('KWD', $row['cost_currency']);
        self::assertStringContainsString('reorder point', $row['explanation']);
    }

    #[Test]
    public function the_envelope_says_what_this_route_will_never_do(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $meta = $this->getJson($this->url(['products' => [$this->productId]]))->assertOk()->json('meta');

        // §34 and §58 both forbid it, and this is the one screen where a reader could reasonably
        // assume otherwise — so the promise is on the payload and not only in the documentation.
        self::assertStringContainsString('Nothing here writes', $meta['never_creates_purchase_orders']);
        self::assertStringContainsString('أودو', $meta['never_creates_purchase_orders_ar']);
        self::assertStringContainsString('not applied to it', $meta['budgets_are_not_enforced']);
        // The position definition travels with the figures that were derived from it.
        self::assertStringContainsString('Reserved stock is counted once', $meta['position']['definition']);
        self::assertSame(ReorderEngine::HISTORY_MONTHS, $meta['history_months']);
        self::assertSame([$this->companyId], $meta['companies']);
    }

    #[Test]
    public function naming_no_products_asks_about_the_watch_list(): void
    {
        /*
         * A reorder screen opens on something. The configured low-stock list is what an owner
         * already watches — and its limitation is stated rather than hidden: the list needs a
         * threshold somebody typed, so the quiet product with nine hundred units and no rule is
         * not on it, and neither would a product with no rule and nothing on the shelf be.
         */
        DB::table('inventory_thresholds')->insert([
            'company_id' => $this->companyId, 'product_id' => $this->productId,
            'low_stock_qty' => '200', 'is_active' => true, 'priority' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson($this->url())->assertOk();

        self::assertSame('low_stock_list', $response->json('meta.products_from'));
        self::assertSame(1, $response->json('meta.products_asked'));
        self::assertSame($this->productId, $response->json('data.0.product_id'));
    }

    #[Test]
    public function a_supplier_grouped_report_adds_up_per_currency_and_names_the_budget(): void
    {
        DB::table('inventory_thresholds')->insert([
            // A budget names a company: `ThresholdController` refuses one that does not, because
            // spending is done out of a company's own money.
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'purchase_budget' => '5000.000000', 'is_active' => true, 'priority' => 20,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson($this->url([
            'products' => [$this->productId, $this->quietProductId],
            'group_by' => 'supplier',
        ]))->assertOk();

        $groups = collect($response->json('data'))->keyBy(
            static fn (array $group): string => (string) ($group['supplier_id'] ?? 'unknown'),
        );

        $named = $groups[(string) $this->supplierId];
        self::assertSame('Wholesaler 700', $named['supplier']);
        self::assertSame(1, $named['count']);
        self::assertSame('5000.000000', $named['purchase_budget']);
        // 46.77419350 units at the 1.500 last paid. Reported under its own currency code rather
        // than added to anything: a single total would need a rate, and a rate needs a date.
        self::assertSame(['KWD' => '70.16129025000000'], $named['estimated_cost']);

        // The product nobody has ever bought has no supplier to group under and is not dropped:
        // a line with no purchase history is exactly the one worth noticing on a buying list.
        self::assertArrayHasKey('unknown', $groups->all());
        self::assertNull($groups['unknown']['purchase_budget']);
        self::assertSame([], $groups['unknown']['estimated_cost']);
    }

    #[Test]
    public function the_list_is_read_worst_first_and_can_be_narrowed_to_what_can_be_acted_on(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $all = $this->getJson($this->url([
            'products' => [$this->quietProductId, $this->productId],
        ]))->assertOk();

        // Critical before not-assessable, whatever order the caller named them in.
        self::assertSame(
            [ReorderRecommendation::CRITICAL, ReorderRecommendation::NOT_ASSESSABLE],
            array_column($all->json('data'), 'risk'),
        );
        self::assertSame(1, $all->json('meta.actionable'));
        self::assertSame(1, $all->json('meta.by_risk.critical'));
        self::assertSame(['KWD' => '70.16129025000000'], $all->json('meta.estimated_cost'));

        $actionable = $this->getJson($this->url([
            'products' => [$this->quietProductId, $this->productId],
            'actionable_only' => 1,
        ]))->assertOk();

        self::assertCount(1, $actionable->json('data'));
        self::assertSame($this->productId, $actionable->json('data.0.product_id'));

        $byRisk = $this->getJson($this->url([
            'products' => [$this->quietProductId, $this->productId],
            'risk' => [ReorderRecommendation::NOT_ASSESSABLE],
        ]))->assertOk();

        self::assertSame([$this->quietProductId], array_column($byRisk->json('data'), 'product_id'));
    }

    #[Test]
    public function a_reader_who_may_see_stock_but_not_sales_is_answered_rather_than_refused(): void
    {
        /*
         * §27: hiding the screen is not the answer, and neither is a quantity computed as though
         * nothing were selling. The shelf and the supplier's wait are this reader's to see; the
         * quantity is refused by name, on the row, in both languages.
         */
        Sanctum::actingAs($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW],
            [$this->companyId],
        ));

        $row = $this->getJson($this->url(['products' => [$this->productId]]))
            ->assertOk()
            ->json('data.0');

        self::assertSame(ReorderRecommendation::NOT_ASSESSABLE, $row['risk']);
        self::assertSame('50.000', $row['inventory_position']);
        self::assertNull($row['suggested_quantity']);
        self::assertStringContainsString('sales permission', (string) $row['reason']);
        self::assertStringContainsString('صلاحية المبيعات', (string) $row['reason_ar']);
    }

    #[Test]
    public function another_companys_shelf_is_not_in_this_answer(): void
    {
        $this->balance($this->productId, 3003, '7000', companyId: $this->otherCompanyId);

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $response = $this->getJson($this->url([
            'products' => [$this->productId],
            'companies' => [$this->otherCompanyId],
        ]))->assertOk();

        // Asking for a company outside the granted scope narrows it to nothing rather than
        // widening it: ResolveCompanyContext intersects before the controller sees it.
        self::assertSame([], $response->json('meta.companies'));
        self::assertSame([], $response->json('data'));
    }

    #[Test]
    public function asking_about_more_products_than_one_answer_holds_is_refused_with_the_limit(): void
    {
        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->getJson($this->url(['products' => range(1, ReorderEngine::MAX_PRODUCTS + 1)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('products');
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $query */
    private function url(array $query = []): string
    {
        return '/api/v1/analytics/reorder'.($query === [] ? '' : '?'.http_build_query($query));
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

    private function balance(int $productId, int $odooId, string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function monthlySale(
        int $odooId,
        int $monthsAgo,
        int $productId,
        int $productOdooId,
        string $quantity,
    ): void {
        $at = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait')
            ->subMonthsNoOverflow($monthsAgo)
            ->setTime(10, 0)
            ->toDateTimeString();

        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $at, 'state' => 'sale', 'invoice_status' => 'invoiced',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $this->companyId,
            'product_id' => $productId, 'product_odoo_id' => $productOdooId, 'name' => 'Line',
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $at,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completedPurchase(int $odooId, string $orderedOn, string $doneOn, int $productId): void
    {
        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'PO/'.$odooId, 'partner_id' => $this->supplierId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $this->companyId, 'product_id' => $productId, 'product_odoo_id' => 601,
            'name' => 'Line', 'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 5000,
            'company_id' => $this->companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
