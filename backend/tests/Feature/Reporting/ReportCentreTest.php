<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The Reports Centre: what is offered, what is refused, and whether the answer is the
 * engine's answer.
 *
 * Two orders, one product, one brand, two companies. 20 units at 5.000 KWD on one company
 * and 8 units at 5.000 on the other: 100.000 and 40.000, 140.000 together. Every figure
 * asserted below is that arithmetic, written out, so a wrong total is a failed test rather
 * than a plausible-looking number.
 */
final class ReportCentreTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $brand = ProductBrand::query()->create([
            'name' => 'Olive House', 'name_ar' => 'بيت الزيتون', 'slug' => 'olive-house',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 801, 'company_id' => null,
            'name' => 'Olive Oil 1L', 'default_code' => 'OIL-1L', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'product_brand_id' => $brand,
            'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        foreach ([[$this->companyId, 8001, '100.000', '20'], [$this->otherCompanyId, 8002, '40.000', '8']] as [$companyId, $odooId, $amount, $qty]) {
            $order = SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId, 'company_id' => $companyId,
                'name' => 'SO/'.$odooId, 'partner_odoo_id' => 900 + $companyId,
                'commercial_partner_odoo_id' => 900 + $companyId, 'partner_name' => 'Customer '.$companyId,
                'date_order' => '2026-06-05 10:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice',
                'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
                'amount_untaxed' => $amount, 'amount_tax' => '0', 'amount_total' => $amount,
                'salesperson_name' => 'Dana', 'synced_at' => now(),
            ]);

            SalesOrderItem::query()->create([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $odooId * 10,
                'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $companyId,
                'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
                'product_brand_id' => $brand, 'name' => $product->name,
                'product_uom_qty' => $qty, 'qty_delivered' => $qty, 'qty_invoiced' => '0',
                'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => $amount,
                'price_total' => $amount, 'price_tax' => '0', 'purchase_price' => '3.000',
                'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
            ]);
        }

        $this->owner = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    /** @return array<string, mixed> */
    private function window(): array
    {
        return ['start' => '2026-06-01', 'end' => '2026-06-30', 'range' => 'custom'];
    }

    #[Test]
    public function a_report_leaves_out_the_figures_a_reader_may_not_see(): void
    {
        // Sales without the profit permission. The product report declares gross profit and
        // margin among its figures; the reader did not choose them, the catalogue did, so
        // the honest answer is the report without them rather than a refusal.
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        $response = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query($this->window()))
            ->assertOk();

        $metrics = $response->json('data.metrics');
        $this->assertContains('revenue', $metrics);
        $this->assertNotContains('gross_profit', $metrics);
        // Margin is gross profit over revenue: showing the ratio would hand over the profit
        // in another shape.
        $this->assertNotContains('margin_percent', $metrics);
        $this->assertSame('100.000', $response->json('data.rows.0.metrics.revenue.value'));

        // And the column is gone from the description too, not merely from the figures: a
        // header for a column with no data still discloses that the figure exists.
        $this->assertNotContains(
            'gross_profit',
            array_column((array) $response->json('data.columns'), 'id'),
        );
    }

    #[Test]
    public function the_catalogue_offers_only_reports_this_reader_may_run(): void
    {
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        $response = $this->getJson('/api/v1/reports')->assertOk();
        $ids = collect($response->json('data'))
            ->flatMap(static fn (array $category): array => array_column($category['reports'], 'id'))
            ->all();

        $this->assertContains('sales_by_product', $ids);
        // Finance, inventory and purchasing reports are not merely hidden from the screen:
        // they are absent from the answer, so the shape of a report this reader may not run
        // is not disclosed either.
        $this->assertNotContains('receivables_ageing', $ids);
        $this->assertNotContains('inventory_balances', $ids);
        $this->assertNotContains('purchase_orders', $ids);
    }

    #[Test]
    public function a_report_with_no_source_data_is_listed_as_unavailable_with_a_reason(): void
    {
        Sanctum::actingAs($this->owner);

        $reports = collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))
            ->flatMap(static fn (array $category): array => $category['reports'])
            ->keyBy('id');

        // Orders exist in this fixture; deliveries and batches do not.
        $this->assertTrue($reports['sales_by_product']['available']);

        $deliveries = $reports['deliveries'];
        $this->assertFalse($deliveries['available'], 'no shipment was seeded, so this cannot be run');
        $this->assertSame(['shipments'], $deliveries['missing']);
        $this->assertStringContainsString('deliveries or receipts', (string) $deliveries['reason']);
        $this->assertNotSame('', (string) $deliveries['reason_ar']);
    }

    #[Test]
    public function an_unavailable_report_returns_its_columns_and_no_rows_rather_than_an_error(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/reports/deliveries?'.http_build_query($this->window()))
            ->assertOk();

        $this->assertSame([], $response->json('data.rows'));
        $this->assertSame(0, $response->json('meta.total'));
        $this->assertFalse($response->json('meta.available'));
        $this->assertStringContainsString('deliveries or receipts', (string) $response->json('meta.unavailable_reason'));

        // The columns are still there: the reader asked a legitimate question and is being
        // shown what the answer would look like, not an empty page.
        $this->assertNotEmpty($response->json('data.columns'));
    }

    #[Test]
    public function an_analysis_report_returns_the_engines_own_figures(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query($this->window()))
            ->assertOk();

        $rows = $response->json('data.rows');
        $this->assertCount(1, $rows, 'one product was sold');

        // The engine's own envelope, passed through: the Statistics Centre and the Data
        // Explorer render this exact shape, so one renderer serves all three.
        $this->assertSame('Olive Oil 1L', $rows[0]['labels']['product']);

        // 20 x 5.000 + 8 x 5.000 = 140.000, across the two companies this reader can see.
        $this->assertSame('140.000', $rows[0]['metrics']['revenue']['value']);
        $this->assertSame('ok', $rows[0]['metrics']['revenue']['state']);
        $this->assertSame('28', $rows[0]['metrics']['qty_ordered']['value']);

        // Cost is 3.000 a unit, so profit is 28 x 2.000 = 56.000 and the margin is 40%.
        $this->assertSame('56.000', $rows[0]['metrics']['gross_profit']['value']);
        $this->assertSame('40.00', $rows[0]['metrics']['margin_percent']['value']);

        $this->assertSame('140.000', $response->json('data.totals.revenue.value'));
    }

    #[Test]
    public function a_column_carries_its_own_label_in_both_languages_and_its_kind(): void
    {
        Sanctum::actingAs($this->owner);

        $columns = collect(
            $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query($this->window()))
                ->assertOk()->json('data.columns')
        )->keyBy('id');

        $this->assertSame('Product', $columns['product']['label']);
        $this->assertSame('dimension', $columns['product']['type']);

        $this->assertSame('money', $columns['revenue']['type']);
        $this->assertSame('additive', $columns['revenue']['aggregation']);
        $this->assertNotSame('', $columns['revenue']['label_ar']);

        // A percentage is declared a ratio, which is what stops a total row adding them up.
        $this->assertSame('ratio', $columns['margin_percent']['aggregation']);
    }

    #[Test]
    public function a_record_report_is_sorted_across_the_whole_set_and_not_the_page(): void
    {
        Sanctum::actingAs($this->owner);

        $query = http_build_query([...$this->window(), 'per_page' => 1, 'sort' => 'total', 'direction' => 'desc']);
        $first = $this->getJson('/api/v1/reports/sales_orders?'.$query)->assertOk();

        $this->assertSame(2, $first->json('meta.total'));
        $this->assertSame(2, $first->json('meta.last_page'));
        // The larger of the two orders, even though only one row was fetched: the ordering
        // happened in the database over both, not over the single row on this page.
        $this->assertSame('100.000', $first->json('data.rows.0.total'));

        $second = $this->getJson('/api/v1/reports/sales_orders?'.$query.'&page=2')->assertOk();
        $this->assertSame('40.000', $second->json('data.rows.0.total'));
    }

    #[Test]
    public function a_column_the_reader_may_not_see_is_absent_from_the_header_as_well_as_the_rows(): void
    {
        $withoutCost = $this->userWith(
            ['reports.view', 'dashboard.view', 'products.view'],
            [$this->companyId],
        );

        Sanctum::actingAs($withoutCost);
        $response = $this->getJson('/api/v1/reports/products?'.http_build_query($this->window()))->assertOk();

        $this->assertNotContains('cost', array_column($response->json('data.columns'), 'id'));
        $this->assertArrayNotHasKey('cost', $response->json('data.rows.0'));

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->owner);
        $withCost = $this->getJson('/api/v1/reports/products?'.http_build_query($this->window()))->assertOk();

        $this->assertContains('cost', array_column($withCost->json('data.columns'), 'id'));
        $this->assertSame('3.000', $withCost->json('data.rows.0.cost'));
    }

    #[Test]
    public function a_report_this_reader_may_not_run_is_not_found_rather_than_forbidden(): void
    {
        Sanctum::actingAs($this->userWith(
            ['reports.view', 'dashboard.view', 'sales.view'],
            [$this->companyId],
        ));

        // 403 would confirm that a receivables report exists. 404 says only that this
        // reader has no such report.
        $this->getJson('/api/v1/reports/receivables_ageing?'.http_build_query($this->window()))
            ->assertNotFound();
        $this->getJson('/api/v1/reports/no_such_report?'.http_build_query($this->window()))
            ->assertNotFound();
    }

    #[Test]
    public function only_a_dimension_the_report_declares_can_be_swapped_in(): void
    {
        Sanctum::actingAs($this->owner);

        $byBrand = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query([
            ...$this->window(),
            'dimensions' => ['brand'],
        ]))->assertOk();

        $this->assertSame(['brand'], $byBrand->json('meta.dimensions'));
        $this->assertSame('Olive House', $byBrand->json('data.rows.0.labels.brand'));

        // `warehouse` is a real dimension of another fact source and is not on this report's
        // optional list. It is dropped, and the report falls back to its declared grouping,
        // rather than answering a question nobody declared.
        $byWarehouse = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query([
            ...$this->window(),
            'dimensions' => ['warehouse'],
        ]))->assertOk();

        $this->assertSame(['product'], $byWarehouse->json('meta.dimensions'));
    }

    #[Test]
    public function the_answer_carries_the_conditions_it_was_produced_under(): void
    {
        Sanctum::actingAs($this->owner);

        $meta = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query($this->window()))
            ->assertOk()->json('meta');

        $this->assertSame('2026-06-01', $meta['range']['start']);
        $this->assertSame('2026-06-30', $meta['range']['end']);
        $this->assertSame('KWD', $meta['currency']);
        $this->assertSame('order_date', $meta['date_basis']);
        $this->assertStringContainsString('unit of measure', $meta['methodology']);
        $this->assertNotSame('', $meta['methodology_ar']);
        $this->assertNotEmpty($meta['generated_at']);
    }

    #[Test]
    public function every_declared_report_can_be_run_without_error(): void
    {
        Sanctum::actingAs($this->owner);

        foreach (ReportCatalogue::ids() as $id) {
            $this->getJson('/api/v1/reports/'.$id.'?'.http_build_query($this->window()))
                ->assertOk();
        }
    }
}
