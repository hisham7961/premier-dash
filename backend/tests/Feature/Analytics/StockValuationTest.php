<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use Carbon\CarbonImmutable;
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

    #[Test]
    public function a_costed_product_with_no_currency_is_excluded_and_counted_rather_than_fatal(): void
    {
        // `products.currency_code` is nullable, and one row out of eight thousand with nothing
        // in it used to reach `Money::of('')` through the aggregator and throw — turning the
        // whole inventory view into a 500 and taking the on-hand quantity and the low-stock
        // figures down with the valuation.
        Product::query()->where('default_code', 'CST-B')->update(['currency_code' => null]);

        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        // 12 × 2.500 only: B is costed, so it is not counted among the products with no cost,
        // and it is excluded on its own ground and counted on its own ground.
        self::assertTrue($metric->isAvailable());
        self::assertSame('30.000', $metric->money()->toResponseString());
        self::assertSame(1, $metric->meta['products_without_cost']);
        self::assertSame(1, $metric->meta['products_without_currency']);
    }

    #[Test]
    public function a_valued_balance_with_no_currency_is_named_on_the_authoritative_figure(): void
    {
        // The same silence on the other method. `stockValue()` has always guarded for a missing
        // currency and said nothing about what the guard removed, so the figure Odoo itself
        // priced read as the whole warehouse while being short by those balances.
        InventoryBalance::query()->update(['value' => '100.000000']);
        InventoryBalance::query()
            ->whereIn('product_id', Product::query()->where('default_code', 'UNC-C')->pluck('id'))
            ->update(['currency_code' => null]);

        $metric = app(InventoryMetrics::class)->stockValue($this->context);

        self::assertTrue($metric->isAvailable());
        self::assertSame('200.000', $metric->money()->toResponseString());
        self::assertSame(1, $metric->meta['balances_without_currency']);
    }

    #[Test]
    public function an_amount_with_no_currency_withholds_the_figure_instead_of_throwing(): void
    {
        // The defence underneath both of them: `MoneySum` used to catch only a missing rate, so
        // an unreadable currency code escaped as an InvalidArgumentException from four frames
        // down. It is the same kind of ignorance and is now counted and named.
        $sum = new MoneySum('KWD', app(CurrencyConverter::class));
        $sum->add('10.000', 'KWD', CarbonImmutable::parse('2026-06-15'), $this->companyId);
        $sum->add('5.000', '', CarbonImmutable::parse('2026-06-15'), $this->companyId);

        self::assertFalse($sum->isComplete());
        self::assertSame(1, $sum->withoutCurrency());
        self::assertSame(1, $sum->contributions());
        self::assertSame('1 amount carries no currency code.', $sum->failureSummary());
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
