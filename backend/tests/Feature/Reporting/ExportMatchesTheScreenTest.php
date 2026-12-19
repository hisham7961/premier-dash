<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Domain\Reporting\SavedReport;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The file answers the question the screen answered.
 *
 * An export endpoint validated five keys — the report, the format, the range, the currency and
 * the build mode — and silently dropped everything else the client sent. The dashboard sends
 * all of it: the tax basis, the grouping, the bucket size, the sort and its direction, and on a
 * records report the warehouse and the movement kind. So a reader looking at sales by
 * salesperson including tax, sorted by order count, exported it and got sales by customer
 * excluding tax in the report's own default order — with nothing in the file saying the
 * question had changed. A schedule had the same shape one level further out: `SavedReport`
 * validates and stores every one of those options, and the delivery command passed the runner
 * only the days and the companies.
 *
 * Three places had to change together, which is why the three cases here are in one file. The
 * controller has to accept the options, the delivery command has to carry the stored ones, and
 * `ReportFile::analysis()` has to apply them — without the last, the fix carries the tax basis
 * and nothing else, because the tax basis is the one option that reaches the definition by
 * another road.
 */
final class ExportMatchesTheScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $companyId;

    private int $connectionId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = (int) $first->id;
        $this->connectionId = (int) $connection->id;

        $this->product = $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9311,
            'company_id' => null,
            'name' => 'Surgical masks',
            'default_code' => 'SKU-9311',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '2.000',
            'standard_price' => '1.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        Partner::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 410,
            'company_id' => $this->companyId,
            'name' => 'Acme Trading',
            'display_name' => 'Acme Trading',
            'is_company' => true,
            'is_customer' => true,
            'active' => true,
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9400,
            'company_id' => $this->companyId,
            'name' => 'SO/9400',
            'partner_odoo_id' => 410,
            'commercial_partner_odoo_id' => 410,
            'partner_name' => 'Acme Trading',
            'salesperson_odoo_id' => 77,
            'salesperson_name' => 'Noura',
            'date_order' => '2026-06-10 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 94000,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '50',
            'qty_delivered' => '50',
            'qty_invoiced' => '50',
            'price_unit' => '2.000',
            'discount' => '0',
            'price_subtotal' => '100.000',
            'price_tax' => '5.000',
            'price_total' => '105.000',
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);

        $this->user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW, Permissions::SALES_VIEW,
                Permissions::SALES_VIEW_CUSTOMERS, Permissions::FINANCE_VIEW, Permissions::DASHBOARD_VIEW],
            [$this->companyId],
        );
    }

    // ------------------------------------------------------- an analysis report

    #[Test]
    public function the_export_endpoint_records_the_options_the_reader_asked_for(): void
    {
        $this->actingAs($this->user);

        $export = $this->postJson('/api/v1/exports', [
            'report' => 'sales_by_customer',
            'format' => 'csv',
            'range' => 'custom',
            'from' => '2026-06-01',
            'to' => '2026-06-30',
            'currency' => 'KWD',
            'mode' => 'sync',
            'tax' => 'including',
            'dimensions' => ['salesperson'],
            'sort' => 'order_count',
            'direction' => 'asc',
        ]);

        $export->assertStatus(201);

        $row = ReportExport::query()->findOrFail($export->json('data.id'));
        $filters = is_array($row->filters) ? $row->filters : [];

        // The audit row says which question the file answered, not only which report was run.
        self::assertSame('including', $filters['tax'] ?? null);
        self::assertSame(['salesperson'], $filters['dimensions'] ?? null);
        self::assertSame('order_count', $filters['sort'] ?? null);
        self::assertSame('asc', $filters['direction'] ?? null);
    }

    #[Test]
    public function the_file_is_grouped_the_way_the_screen_was_grouped(): void
    {
        $this->actingAs($this->user);

        $screen = $this->postJson('/api/v1/reports/sales_by_customer', [
            'range' => 'custom',
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'currency' => 'KWD',
            'companies' => [$this->companyId],
            'tax' => 'including',
            'dimensions' => ['salesperson'],
        ]);

        $screen->assertOk();

        $built = app(ReportFile::class)->build(
            ReportCatalogue::get('sales_by_customer'),
            [
                'from' => '2026-06-01', 'to' => '2026-06-30', 'currency' => 'KWD',
                'companies' => [$this->companyId],
                'tax' => 'including', 'dimensions' => ['salesperson'],
            ],
            $this->user,
            'en',
        );

        // The grouping the reader chose, not the report's declared default. Before the fix the
        // file was grouped by customer whatever the reader asked for.
        self::assertContains('salesperson', $built['columns']);
        self::assertNotContains('customer', $built['columns']);

        // And the figure is on the basis the reader chose. The order is net 100.000, tax 5.000.
        $rows = [];

        foreach ($built['rows'] as $line) {
            $rows[] = array_map('strval', (array) $line);
        }

        self::assertNotSame([], $rows, 'The file carried no rows at all.');
        self::assertContains('105.000', $rows[0], 'Including tax is 105.000; excluding it is 100.000.');
    }

    #[Test]
    public function a_dimension_the_report_does_not_offer_is_dropped_rather_than_honoured(): void
    {
        $this->actingAs($this->user);

        // Run the screen first, exactly as the two cases above do. `ReportAvailability` reads
        // what the mirror has actually imported and memoises it, and a file built in a test
        // that never asked the application anything gets the "cannot be produced" shape —
        // which would make this case pass without proving anything.
        $this->postJson('/api/v1/reports/sales_by_customer', [
            'range' => 'custom',
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'currency' => 'KWD',
            'companies' => [$this->companyId],
        ])->assertOk();

        // The export must not be a wider API than the screen. `ReportExecutor` gates the asked
        // dimensions against the report's own declared and optional lists, and the file goes
        // through the same gate rather than a second copy of it.
        $built = app(ReportFile::class)->build(
            ReportCatalogue::get('sales_by_customer'),
            [
                'from' => '2026-06-01', 'to' => '2026-06-30', 'currency' => 'KWD',
                'companies' => [$this->companyId],
                'dimensions' => ['nothing_this_report_declares'],
            ],
            $this->user,
            'en',
        );

        self::assertNotContains('nothing_this_report_declares', $built['columns']);
        self::assertContains('customer', $built['columns'], 'Dropping the asked grouping leaves the declared one.');
    }

    // --------------------------------------------------------- a scheduled file

    #[Test]
    public function a_schedule_delivers_the_setup_the_owner_saved(): void
    {
        $input = [
            'report' => 'sales_by_customer',
            'range' => 'last_30_days',
            'tax' => 'including',
            'dimensions' => ['salesperson'],
            'sort' => 'order_count',
            'direction' => 'asc',
        ];

        // The options are validated and stored; it was the delivery that dropped them.
        self::assertSame('including', SavedReport::fromInput($input)->options['tax'] ?? null);

        $this->recentOrder();

        $schedule = ReportSchedule::query()->create([
            'user_id' => $this->user->id,
            'name' => 'Monthly sales, including tax, by salesperson',
            'definition' => $input,
            'definition_version' => 1,
            'format' => 'csv',
            'cadence' => ReportSchedule::DAILY,
            'hour' => 0,
            'enabled' => true,
        ]);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        $export = ReportExport::query()->findOrFail($schedule->last_export_id);

        self::assertSame('completed', $export->status, (string) json_encode($export->error));

        $filters = is_array($export->filters) ? $export->filters : [];
        self::assertSame('including', $filters['tax'] ?? null);
        self::assertSame(['salesperson'], $filters['dimensions'] ?? null);

        // Paging is not carried: a delivered file is the whole report, not its first page.
        self::assertArrayNotHasKey('page', $filters);
        self::assertArrayNotHasKey('per_page', $filters);

        $contents = (string) Storage::disk('local')->get((string) $export->file_path);

        self::assertStringContainsString('Salesperson', $contents);
        self::assertStringNotContainsString('Acme Trading', $contents);
    }

    /** One order inside `last_30_days`, so the schedule's own range has something in it. */
    private function recentOrder(): void
    {
        $product = $this->product;
        $connectionId = $this->connectionId;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => 9401,
            'company_id' => $this->companyId,
            'name' => 'SO/9401',
            'partner_odoo_id' => 410,
            'commercial_partner_odoo_id' => 410,
            'partner_name' => 'Acme Trading',
            'salesperson_odoo_id' => 77,
            'salesperson_name' => 'Noura',
            'date_order' => now()->subDays(3),
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '5.000',
            'amount_total' => '105.000',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => 94010,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '50',
            'qty_delivered' => '50',
            'qty_invoiced' => '50',
            'price_unit' => '2.000',
            'discount' => '0',
            'price_subtotal' => '100.000',
            'price_tax' => '5.000',
            'price_total' => '105.000',
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }
}
