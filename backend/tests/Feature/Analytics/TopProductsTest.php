<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\ProductMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The products of the sales page: added up by the database, at the rate of the business day, the unknown last. */
final class TopProductsTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $account;

    private Company $company;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [$this->account, $this->company] = $this->seedCompanies();
        $this->reader = $this->userWithEverything([$this->company->id]);
        $this->actingAs($this->reader);
    }

    /** A year is a row for each product, day and currency: only what is shown comes out of the database. */
    #[Test]
    public function the_products_of_the_sales_page_are_added_up_in_the_database(): void
    {
        $product = $this->product('Synthetic goods');

        foreach (range(1, 28) as $day) {
            $this->sold($product, sprintf('2026-06-%02d 09:00:00', $day), '5', 'KWD');
        }

        $read = 0;
        SalesOrderItem::retrieved(static function () use (&$read): void {
            $read++;
        });
        $top = app(ProductMetrics::class)->topProducts($this->context());

        self::assertSame('140.000', $top[0]['value']);
        self::assertLessThan(5, $read, "{$read} rows were read to show one product.");
    }

    /** 22:30 UTC is half past one the next morning for the business, and the rate changed that morning. */
    #[Test]
    public function a_product_of_the_sales_page_is_worth_what_the_statistics_say(): void
    {
        $this->rates(['2026-06-01' => '10', '2026-06-11' => '20']);
        $this->sold($this->product('Synthetic goods'), '2026-06-10 22:30:00', '100', 'AED');

        $context = $this->context();
        $said = app(QueryEngine::class)->run(
            AnalyticsQuery::fromArray(['metrics' => ['revenue'], 'dimensions' => ['product'], 'limit' => 20, 'tax' => TaxPresentation::EXCLUDING], $this->reader, $context->range), $context,
        )->rows[0]->metrics['revenue']->decimal();

        self::assertSame('5.000', $said, 'the statistics take the rate of the business day');
        self::assertSame($said, app(ProductMetrics::class)->topProducts($context)[0]['value']);
    }

    /** The rate of the order's own day is asked for brands as it is for products. */
    #[Test]
    public function a_brand_of_the_sales_page_takes_the_rate_of_the_business_day_too(): void
    {
        $this->rates(['2026-06-01' => '10', '2026-06-11' => '20']);
        $this->sold($this->product('Synthetic goods'), '2026-06-10 22:30:00', '100', 'AED');

        self::assertSame('5.000', app(ProductMetrics::class)->topBrands($this->context())[0]['value']);
    }

    /** No rate for a currency: its worth is unknown and stands after what is known, even after what brought nothing. */
    #[Test]
    public function a_product_whose_worth_nobody_can_tell_stands_after_every_one_that_is_known(): void
    {
        $this->sold($this->product('No rate for it'), '2026-06-10 09:00:00', '900', 'XAF');
        $this->sold($this->product('Given away'), '2026-06-10 09:00:00', '0', 'KWD');
        $this->sold($this->product('Taken back'), '2026-06-10 09:00:00', '-4', 'KWD');

        $top = app(ProductMetrics::class)->topProducts($this->context());

        self::assertSame(['Given away', 'Taken back', 'No rate for it'], array_column($top, 'name'));
        self::assertSame([null, 'unavailable'], [$top[2]['value'], $top[2]['state']]);
    }

    /** @param  array<string, string>  $rates */
    private function rates(array $rates): void
    {
        foreach ($rates as $day => $rate) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->account->id, 'company_id' => $this->company->id, 'currency_code' => 'AED', 'base_currency_code' => 'KWD',
                'rate_date' => $day, 'rate' => $rate, 'inverse_rate' => (string) (1 / (int) $rate), 'synced_at' => now(),
            ]);
        }
    }

    private function context(): MetricContext
    {
        return MetricContext::from(app(CompanyContext::class)->resolve($this->reader, [$this->company->id]), DateRange::of('2026-06-01', '2026-06-30'), 'KWD');
    }

    private function product(string $name): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 6_000 + Product::query()->withoutGlobalScopes()->count(), 'name' => $name,
            'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);
    }

    private function sold(Product $product, string $at, string $amount, string $currency): void
    {
        $number = DB::table('sales_order_items')->count() + 1;
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 5_000 + $number, 'company_id' => $this->company->id, 'name' => 'SO/SYN/'.$number,
            'partner_odoo_id' => 5_001, 'partner_name' => 'Synthetic customer', 'commercial_partner_odoo_id' => 5_001, 'date_order' => $at, 'state' => 'sale',
            'currency_code' => $currency, 'company_currency_code' => 'KWD', 'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount, 'synced_at' => now(),
        ]);
        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->account->id, 'odoo_id' => 7_000 + $number, 'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->company->id, 'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => '1', 'price_unit' => $amount, 'discount' => '0', 'price_subtotal' => $amount, 'price_total' => $amount, 'price_tax' => '0',
            'currency_code' => $currency, 'sequence' => 1, 'is_downpayment' => false, 'order_date' => CarbonImmutable::parse($at)->toDateTimeString(),
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
