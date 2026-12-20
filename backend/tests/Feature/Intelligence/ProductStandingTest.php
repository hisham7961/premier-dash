<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One product's page, over HTTP, against figures that can be checked by hand.
 *
 * Two products so that a filter can be shown to filter. Everything is priced so the arithmetic
 * is readable:
 *
 *   June 2026 — the period the page asks about
 *     SO-1  Gulf Hospital   40 units @ 10.000, cost 6.000  → 400.000 revenue, 160.000 profit
 *     SO-2  City Clinic     10 units @ 10.000, cost 6.000  → 100.000 revenue,  40.000 profit
 *     SO-3  Gulf Hospital   20 units @ 10.000, NO cost     → 200.000 revenue, no profit line
 *     SO-9  (the other product, same month, same customers) — must not appear anywhere
 *
 *   May 2026 — the period it is compared against
 *     SO-4  Gulf Hospital   25 units @ 10.000, cost 6.000  → 250.000 revenue
 *
 * So the page should read: revenue 700.000, 50 units delivered, 3 orders, 2 customers, an
 * average selling price of 10.000, a gross profit of 200.000 over the two lines that carry a
 * cost with the third counted as not carrying one, and revenue up 450.000 on 250.000 = 180%.
 */
final class ProductStandingTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private Product $product;

    private Product $other;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $brand = ProductBrand::query()->create([
            'name' => 'Medora', 'name_ar' => 'ميدورا', 'slug' => 'medora',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $this->product = $this->product(801, 'Medora Saline 500ml', 'MED-500', $brand);
        $this->other = $this->product(802, 'Medora Gauze Pack', 'MED-GZE', $brand);

        // The period the page asks about.
        $this->sale(1, '2026-06-03', 9001, 'Gulf Hospital', $this->product, '40', '400.000', '6.000');
        $this->sale(2, '2026-06-11', 9002, 'City Clinic', $this->product, '10', '100.000', '6.000');
        $this->sale(3, '2026-06-20', 9001, 'Gulf Hospital', $this->product, '20', '200.000', null);

        // The period it is compared against.
        $this->sale(4, '2026-05-12', 9001, 'Gulf Hospital', $this->product, '25', '250.000', '6.000');

        // A different product, in the same month, for the same customers.
        $this->sale(9, '2026-06-05', 9001, 'Gulf Hospital', $this->other, '99', '990.000', '1.000');

        $this->user = $this->userWithEverything([$this->companyId]);
    }

    /** @return array<string, string> */
    private function june(): array
    {
        return ['range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'];
    }

    private function open(?Product $product = null): array
    {
        Sanctum::actingAs($this->user);

        $id = ($product ?? $this->product)->id;

        return $this->getJson('/api/v1/products/'.$id.'?'.http_build_query($this->june()))
            ->assertOk()
            ->json();
    }

    #[Test]
    public function the_page_reports_the_period_this_product_sold_in(): void
    {
        $period = $this->open()['data']['performance']['period'];

        self::assertSame('700.000', $period['revenue']['value']);
        self::assertSame('KWD', $period['revenue']['currency']);
        self::assertSame('70', $period['qty_delivered']['value']);
        self::assertSame(3, $period['order_count']['value']);
        self::assertSame(2, $period['customer_count']['value']);
        self::assertSame('10.000', $period['average_selling_price']['value']);
    }

    #[Test]
    public function profit_counts_only_the_lines_whose_cost_odoo_recorded_and_says_how_many_did_not(): void
    {
        $period = $this->open()['data']['performance']['period'];

        // 500.000 of revenue carried a cost of 300.000. The 200.000 line with no recorded cost
        // is left out of both sides rather than treated as pure profit.
        self::assertSame('200.000', $period['gross_profit']['value']);
        self::assertSame(2, $period['gross_profit']['meta']['lines_with_cost']);
        self::assertSame(1, $period['gross_profit']['meta']['lines_without_cost']);

        // 200.000 over the 500.000 it was earned on, not over the whole 700.000.
        self::assertSame('40.00', $period['margin_percent']['value']);
    }

    #[Test]
    public function the_period_is_set_beside_the_one_before_it(): void
    {
        $performance = $this->open()['data']['performance'];

        self::assertSame('previous_period', $performance['comparison']['mode']);
        self::assertSame('2026-05-02', $performance['comparison']['range']['start']);
        self::assertSame('2026-05-31', $performance['comparison']['range']['end']);
        self::assertTrue($performance['comparison']['comparable_length']);

        self::assertSame('250.000', $performance['previous']['revenue']['value']);
        self::assertSame('450.000', $performance['change']['revenue']['absolute']['value']);
        self::assertSame('180.00', $performance['change']['revenue']['percent']['value']);
        self::assertSame('up', $performance['change']['revenue']['direction']);
    }

    #[Test]
    public function the_trend_runs_oldest_first_so_a_line_reads_left_to_right(): void
    {
        $trend = $this->open()['data']['performance']['trend'];

        self::assertNotEmpty($trend['points']);
        $buckets = array_column($trend['points'], 'bucket');
        $sorted = $buckets;
        sort($sorted);

        self::assertSame($sorted, $buckets, 'The trend came back newest first.');

        // The buckets are the period, cut up: they must add back to it exactly, in decimal.
        $summed = BigDecimal::zero();

        foreach ($trend['points'] as $point) {
            $summed = $summed->plus(BigDecimal::of((string) $point['revenue']['value']));
        }

        self::assertSame('700.000', (string) $summed->toScale(3, RoundingMode::HalfUp));
    }

    #[Test]
    public function a_whole_month_leaves_no_bucket_half_drawn(): void
    {
        // June 1st to June 30th, aggregated by day: every bucket is a whole day.
        self::assertSame([], $this->open()['data']['performance']['trend']['partial_buckets']);
    }

    #[Test]
    public function a_period_that_starts_and_ends_mid_month_says_which_buckets_it_cuts(): void
    {
        Sanctum::actingAs($this->user);

        // A year and a bit, so the engine aggregates by month, beginning on the 15th and
        // ending on the 10th: the first bucket holds half a May, the last a third of a June.
        $trend = $this->getJson('/api/v1/products/'.$this->product->id.'?'.http_build_query([
            'range' => 'custom',
            'start' => '2025-05-15',
            'end' => '2026-06-10',
        ]))->assertOk()->json('data.performance.trend');

        self::assertSame('month', $trend['grain']);
        self::assertSame(
            [0, count($trend['points']) - 1],
            $trend['partial_buckets'],
            'A half month drawn beside twelve whole ones reads as a slump that never happened.',
        );
    }

    #[Test]
    public function the_customers_who_bought_it_are_ranked_and_counted(): void
    {
        $customers = $this->open()['data']['performance']['customers'];

        self::assertTrue($customers['available']);
        self::assertSame(2, $customers['total']);
        self::assertCount(2, $customers['rows']);

        // Biggest first: the hospital took 600.000 of the 700.000.
        self::assertSame('Gulf Hospital', $customers['rows'][0]['labels']['customer']);
        self::assertSame('600.000', $customers['rows'][0]['metrics']['revenue']['value']);
        self::assertSame('City Clinic', $customers['rows'][1]['labels']['customer']);
        self::assertSame('100.000', $customers['rows'][1]['metrics']['revenue']['value']);
    }

    #[Test]
    public function the_filter_is_a_filter_and_the_other_product_is_nowhere_on_the_page(): void
    {
        $performance = $this->open()['data']['performance'];

        self::assertSame('700.000', $performance['period']['revenue']['value']);

        $other = $this->open($this->other)['data']['performance'];
        self::assertSame('990.000', $other['period']['revenue']['value']);
        self::assertSame(1, $other['period']['order_count']['value']);
        self::assertSame(1, $other['customers']['total']);
    }

    #[Test]
    public function stock_is_reported_as_a_reading_taken_now_rather_than_a_total_of_the_period(): void
    {
        $warehouses = $this->open()['data']['performance']['warehouses'];

        self::assertTrue($warehouses['available']);
        self::assertStringContainsString('not a total', $warehouses['note']);
        self::assertNotSame('', $warehouses['note_ar']);
    }

    #[Test]
    public function every_figure_on_the_page_arrives_with_its_own_label_and_type(): void
    {
        $performance = $this->open()['data']['performance'];

        $declared = array_column($performance['definitions'], 'id');
        self::assertSame($performance['metrics'], $declared);

        foreach ($performance['definitions'] as $definition) {
            self::assertNotSame('', $definition['label']);
            self::assertNotSame('', $definition['label_ar']);
            self::assertContains($definition['value_type'], ['money', 'quantity', 'count', 'percent', 'ratio', 'text']);
        }
    }

    #[Test]
    public function a_reader_without_cost_sees_the_page_without_the_profit_on_it(): void
    {
        $user = $this->userWith([
            'dashboard.view', 'sales.view', 'sales.view_customers', 'products.view', 'inventory.view',
        ], [$this->companyId]);

        Sanctum::actingAs($user);

        $performance = $this->getJson('/api/v1/products/'.$this->product->id.'?'.http_build_query($this->june()))
            ->assertOk()
            ->json('data.performance');

        self::assertSame('ok', $performance['state']);
        self::assertContains('revenue', $performance['metrics']);
        self::assertNotContains('gross_profit', $performance['metrics']);
        self::assertNotContains('margin_percent', $performance['metrics']);
        self::assertArrayNotHasKey('gross_profit', (array) $performance['period']);
    }

    #[Test]
    public function a_reader_who_may_not_see_sales_gets_the_catalogue_entry_and_no_figures(): void
    {
        $user = $this->userWith(['dashboard.view', 'products.view'], [$this->companyId]);

        Sanctum::actingAs($user);

        $data = $this->getJson('/api/v1/products/'.$this->product->id.'?'.http_build_query($this->june()))
            ->assertOk()
            ->json('data');

        self::assertSame('Medora Saline 500ml', $data['name']);
        self::assertSame('unavailable', $data['performance']['state']);
        self::assertSame('not_permitted', $data['performance']['reason']);
        self::assertArrayNotHasKey('period', $data['performance']);
    }

    private function product(int $odooId, string $name, string $sku, int $brand): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => $sku, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'product_brand_id' => $brand,
            'list_price' => '10.000', 'standard_price' => '6.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function sale(
        int $n,
        string $date,
        int $partner,
        string $partnerName,
        Product $product,
        string $qty,
        string $amount,
        ?string $cost,
    ): void {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8000 + $n, 'company_id' => $this->companyId,
            'name' => 'SO/'.$n, 'partner_odoo_id' => $partner, 'commercial_partner_odoo_id' => $partner,
            'partner_name' => $partnerName, 'date_order' => CarbonImmutable::parse($date.' 10:00:00'),
            'state' => 'sale', 'invoice_status' => 'to invoice', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount, 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => (8000 + $n) * 10,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $this->companyId,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id, 'name' => $product->name,
            'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
            'price_unit' => '10.000', 'discount' => '0', 'price_subtotal' => $amount,
            'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => $cost,
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
        ]);
    }
}
