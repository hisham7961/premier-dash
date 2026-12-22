<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\CurrencyRate;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
    public function a_per_company_cost_is_converted_from_its_own_currency(): void
    {
        // The reader's half of the company-dependent cost. `standard_price` is read once per
        // company, in THAT company's currency, and `product_company_costs` now records it.
        // `products.currency_code` is the product's SELLING currency as the first company in the
        // context reported it, so pairing the per-company amount with it priced one company's cost
        // in another's and then converted it again — the error is the whole of the exchange rate.
        // Odoo's convention: the rate is how many of the foreign currency one of the base buys,
        // so eight AED to the dinar.
        $this->rate('AED', '8');
        $this->companyCost('CST-A', '20.000000', 'AED');

        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        self::assertTrue($metric->isAvailable());
        // 12 × 20.000 AED = 240.000 AED = 30.000 KWD, plus B's 4 × 7.250 KWD. Read as KWD the
        // per-company cost would have published 269.000.
        self::assertSame('59.000', $metric->money()->toResponseString());
    }

    #[Test]
    public function a_per_company_cost_with_no_currency_is_uncosted_rather_than_the_products_currency(): void
    {
        // A row written before the sync recorded the currency, or one whose company currency Odoo
        // did not answer, says what the cost is and not what it is denominated in. That is missing
        // data, and missing data is never the product's selling currency: converting it is exactly
        // how one company's cost came to be priced in another's. It is excluded and counted, on the
        // same ground as a product whose own currency is missing.
        $this->companyCost('CST-A', '20.000000', null);

        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        self::assertTrue($metric->isAvailable());
        self::assertSame('29.000', $metric->money()->toResponseString());
        self::assertSame(1, $metric->meta['products_without_currency']);
    }

    #[Test]
    public function stock_costed_only_by_currencyless_company_rows_withholds_the_figure(): void
    {
        // And when that is all there is, the figure is withheld with the reason that names it
        // rather than reported as a number in a currency nobody recorded.
        $this->companyCost('CST-A', '20.000000', null);
        $this->companyCost('CST-B', '7.250000', null);

        $metric = app(InventoryMetrics::class)->estimatedStockValue($this->context);

        self::assertFalse($metric->isAvailable());
        self::assertSame('no_cost_basis', $metric->reason);
        self::assertSame(2, $metric->meta['products_without_currency']);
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
        self::assertSame('مبالغ بلا رمز عملة: 1.', $sum->failureSummaryAr());
    }

    /**
     * The Arabic sentence used to end in the English one, on every screen that prints a figure it
     * could not add up. Each count stands after its noun, because the noun's form would follow it.
     */
    #[Test]
    public function a_missing_rate_is_named_in_the_readers_own_language(): void
    {
        $sum = new MoneySum('KWD', app(CurrencyConverter::class));
        $sum->add('10.000', 'XPF', CarbonImmutable::parse('2026-06-15'), $this->companyId);

        self::assertSame('Missing XPF exchange rate on 15 June 2026.', $sum->failureSummary());
        self::assertSame('أسعار الصرف الناقصة: XPF. في تاريخ 15 يونيو 2026.', $sum->failureSummaryAr());

        $sum->add('5.000', 'XOF', CarbonImmutable::parse('2026-06-16'), $this->companyId);
        $sum->add('5.000', 'XOF', CarbonImmutable::parse('2026-06-14'), $this->companyId);
        $sum->add('7.000', 'XOF', CarbonImmutable::parse('2026-06-14'), $this->companyId);

        // Four amounts were added and each may stand for many documents, so what is counted is the
        // dates a rate is wanted on.
        self::assertSame('Missing XOF, XPF exchange rates on 3 dates between 14 June 2026 and 16 June 2026.', $sum->failureSummary());
        self::assertSame('أسعار الصرف الناقصة: XOF، XPF. عدد التواريخ: 3، بين 14 يونيو 2026 و16 يونيو 2026.', $sum->failureSummaryAr());
    }

    #[Test]
    public function two_sums_put_together_know_what_each_of_them_knew(): void
    {
        $on = CarbonImmutable::parse('2026-06-15');
        $first = (new MoneySum('KWD', app(CurrencyConverter::class)))
            ->add('10.000', 'KWD', $on, $this->companyId)
            ->add('4.000', 'XPF', $on, $this->companyId);
        $second = (new MoneySum('KWD', app(CurrencyConverter::class)))
            ->add('2.500', 'KWD', $on, $this->companyId)
            ->add('1.000', '', $on, $this->companyId)
            ->add('0.000', '', $on, $this->companyId);

        $both = $first->addSum($second);

        self::assertSame('12.500', $both->total()->toResponseString());
        self::assertSame(2, $both->contributions());
        self::assertSame(1, $both->withoutCurrency());
        self::assertSame(1, $both->zeroesWithoutCurrency());
        self::assertFalse($both->isComplete());
        self::assertSame('Missing XPF exchange rate on 15 June 2026. 1 amount carries no currency code.', $both->failureSummary());
        self::assertNull($both->oldestRateAgeDays(), 'nothing was converted, so no rate has an age');
    }

    #[Test]
    public function a_sum_that_added_up_has_nothing_to_explain(): void
    {
        $sum = new MoneySum('KWD', app(CurrencyConverter::class));
        $sum->add('10.000', 'KWD', CarbonImmutable::parse('2026-06-15'), $this->companyId);

        self::assertNull($sum->failureSummary());
        self::assertNull($sum->failureSummaryAr());
    }

    /** The per-company cost of a product in this test's company, in the currency given. */
    private function companyCost(string $sku, string $price, ?string $currency): void
    {
        DB::table('product_company_costs')->insert([
            'odoo_connection_id' => $this->connectionId,
            'product_id' => Product::query()->withoutGlobalScopes()->where('default_code', $sku)->value('id'),
            'company_id' => $this->companyId,
            'standard_price' => $price,
            'currency_code' => $currency,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A rate into KWD on the day the valuation converts at, which is today. */
    private function rate(string $code, string $value): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $code,
            'company_id' => null,
            'base_currency_code' => 'KWD',
            'rate_date' => CarbonImmutable::now()->toDateString(),
            'rate' => $value,
            'inverse_rate' => bcdiv('1', $value, 12),
            'source' => 'test',
            'synced_at' => now(),
        ]);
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
