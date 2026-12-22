<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\ScopeSelection;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\InventoryBalance;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Models\Warehouse;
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

        /*
         * One posted invoice, so the finance reports have source data.
         *
         * Without it `ReportAvailability` calls every invoice report unanswerable and
         * `every_declared_report_can_be_run_without_error` never gets past the availability
         * branch into the engine — which is how a finance report that refuses the owner's own
         * question reached a release under a green suite. 400.000 invoiced with 150.000 still
         * outstanding, inside the window these tests ask for.
         */
        Invoice::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 8101, 'company_id' => $this->companyId,
            'name' => 'INV/2026/0001', 'move_type' => 'out_invoice', 'state' => 'posted',
            'partner_odoo_id' => 900 + $this->companyId,
            'commercial_partner_odoo_id' => 900 + $this->companyId,
            'partner_name' => 'Customer '.$this->companyId,
            'date' => '2026-06-07', 'invoice_date' => '2026-06-07', 'invoice_date_due' => '2026-07-07',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '400.000000', 'amount_tax' => '0', 'amount_total' => '400.000000',
            'amount_residual' => '150.000000', 'amount_total_signed' => '400.000000',
            'amount_untaxed_signed' => '400.000000', 'amount_residual_signed' => '150.000000',
            'payment_state' => 'partial', 'synced_at' => now(),
        ]);

        /*
         * One stock balance, for the same reason.
         *
         * `stock_by_warehouse` is the report that declares semi-additive figures, so it is the
         * one a time grain must be refused for — and with no balance seeded, every assertion
         * about it stopped at `ReportAvailability` and never reached the engine that does the
         * refusing. 12 units in one warehouse, which has no period and is not filtered by one.
         */
        $warehouse = Warehouse::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 8201,
            'company_id' => $this->companyId, 'name' => 'Shuwaikh', 'code' => 'SHW', 'active' => true,
        ]);

        InventoryBalance::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 8202,
            'company_id' => $this->companyId, 'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id, 'location_odoo_id' => 7,
            'location_usage' => 'internal', 'warehouse_id' => $warehouse->id,
            'quantity' => '12', 'reserved_quantity' => '2', 'available_quantity' => '10',
            'value' => '36.000000', 'currency_code' => 'KWD', 'synced_at' => now(),
        ]);

        $this->owner = $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    /** @return array<string, mixed> */
    private function window(): array
    {
        return ['start' => '2026-06-01', 'end' => '2026-06-30', 'range' => 'custom'];
    }

    /**
     * The same window, across every company the reader may see.
     *
     * Since V3 §7 a request that names no company is answered for ONE. Reports whose expected
     * figures were derived from both companies' trade have to say which companies they cover,
     * and `all` resolves per reader rather than widening anyone's access.
     */
    private function windowAcrossCompanies(): array
    {
        return [...$this->window(), 'companies' => ScopeSelection::ALL];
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

        $response = $this->getJson('/api/v1/reports/sales_by_product?'.http_build_query($this->windowAcrossCompanies()))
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

        // Where there is room for one value, an entry is called by what it was for.
        $ledger = collect($this->getJson('/api/v1/reports/general_ledger?'.http_build_query($this->window()))->assertOk()->json('data.columns'));
        $this->assertSame(['description'], $ledger->where('leads', true)->pluck('id')->all());
    }

    #[Test]
    public function a_record_report_is_sorted_across_the_whole_set_and_not_the_page(): void
    {
        Sanctum::actingAs($this->owner);

        $query = http_build_query([...$this->windowAcrossCompanies(), 'per_page' => 1, 'sort' => 'total', 'direction' => 'desc']);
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

    /**
     * A time series cannot carry a balance, and the reader who may see balances is the owner.
     *
     * "Invoicing over time" declared a semi-additive balance among its figures and bucketed
     * its rows by a time grain it chooses itself. The engine refuses that combination — and
     * it is right to: the same unpaid 150.000 would be counted again in every bucket it
     * survived into. But the refusal was a 422 for the whole report, and only for a reader
     * who may see receivables. A reader without that permission lost the figure from the
     * catalogue before the question was built and got their report. So the report answered
     * everybody except the one person it was written for.
     */
    #[Test]
    public function the_invoicing_time_series_answers_the_reader_who_may_see_balances(): void
    {
        $withBalances = $this->owner;
        $withoutBalances = $this->userWith(
            ['reports.view', 'dashboard.view', 'finance.view'],
            [$this->companyId],
        );

        $answers = [];

        foreach (['owner' => $withBalances, 'finance only' => $withoutBalances] as $who => $reader) {
            Sanctum::actingAs($reader);

            $answers[$who] = $this->getJson(
                '/api/v1/reports/invoiced_over_time?'.http_build_query($this->window())
            )->assertOk()->json('data.metrics');
        }

        // A balance is not plottable over time for anybody, so the report no longer promises
        // one to either reader — rather than promising it and then refusing the owner.
        self::assertNotContains('outstanding_balance', $answers['owner']);
        self::assertNotContains('outstanding_balance', $answers['finance only']);

        // What the report is actually for is still there for both.
        foreach ($answers as $who => $metrics) {
            self::assertContains('invoiced_total', $metrics, $who);
            self::assertContains('invoice_count', $metrics, $who);
        }

        // The one difference between them is the permission difference it should be: the
        // collected share is computed from receivables figures, so it opens with them.
        self::assertContains('collection_rate', $answers['owner']);
        self::assertNotContains('collection_rate', $answers['finance only']);
    }

    /**
     * The collected share is a recovery rate read as at today, and the report says so.
     *
     * Dropping `outstanding_balance` from this report left `collection_rate` behind, and
     * `collection_rate` is the same as-at-now residual column in another shape: its numerator
     * `settled_amount` is `SUM(amount_total_signed - amount_residual_signed)`. It passes the
     * engine because the ratio is declared a RATIO and only its components know what they are
     * read from — so for a while the methodology told the reader that the as-at-now figure was
     * read elsewhere "rather than plotted here" while this figure plotted it.
     *
     * The figure is worth having: how much of a period's invoicing has come back is a real
     * question. What it is not is that period's collection performance, because it moves when
     * a payment lands years later. This test pins both halves — that a past period's published
     * percentage does move, and that the methodology discloses it in both languages — so the
     * description and the code cannot drift apart again without a red test.
     */
    #[Test]
    public function the_collected_share_is_a_recovery_rate_as_at_today_and_the_report_says_so(): void
    {
        Sanctum::actingAs($this->owner);

        $url = '/api/v1/reports/invoiced_over_time?'.http_build_query([
            ...$this->window(),
            'grain' => 'month',
        ]);

        // 400.000 invoiced in June with 150.000 of it still unpaid: 250.000 settled, 62.50%.
        $before = $this->getJson($url)->assertOk();
        self::assertSame('400.000', $before->json('data.rows.0.metrics.invoiced_total.value'));
        self::assertSame('62.50', $before->json('data.rows.0.metrics.collection_rate.value'));

        // The payment lands. Not one date on the document changes.
        Invoice::query()->where('odoo_id', 8101)->update([
            'amount_residual' => '0.000000',
            'amount_residual_signed' => '0.000000',
            'payment_state' => 'paid',
        ]);

        $after = $this->getJson($url)->assertOk();
        self::assertSame(
            '400.000',
            $after->json('data.rows.0.metrics.invoiced_total.value'),
            'June invoiced nothing further; only the payment moved.'
        );
        self::assertSame(
            '100.00',
            $after->json('data.rows.0.metrics.collection_rate.value'),
            "A past period's published percentage moves, which is why it must be named for what it is."
        );

        $methodology = (string) $after->json('meta.methodology');
        self::assertStringContainsString('still unpaid on them today', $methodology);
        self::assertStringContainsString("not that period's own collection performance", $methodology);
        self::assertStringNotContainsString(
            'rather than plotted here',
            $methodology,
            'The sentence this report used to carry is the one the collected share contradicts.'
        );

        // Arabic is the owner's own language, so the disclosure is not an English footnote.
        self::assertStringContainsString(
            'لا يزال غير مسدَّد عليها اليوم',
            (string) $after->json('meta.methodology_ar')
        );
    }

    /**
     * The declaration itself, so the next report to combine the two is caught at the source.
     *
     * A report that asks the engine to bucket a balance over time gets a refusal, and the
     * refusal arrives as a 422 at the reader rather than as a failure here.
     *
     * Two things this test used to miss, both found by an audit after it was written.
     *
     * It skipped every report whose *declared* grain is null — but a grain is a parameter the
     * reader supplies. `ReportRunRequest` validates `grain` as one of `Grain::all()` for every
     * report alike, so "declares no grain" is not the same as "cannot be asked for one", and
     * `stock_by_warehouse` declares four semi-additive figures. What makes a report safe is
     * that it neither fixes a grain of its own nor offers `grain` among its filters — the
     * executor drops a grain a report does not offer, which is what makes the second half of
     * this assertion true rather than merely hopeful.
     *
     * And it read each declared metric's own aggregation without ever walking a ratio's
     * components. A ratio is recomputed from a numerator and a denominator, so a ratio over a
     * balance is a balance plotted over time wearing a percentage sign — which is exactly what
     * `collection_rate` is, and the engine accepted it because the ratio itself is a RATIO and
     * only the components know they are read as at today.
     */
    #[Test]
    public function no_report_can_be_asked_to_bucket_a_balance_over_time(): void
    {
        Sanctum::actingAs($this->owner);
        $checked = [];

        foreach (ReportCatalogue::all() as $report) {
            if (! $report->isAnalysis()) {
                continue;
            }

            foreach ($report->metrics as $metric) {
                foreach (self::aggregationsBehind($metric) as $id => $aggregation) {
                    if (Aggregation::allowsTimeGrain($aggregation)) {
                        continue;
                    }

                    $because = $id === $metric
                        ? "'{$report->id}' declares '{$metric}', which is a balance"
                        : "'{$report->id}' declares '{$metric}', a ratio over '{$id}', which is a balance";

                    // The declaration: it neither fixes a grain of its own nor offers one.
                    self::assertNull($report->grain, "{$because}, and fixes a time grain of its own.");
                    self::assertNotContains('grain', $report->filters, "{$because}, and offers the reader a time grain.");

                    // And what the reader can actually reach, which is the half that was
                    // missing: `grain` is validated for every report alike, so a declaration
                    // that offers no grain is not the same as a report that cannot be sent
                    // one. Asked for one anyway, the report answers rather than refuses.
                    $this->getJson('/api/v1/reports/'.$report->id.'?'.http_build_query([
                        ...$this->window(),
                        'grain' => 'month',
                    ]))->assertOk();

                    $checked[] = $report->id;
                }
            }
        }

        // A guard that silently covers nothing is the failure this test was written after.
        self::assertContains(
            'stock_by_warehouse',
            $checked,
            'stock_by_warehouse declares four semi-additive figures and must be among the reports this test reaches.'
        );
    }

    /**
     * Every aggregation a metric is answered through: its own, and a ratio's components too.
     *
     * @return array<string, string> Metric id to aggregation.
     */
    private static function aggregationsBehind(string $metric): array
    {
        $definition = MetricRegistry::get($metric);
        $behind = [$metric => $definition->aggregation];

        foreach ($definition->ratio ?? [] as $key => $component) {
            if ($key !== 'numerator' && $key !== 'denominator') {
                continue;
            }

            $behind[(string) $component] = MetricRegistry::get((string) $component)->aggregation;
        }

        return $behind;
    }

    /**
     * A grain a report does not offer is dropped, the way an undeclared dimension is.
     *
     * `grain` is validated for every report alike and passed straight into the definition, so
     * before this was fixed one query string turned a report into a 422: `stock_by_warehouse`
     * answered 200, and the same request with `grain=month` answered 422 — the engine refusing
     * four semi-additive figures it was right to refuse.
     *
     * The ad-hoc run was the only way in. A saved setup and a schedule carry a `grain` too,
     * and it was first reported that they could store one and replay the refusal — they
     * cannot: `SavedReport::fromInput()` refuses a grain the report does not offer at the
     * moment the setup is stored, which is the right answer for a deliberate act of
     * configuration, and the assertions below hold that difference in place.
     */
    #[Test]
    public function a_grain_a_report_does_not_offer_is_dropped_rather_than_refused(): void
    {
        Sanctum::actingAs($this->owner);

        $report = ReportCatalogue::get('stock_by_warehouse');
        self::assertNotContains('grain', $report->filters, 'a balance offers no time grain');

        $plain = $this->getJson('/api/v1/reports/stock_by_warehouse?'.http_build_query($this->window()))
            ->assertOk();
        self::assertNull($plain->json('meta.grain'));

        $withGrain = $this->getJson('/api/v1/reports/stock_by_warehouse?'.http_build_query([
            ...$this->window(),
            'grain' => 'month',
        ]))->assertOk();

        // Dropped, not honoured: the answer is the report the reader asked for, and its meta
        // says plainly that nothing was bucketed.
        self::assertNull($withGrain->json('meta.grain'));
        self::assertSame($plain->json('data.columns'), $withGrain->json('data.columns'));

        // And a report that does offer one still gets the reader's choice.
        $monthly = $this->getJson('/api/v1/reports/invoiced_over_time?'.http_build_query([
            ...$this->window(),
            'grain' => 'month',
        ]))->assertOk();

        self::assertContains('grain', ReportCatalogue::get('invoiced_over_time')->filters);
        self::assertSame('month', $monthly->json('meta.grain'));
        self::assertSame('bucket', $monthly->json('data.columns.0.id'));

        // Storing a setup is a deliberate act of configuration, so there the same grain is
        // refused rather than dropped — a saved report that quietly held something other than
        // what was asked for would be worse than a 422. This is the difference, in one place.
        foreach ([
            '/api/v1/reports/saved' => [
                'name' => 'Stock, bucketed', 'report' => 'stock_by_warehouse',
                'grain' => 'month', 'range' => 'last_month',
            ],
            '/api/v1/reports/schedules' => [
                'name' => 'Stock, bucketed', 'report' => 'stock_by_warehouse', 'grain' => 'month',
                'format' => 'csv', 'cadence' => 'daily', 'hour' => 7,
            ],
        ] as $endpoint => $payload) {
            $this->postJson($endpoint, $payload)
                ->assertStatus(422)
                ->assertJsonPath('error', 'invalid_query')
                ->assertJsonPath('errors.grain.0', 'This report does not offer a bucket size.');
        }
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
