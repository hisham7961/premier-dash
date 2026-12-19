<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductCategory;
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
