<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The order of a set is information about the values in it.
 *
 * Stock valuation is a separate permission from stock visibility: a reader holding
 * `inventory.view` without `inventory.view_valuation` sees quantities and gets the value
 * column dropped from the report entirely — from the header as well as the rows. But the
 * records could still be *ordered* by that column. Three products returned in value order is
 * three products' valuations, bounded above and below by their neighbours, recovered by
 * sorting rather than by reading.
 *
 * `meta.sortable` was always derived from `columnsFor($user)` and always named the right
 * keys; the resolver validated against the source's unfiltered sort map, so the API named
 * the permitted keys and then accepted the others anyway. The fixture here is arranged so
 * the three orders — by value, by quantity, and by name — are all different, because a test
 * where two of them coincide cannot tell a refusal from a coincidence.
 */
final class SortOrderPermissionTest extends TestCase
{
    use RefreshDatabase;

    private User $stockOnly;

    private User $withValuation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();

        // `InventoryBalance::physical()` admits a position only where its location exists and
        // is a leaf, so without this the report is correct and empty and every assertion
        // below passes for the wrong reason.
        InventoryLocation::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 7,
            'company_id' => $first->id, 'name' => 'Stock',
            'usage' => 'internal', 'is_leaf' => true, 'active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 9601,
            'company_id' => $first->id, 'name' => 'Shuwaikh', 'code' => 'SHW', 'active' => true,
        ]);

        /*
         * Chosen so that no two of the orderings coincide, in either direction.
         *
         *                 quantity   value
         *   Alpha             90      300
         *   Beta              10      500
         *   Gamma             50      100
         *
         *   by value desc:  Beta, Alpha, Gamma      by value asc:  Gamma, Alpha, Beta
         *   by quantity desc: Alpha, Gamma, Beta    by quantity asc: Beta, Gamma, Alpha
         *   by name asc:    Alpha, Beta, Gamma
         *
         * The first arrangement tried had the two figures as mirror images of one another, so
         * sorting by value ascending and by quantity descending gave the same three rows and
         * the test could not tell a refusal from a coincidence.
         */
        $ledger = [
            ['Alpha Syringes', 'SKU-A', '90', '300.000000'],
            ['Beta Gauze', 'SKU-B', '10', '500.000000'],
            ['Gamma Swabs', 'SKU-G', '50', '100.000000'],
        ];

        $odooId = 9610;

        foreach ($ledger as [$name, $sku, $quantity, $value]) {
            $product = Product::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => ++$odooId,
                'company_id' => null, 'name' => $name, 'default_code' => $sku,
                'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units',
                'list_price' => '5.000', 'standard_price' => '3.000',
                'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
            ]);

            InventoryBalance::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId * 10,
                'company_id' => $first->id, 'product_id' => $product->id,
                'product_odoo_id' => $product->odoo_id, 'location_odoo_id' => 7,
                'location_usage' => 'internal', 'warehouse_id' => $warehouse->id,
                'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
                'value' => $value, 'currency_code' => 'KWD', 'synced_at' => now(),
            ]);
        }

        $this->stockOnly = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW],
            [$first->id],
        );

        $this->withValuation = $this->userWith(
            [Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW, Permissions::INVENTORY_VIEW_VALUATION],
            [$first->id],
        );
    }

    /** @return list<string> */
    private function products(User $user, string $query): array
    {
        $response = $this->actingAs($user)->getJson('/api/v1/reports/inventory_balances?'.$query);

        $response->assertOk();

        return array_column($response->json('data.rows'), 'product');
    }

    #[Test]
    public function a_reader_without_valuation_cannot_order_the_stock_by_its_value(): void
    {
        $order = $this->products($this->stockOnly, 'sort=value&direction=desc');

        // Not the valuation ranking. What they get instead is the report's own default,
        // quantity, in the direction they asked for — a column they are allowed to see and
        // are already reading.
        self::assertNotSame(['Beta Gauze', 'Alpha Syringes', 'Gamma Swabs'], $order);
        self::assertSame(['Alpha Syringes', 'Gamma Swabs', 'Beta Gauze'], $order);
    }

    #[Test]
    public function the_other_end_of_that_ranking_is_refused_as_well(): void
    {
        // Ascending recovers the same information from the other side, and a fix that
        // only guarded one direction would read as a fix.
        $order = $this->products($this->stockOnly, 'sort=value&direction=asc');

        self::assertNotSame(['Gamma Swabs', 'Alpha Syringes', 'Beta Gauze'], $order, 'That is value ascending.');
        self::assertSame(['Beta Gauze', 'Gamma Swabs', 'Alpha Syringes'], $order, 'Quantity ascending, as asked.');
    }

    #[Test]
    public function the_value_column_is_absent_from_that_reader_s_report_entirely(): void
    {
        $response = $this->actingAs($this->stockOnly)
            ->getJson('/api/v1/reports/inventory_balances?sort=value&direction=desc')
            ->assertOk();

        $columns = array_column($response->json('data.columns'), 'id');

        self::assertNotContains('value', $columns);
        self::assertContains('quantity', $columns);

        // And the report does not advertise a key it will not honour.
        self::assertNotContains('value', $response->json('meta.sortable'));
        self::assertSame('quantity', $response->json('meta.sort'));
    }

    #[Test]
    public function a_reader_who_may_see_the_valuation_still_sorts_by_it(): void
    {
        // The control. A permission check that refuses everybody is not a permission check,
        // and this is the assertion that would catch a fix that simply dropped the key.
        $order = $this->products($this->withValuation, 'sort=value&direction=desc');

        self::assertSame(['Beta Gauze', 'Alpha Syringes', 'Gamma Swabs'], $order);

        $ascending = $this->products($this->withValuation, 'sort=value&direction=asc');

        self::assertSame(['Gamma Swabs', 'Alpha Syringes', 'Beta Gauze'], $ascending);

        // And they are told it is a key they may use.
        $response = $this->actingAs($this->withValuation)
            ->getJson('/api/v1/reports/inventory_balances?sort=value&direction=desc')
            ->assertOk();

        self::assertContains('value', $response->json('meta.sortable'));
        self::assertSame('value', $response->json('meta.sort'));
    }

    #[Test]
    public function a_column_both_readers_may_see_is_sortable_by_both(): void
    {
        // The sorting a stock reader is entitled to has not been narrowed by the fix.
        self::assertSame(
            ['Alpha Syringes', 'Beta Gauze', 'Gamma Swabs'],
            $this->products($this->stockOnly, 'sort=product&direction=asc'),
        );

        self::assertSame(
            ['Alpha Syringes', 'Beta Gauze', 'Gamma Swabs'],
            $this->products($this->withValuation, 'sort=product&direction=asc'),
        );
    }
}
