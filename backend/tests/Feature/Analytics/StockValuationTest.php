<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Stock valued at a cost nobody recorded.
 *
 * Odoo has no empty cost. A product nobody has costed carries standard_price 0.00, which is
 * the same thing it carries for a product that really is free. Multiplied by the quantity on
 * hand that is a silent zero: the line vanishes from the valuation while the total still
 * presents itself as the whole warehouse.
 *
 * One company, KWD, three products in one leaf internal location:
 *
 *   Costed A    12 units × 2.500 =  30.000
 *   Costed B     4 units × 7.250 =  29.000
 *   Uncosted C  40 units × 0     =   —      (excluded, and counted)
 *
 * Expected: 59.000 KWD, estimated, with one product reported as having no cost.
 */
final class StockValuationTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private MetricContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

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

        $this->stock('CST-A', '2.500000', '12');
        $this->stock('CST-B', '7.250000', '4');
        $this->stock('UNC-C', '0', '40');

        $user = $this->userWithEverything([$this->companyId]);
        $this->actingAs($user);

        $this->context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->companyId]),
            DateRange::of('2026-06-01', '2026-06-30'),
            'KWD',
        );
    }

    #[Test]
    public function stock_whose_cost_was_never_recorded_is_left_out_rather_than_valued_at_zero(): void
    {
        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        self::assertTrue($metric->isAvailable());
        self::assertSame('59.000', $metric->money()->toResponseString());
        self::assertSame(1, $metric->meta['products_without_cost']);
    }

    #[Test]
    public function a_warehouse_with_no_recorded_costs_at_all_withholds_the_figure(): void
    {
        Product::query()->where('default_code', '!=', 'UNC-C')->update(['standard_price' => 0]);

        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        self::assertFalse($metric->isAvailable());
        self::assertSame(3, $metric->meta['products_without_cost']);
    }

    private function stock(string $sku, string $cost, string $quantity): void
    {
        static $odooId = 400;
        $odooId++;

        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'template_odoo_id' => $odooId,
            'name' => $sku,
            'default_code' => $sku,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '10.000000',
            'standard_price' => $cost,
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId * 10,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $odooId,
            'location_odoo_id' => 7,
            'location_usage' => 'internal',
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'currency_code' => 'KWD',
        ]);
    }
}
