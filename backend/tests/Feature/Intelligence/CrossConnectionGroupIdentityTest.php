<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\InventoryBalance;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the BI engine groups by must say which Odoo account it came from.
 *
 * Two Odoo databases both number their first product category 1 and their first customer 1.
 * Nothing in the number says which database produced it. The engine's *label* joins were written
 * with that in mind — `dim_partner.odoo_connection_id = f.odoo_connection_id` appears beside the
 * partner label and beside the journal label — but the *keys* it groups on, and four of its
 * reference joins, were not.
 *
 * Two different defects live here and this file keeps them apart, because they fail differently:
 *
 * - The **category** join matched `product_categories` on `odoo_id` alone, with no connection
 *   predicate. That is not a merge of two keys; it is a **row fan-out**. One order line matched
 *   one category row per connection holding that id, so a single KWD 100 line was reported as
 *   KWD 200 — and the row carried the *other* account's category name, to a reader holding no
 *   company in that account at all. Worse than anything else in the cluster on reachability: one
 *   company, named explicitly, no combined permission.
 *
 * - The **customer, supplier, salesperson and team** keys were the bare Odoo id, so two unrelated
 *   businesses collapsed into one group with one name. That needs a scope spanning two
 *   connections, which is one deliberate click away and sticky afterwards.
 *
 * Every assertion here is on the **values and the labels**, never on a row count. A count-only
 * assertion passes happily while the figure is doubled, which is how this survived a review round
 * and two audits.
 */
final class CrossConnectionGroupIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    #[Test]
    public function a_category_id_held_by_two_accounts_does_not_multiply_a_category_figure(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        // The same category id in both databases. Odoo numbers every database's categories from
        // 1, so this is not a contrived collision — it is the guaranteed state once a second
        // account is connected.
        $alphaCategory = ProductCategory::query()->create([
            'odoo_connection_id' => $alpha->id, 'odoo_id' => 7,
            'name' => 'Alpha Consumables', 'complete_name' => 'All / Alpha Consumables',
            'active' => true, 'synced_at' => now(),
        ]);
        ProductCategory::query()->create([
            'odoo_connection_id' => $beta->id, 'odoo_id' => 7,
            'name' => 'Beta Spare Parts', 'complete_name' => 'All / Beta Spare Parts',
            'active' => true, 'synced_at' => now(),
        ]);

        $this->lineInCategory($alpha->id, $alphaFirst->id, 7, '100');

        // The reader holds Alpha's first company only, and the request names it. No combined
        // permission is involved and no second account is in scope.
        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id]));

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'dimensions' => ['category'],
            'companies' => [$alphaFirst->id],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        $rows = $response->json('data.rows');

        self::assertCount(1, $rows);
        self::assertSame(
            '100.000',
            $rows[0]['metrics']['revenue']['value'],
            'One order line of 100 must be reported as 100, not once per connection holding the category id.',
        );
        self::assertSame(
            'All / Alpha Consumables',
            $rows[0]['labels']['category'],
            "The row must carry the reader's own account's category name, never the other account's.",
        );

        // The defect announced itself by contradicting the page: the row said 200.000 while the
        // totals on the same response said 100.000. They must agree.
        self::assertSame(
            $rows[0]['metrics']['revenue']['value'],
            $response->json('data.totals.revenue.value'),
            'A breakdown must add up to the total it is a breakdown of.',
        );

        // The key must identify the category, not merely name an Odoo id two accounts share.
        self::assertSame($alphaCategory->id, $rows[0]['keys']['category']);
    }

    #[Test]
    public function the_category_fan_out_is_closed_on_every_fact_source_that_joins_it(): void
    {
        // All four arms of the dimension carry the same join, so all four carried the same
        // defect. Inventory is the one an owner reads as "what is my stock worth by category".
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        foreach ([[$alpha->id, 'Alpha Consumables'], [$beta->id, 'Beta Spare Parts']] as [$connectionId, $name]) {
            ProductCategory::query()->create([
                'odoo_connection_id' => $connectionId, 'odoo_id' => 7,
                'name' => $name, 'complete_name' => 'All / '.$name,
                'active' => true, 'synced_at' => now(),
            ]);
        }

        $product = $this->product($alpha->id, 7);

        InventoryBalance::query()->create([
            'odoo_connection_id' => $alpha->id,
            'odoo_id' => 9001,
            'company_id' => $alphaFirst->id,
            'product_id' => $product->id,
            'product_odoo_id' => 700,
            'location_odoo_id' => 8,
            'location_usage' => 'internal',
            'quantity' => '4',
            'reserved_quantity' => '0',
            'available_quantity' => '4',
            'value' => '250',
            'currency_code' => 'KWD',
            'synced_at' => now(),
        ]);

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id]));

        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['stock_quantity'],
            'dimensions' => ['category'],
            'companies' => [$alphaFirst->id],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        $rows = $response->json('data.rows');

        self::assertCount(1, $rows);
        self::assertSame('All / Alpha Consumables', $rows[0]['labels']['category']);
        self::assertSame(
            '4',
            (string) $rows[0]['metrics']['stock_quantity']['value'],
            'Four units on hand must not be reported as eight because a second account shares the category id.',
        );
    }

    /**
     * Two accounts' partner 42 are two customers, with their own money under their own names.
     *
     * The engine's half of the same cause: the keys it GROUPED on were the bare Odoo id while the
     * label joins beside them were connection-scoped — `dim_partner.odoo_connection_id =
     * f.odoo_connection_id` is in the join template. The guard had been applied to the join and
     * not to the grouping, which is why nothing on the page contradicted itself: the row total
     * equalled the response total, both of them merged. Unlike the category fan-out above, there
     * was nothing for a reader to notice.
     *
     * Asserted on values and names. A count-only assertion passes while the figure is doubled.
     */
    #[Test]
    public function two_accounts_customers_with_the_same_odoo_id_are_two_rows_under_their_own_names(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->tradeWith($alpha->id, $alphaFirst->id, 42, 'Acme Trading', '100', 9, 'Alpha Rep', 5, 'Alpha Team');
        $this->tradeWith($beta->id, $betaFirst->id, 42, 'Beta Stores', '60', 9, 'Beta Rep', 5, 'Beta Team');

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id, $betaFirst->id]));

        $rows = $this->breakdown('customer', [$alphaFirst->id, $betaFirst->id]);

        self::assertSame(
            ['Acme Trading' => '100.000', 'Beta Stores' => '60.000'],
            $rows,
            'One row of 160.000 publishes one account\'s revenue against the other account\'s '
            .'named customer — a wrong number and a relationship that does not exist.',
        );

        $totals = $this->totals(
            ['revenue', 'customer_count', 'revenue_per_customer'],
            [$alphaFirst->id, $betaFirst->id],
        );

        self::assertSame('160.000', $totals['revenue']);
        self::assertSame(2, $totals['customer_count']);
        self::assertSame(
            '80.000',
            $totals['revenue_per_customer'],
            'Revenue over two customers is 80. Over one merged customer it is 160, and the '
            .'headline count that produced it read 1.',
        );
    }

    /**
     * The salesperson and the team, which the refutation reproduced and nobody had predicted.
     *
     * `salesperson_odoo_id` and `team_odoo_id` are Odoo ids on the order itself and were keyed
     * bare, so a combined scope reported one rep with both accounts' revenue under the other
     * account's rep's name. The labels are asserted here for that reason: the figure alone does
     * not show whose name is on it.
     */
    #[Test]
    public function two_accounts_salespeople_and_teams_with_the_same_odoo_id_stay_apart(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->tradeWith($alpha->id, $alphaFirst->id, 42, 'Acme Trading', '100', 9, 'Alpha Rep', 5, 'Alpha Team');
        $this->tradeWith($beta->id, $betaFirst->id, 43, 'Beta Stores', '60', 9, 'Beta Rep', 5, 'Beta Team');

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id, $betaFirst->id]));

        self::assertSame(
            ['Alpha Rep' => '100.000', 'Beta Rep' => '60.000'],
            $this->breakdown('salesperson', [$alphaFirst->id, $betaFirst->id]),
        );

        self::assertSame(
            ['Alpha Team' => '100.000', 'Beta Team' => '60.000'],
            $this->breakdown('sales_team', [$alphaFirst->id, $betaFirst->id]),
        );
    }

    /**
     * The supplier side, keyed and counted the same way.
     *
     * `supplier_count`'s own partner join already carried `odoo_connection_id`; the
     * `count(distinct …)` beside it did not.
     */
    #[Test]
    public function two_accounts_suppliers_with_the_same_odoo_id_are_two_suppliers(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->supplierOrder($alpha->id, $alphaFirst->id, 41, 'Alpha Instruments', '250');
        $this->supplierOrder($beta->id, $betaFirst->id, 41, 'Beta Instruments', '550');

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id, $betaFirst->id]));

        $totals = $this->totals(
            ['purchase_total', 'supplier_count'],
            [$alphaFirst->id, $betaFirst->id],
            source: 'purchase_orders',
        );

        self::assertSame('800.000', $totals['purchase_total']);
        self::assertSame(
            2,
            $totals['supplier_count'],
            'Two accounts\' partner 41 are two suppliers. One was the merge.',
        );

        self::assertSame(
            ['Alpha Instruments' => '250.000', 'Beta Instruments' => '550.000'],
            $this->breakdown('supplier', [$alphaFirst->id, $betaFirst->id], 'purchase_total'),
        );
    }

    /**
     * A STORED filter naming a counterparty by bare Odoo id matches nothing, and does not error.
     *
     * The consequence of the key change that no cache version reaches. `MetricRegistry::version()`
     * fingerprints the dimension expressions, so every CACHED row is re-addressed automatically —
     * but a saved analysis, a saved dashboard widget and a stored insight dismissal are not
     * caches: they hold the key shape as DATA, in `saved_analyses.definition`,
     * the dashboard widget definitions and `insight_decisions.subject`.
     *
     * This pins what happens to one, so the board records the behaviour rather than a prediction:
     * the filter compares a text identity against the stored number, matches no row, and returns
     * an empty result with state ok. Not a 500, and not — which would be far worse — a filter
     * that silently matched both accounts' partner 42.
     *
     * Nothing here repairs the stored value, and on a two-connection installation nothing can:
     * `42` does not say which account, which is the whole defect. On a single-connection
     * installation it is derivable, and whether to migrate those is the owner's call.
     */
    #[Test]
    public function a_stored_filter_holding_a_bare_odoo_id_matches_no_rows_rather_than_both(): void
    {
        [$alpha, $alphaFirst, , $beta, $betaFirst] = $this->seedTwoConnections();

        $this->tradeWith($alpha->id, $alphaFirst->id, 42, 'Acme Trading', '100', 9, 'Alpha Rep', 5, 'Alpha Team');
        $this->tradeWith($beta->id, $betaFirst->id, 42, 'Beta Stores', '60', 9, 'Beta Rep', 5, 'Beta Team');

        Sanctum::actingAs($this->userWithEverything([$alphaFirst->id, $betaFirst->id]));

        $stale = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
            'filters' => ['customer' => [42]],
            'companies' => [$alphaFirst->id, $betaFirst->id],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        self::assertSame([], $stale->json('data.rows'));

        // The same question with the identity the breakdown now emits answers with one account's
        // trade, which is what the stored filter meant on the day it was saved.
        $current = $this->postJson('/api/v1/analytics/query', [
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
            'filters' => ['customer' => [$alpha->id.':42']],
            'companies' => [$alphaFirst->id, $betaFirst->id],
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        self::assertSame(
            ['Acme Trading' => '100.000'],
            $this->rowsOf($current->json('data.rows'), 'customer', 'revenue'),
        );
    }

    /**
     * One figure per label, so the assertion says whose money it is.
     *
     * @param  list<int>  $companies
     * @return array<string, ?string>
     */
    private function breakdown(string $dimension, array $companies, string $metric = 'revenue'): array
    {
        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => [$metric],
            'dimensions' => [$dimension],
            'companies' => $companies,
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        return $this->rowsOf($response->json('data.rows'), $dimension, $metric);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, ?string>
     */
    private function rowsOf(array $rows, string $dimension, string $metric): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[(string) $row['labels'][$dimension]] = $row['metrics'][$metric]['value'] ?? null;
        }

        ksort($out);

        return $out;
    }

    /**
     * @param  list<string>  $metrics
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function totals(array $metrics, array $companies, string $source = 'sales_lines'): array
    {
        $response = $this->postJson('/api/v1/analytics/query', [
            'metrics' => $metrics,
            'dimensions' => [],
            'companies' => $companies,
            'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            'currency' => 'KWD',
        ])->assertOk();

        $out = [];

        foreach ($metrics as $metric) {
            $out[$metric] = $response->json('data.totals.'.$metric.'.value');
        }

        return $out;
    }

    /** A confirmed order with a line, in one account, to one partner, through one rep and team. */
    private function tradeWith(
        int $connectionId,
        int $companyId,
        int $partnerOdooId,
        string $partnerName,
        string $net,
        int $salespersonOdooId,
        string $salespersonName,
        int $teamOdooId,
        string $teamName,
    ): void {
        static $odooId = 60000;
        $odooId++;

        $date = CarbonImmutable::parse('2026-06-15 09:00:00');

        Partner::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $partnerOdooId,
            'company_id' => null,
            'name' => $partnerName,
            'display_name' => $partnerName,
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
            'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'SO/'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId,
            'partner_name' => $partnerName,
            'salesperson_odoo_id' => $salespersonOdooId,
            'salesperson_name' => $salespersonName,
            'team_odoo_id' => $teamOdooId,
            'team_name' => $teamName,
            'date_order' => $date,
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => $net,
            'amount_total_company' => $net,
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $odooId,
            'company_id' => $companyId,
            'product_odoo_id' => null,
            'name' => 'A line',
            'product_uom_qty' => '1',
            'price_unit' => $net,
            'price_subtotal' => $net,
            'price_total' => $net,
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'order_date' => $date,
        ]);
    }

    /** A confirmed purchase order in one account, to one supplier. */
    private function supplierOrder(int $connectionId, int $companyId, int $partnerOdooId, string $name, string $net): void
    {
        static $odooId = 70000;
        $odooId++;

        Partner::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $partnerOdooId,
            'company_id' => null,
            'name' => $name,
            'display_name' => $name,
            'is_company' => true,
            'is_customer' => false,
            'is_supplier' => true,
            'customer_rank' => 0,
            'supplier_rank' => 1,
            'active' => true,
            'synced_at' => now(),
        ]);

        PurchaseOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'PO/'.$odooId,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => $name,
            'date_order' => CarbonImmutable::parse('2026-06-15 09:00:00'),
            'state' => 'purchase',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
        ]);
    }

    private function product(int $connectionId, int $categoryOdooId): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => 700,
            'name' => 'A product',
            'default_code' => 'SKU-700',
            'category_odoo_id' => $categoryOdooId,
            'product_type' => 'consu',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function lineInCategory(int $connectionId, int $companyId, int $categoryOdooId, string $net): void
    {
        $product = $this->product($connectionId, $categoryOdooId);
        $date = CarbonImmutable::parse('2026-06-15 09:00:00');

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => 4242,
            'company_id' => $companyId,
            'name' => 'SO/4242',
            'partner_odoo_id' => 500,
            'commercial_partner_odoo_id' => 500,
            'partner_name' => 'A Customer',
            'date_order' => $date,
            'state' => 'sale',
            'currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1',
            'amount_untaxed_company' => $net,
            'amount_total_company' => $net,
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => 42420,
            'sales_order_id' => $order->id,
            'order_odoo_id' => 4242,
            'company_id' => $companyId,
            'product_id' => $product->id,
            'product_odoo_id' => 700,
            'name' => 'A line',
            'product_uom_qty' => '1',
            'price_unit' => $net,
            'price_subtotal' => $net,
            'price_total' => $net,
            'price_tax' => '0',
            'currency_code' => 'KWD',
            'order_date' => $date,
        ]);
    }
}
