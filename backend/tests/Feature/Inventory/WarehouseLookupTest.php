<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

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
 * The warehouse picker's source list, and the filter it drives.
 *
 * The filter already existed on the stock endpoint and nothing could populate a control for
 * it, so the warehouse column was readable and not selectable. Two rules make the list
 * trustworthy: it holds only warehouses that actually hold stock, because an option that can
 * only ever return nothing teaches people the filter is broken; and it holds only the
 * caller's own companies' warehouses, because the names of another company's sites are that
 * company's business.
 */
final class WarehouseLookupTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private Warehouse $main;

    private Warehouse $cold;

    private Warehouse $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        InventoryLocation::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7,
            'company_id' => $this->companyId,
            'name' => 'Shelf',
            'complete_name' => 'WH/Stock/Shelf',
            'usage' => 'internal',
            'is_leaf' => true,
            'depth' => 2,
            'active' => true,
        ]);

        $this->main = $this->warehouse('Main Store', 'WH', $this->companyId);
        $this->cold = $this->warehouse('Cold Room', 'CR', $this->companyId);
        $this->theirs = $this->warehouse('Partner Depot', 'PD', $this->otherCompanyId);
        $empty = $this->warehouse('Closed Annexe', 'CA', $this->companyId);

        $this->stock('MASK-50', '120', $this->main);
        $this->stock('VIAL-10', '40', $this->cold);
        $this->stock('THEIR-1', '90', $this->theirs, $this->otherCompanyId);

        // `$empty` deliberately gets no stock row.
        $this->assertNotNull($empty->id);
    }

    #[Test]
    public function the_picker_offers_only_warehouses_that_hold_something(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/warehouses');

        $response->assertOk();
        $names = array_column($response->json('data'), 'name');

        $this->assertSame(['Cold Room', 'Main Store'], $names, 'Expected the two stocked warehouses, in name order.');
        $this->assertNotContains('Closed Annexe', $names);
    }

    #[Test]
    public function another_companys_sites_are_not_named(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/inventory/warehouses');

        $this->assertNotContains('Partner Depot', array_column($response->json('data'), 'name'));
    }

    #[Test]
    public function the_filter_the_picker_drives_narrows_the_stock_list(): void
    {
        $all = $this->actingAs($this->reader())->getJson('/api/v1/inventory/balances');
        $this->assertCount(2, $all->json('data'));

        $cold = $this->actingAs($this->reader())
            ->getJson('/api/v1/inventory/balances?warehouse_id='.$this->cold->id);

        $cold->assertOk();
        $rows = $cold->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('VIAL-10', $rows[0]['product']['sku']);
        $this->assertSame('Cold Room', $rows[0]['warehouse']);
    }

    #[Test]
    public function filtering_by_another_companys_warehouse_returns_nothing(): void
    {
        // The company scope already excludes the row; this pins it, because the filter takes
        // an id straight off the query string and an id is easy to guess.
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/inventory/balances?warehouse_id='.$this->theirs->id);

        $response->assertOk();
        $this->assertSame([], $response->json('data'));
    }

    #[Test]
    public function reading_stock_is_a_permission_and_so_is_reading_the_warehouse_list(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/inventory/warehouses')->assertForbidden();
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::INVENTORY_VIEW], [$this->companyId]);
    }

    private function warehouse(string $name, string $code, int $companyId): Warehouse
    {
        return Warehouse::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $companyId,
            'name' => $name,
            'code' => $code,
            'active' => true,
        ]);
    }

    private function stock(string $sku, string $quantity, Warehouse $warehouse, ?int $companyId = null): void
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($sku),
            'template_odoo_id' => crc32($sku),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $sku,
            'default_code' => $sku,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '10.000000',
            'standard_price' => '4.000000',
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($sku) + 1,
            'company_id' => $companyId ?? $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'location_odoo_id' => 7,
            'location_usage' => 'internal',
            'warehouse_id' => $warehouse->id,
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'currency_code' => 'KWD',
        ]);
    }
}
