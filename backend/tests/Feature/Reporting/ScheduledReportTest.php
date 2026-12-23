<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Reporting\StoppedExport;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Reports produced without anybody asking on the day.
 *
 * The brief's two demands of a scheduled report are that it revalidates permissions on each
 * execution and that it cannot deliver the same report twice. Both are tested here against
 * the real command, with real files written to a fake disk, because both are the kind of
 * guarantee that is easy to claim and easy to lose.
 */
final class ScheduledReportTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $secondCompanyId;

    private OdooConnection $connection;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->companyId = $first->id;
        $this->secondCompanyId = $second->id;
        $this->connection = $connection;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 801, 'company_id' => null,
            'name' => 'Olive Oil 1L', 'default_code' => 'OIL-1L', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units',
            'list_price' => '5.000', 'standard_price' => '3.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 8001, 'company_id' => $this->companyId,
            'name' => 'SO/8001', 'partner_odoo_id' => 901, 'commercial_partner_odoo_id' => 901,
            'partner_name' => 'Customer', 'date_order' => CarbonImmutable::now()->subDays(3),
            'state' => 'sale', 'invoice_status' => 'to invoice', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000', 'amount_tax' => '0', 'amount_total' => '100.000',
            'salesperson_name' => 'Dana', 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 80010,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id, 'company_id' => $this->companyId,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => '20', 'qty_delivered' => '20', 'qty_invoiced' => '0',
            'price_unit' => '5.000', 'discount' => '0', 'price_subtotal' => '100.000',
            'price_total' => '100.000', 'price_tax' => '0', 'purchase_price' => '3.000',
            'currency_code' => 'KWD', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
        ]);

        $this->owner = $this->userWithEverything([$this->companyId]);
    }

    private function schedule(array $overrides = []): ReportSchedule
    {
        return ReportSchedule::query()->create([
            'user_id' => $this->owner->id,
            'name' => 'Daily sales',
            'definition' => ['report' => 'sales_by_product', 'range' => 'last_30_days'],
            'definition_version' => 1,
            'format' => 'csv',
            'cadence' => ReportSchedule::DAILY,
            'hour' => 0,
            'enabled' => true,
            ...$overrides,
        ]);
    }

    #[Test]
    public function a_due_schedule_produces_a_file_and_says_so(): void
    {
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        // Named first, because a failed export records its reason here and an assertion on
        // the status alone would print only "failed".
        $this->assertSame('', (string) ReportExport::query()->first()?->error);
        $this->assertSame('delivered', $schedule->last_status);
        $this->assertNotNull($schedule->last_export_id);
        $this->assertSame(CarbonImmutable::now()->timezone(config('premier.business_timezone'))->format('Y-m-d'), $schedule->last_slot);

        $export = ReportExport::query()->findOrFail($schedule->last_export_id);
        $this->assertSame('completed', $export->status);
        $this->assertSame($this->owner->id, $export->user_id);

        // And the owner is told, once.
        $this->assertSame(1, Notification::query()
            ->where('user_id', $this->owner->id)
            ->where('type', 'scheduled_report')
            ->count());
    }

    /** The file says itself that nobody asked for it that day, and what period it is of, in words. */
    #[Test]
    public function the_file_names_the_schedule_it_was_made_on(): void
    {
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $export = ReportExport::query()->findOrFail($schedule->refresh()->last_export_id);
        $file = (string) $export->file()?->contents();

        $this->assertStringContainsString('Made on a schedule: Daily sales', $file);
        $this->assertStringContainsString("Period: {$export->filters['from']} to {$export->filters['to']}", $file);
    }

    /** It is one of the kinds a person chooses, like every other. The file is made all the same. */
    #[Test]
    public function whoever_turns_the_notice_off_gets_the_file_and_no_notice(): void
    {
        $listed = collect($this->actingAs($this->owner)->getJson('/api/v1/notifications/rules')->json('data'))->keyBy('type');
        $this->assertTrue($listed[NotificationTypes::SCHEDULED_REPORT]['configurable']);

        $this->putJson('/api/v1/notifications/rules', ['type' => NotificationTypes::SCHEDULED_REPORT, 'enabled' => false])->assertOk();
        app()->forgetScopedInstances();

        $schedule = $this->schedule();
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $this->assertSame('delivered', $schedule->refresh()->last_status);
        $this->assertNotNull($schedule->last_export_id);
        $this->assertSame(0, Notification::query()->count());
    }

    /** Somebody else's schedule is nobody's news, whatever they may see. */
    #[Test]
    public function only_the_owner_of_a_schedule_hears_of_it(): void
    {
        $this->userWithEverything([$this->companyId]);
        $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $this->assertSame([$this->owner->id], Notification::query()->pluck('user_id')->map(intval(...))->all());
    }

    /** What stopped it is for whoever runs the platform. Its owner is told what to do, in their language. */
    #[Test]
    public function a_fault_is_told_in_words_and_never_by_its_name(): void
    {
        config(['premier.exports.disk' => 'a_disk_nobody_described']);
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $shown = $this->actingAs($this->owner)->getJson('/api/v1/reports/schedules')->json('data.0');
        $why = StoppedExport::why('anything a program says');

        $this->assertSame(['failed', $why['en'], $why['ar']], [$shown['last_status'], $shown['last_reason'], $shown['last_reason_ar']]);
        $this->assertStringNotContainsString('a_disk_nobody_described', (string) json_encode($shown));
        $this->assertSame(0, Notification::query()->count(), 'a file that is not there was announced');
        $this->assertSame($schedule->id, $shown['id']);
    }

    /** A file its owner stopped is not one that arrived. */
    #[Test]
    public function a_file_that_was_stopped_is_not_called_delivered(): void
    {
        ReportExport::created(static fn (ReportExport $row) => $row->forceFill(['cancel_requested_at' => now()])->saveQuietly());
        $this->manyMoreProducts(600);
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        $this->assertSame(ReportExport::CANCELLED, ReportExport::query()->sole()->status);
        $this->assertSame(['skipped', 'Stopped because you asked.', 'أُوقف بناءً على طلبك.'], [$schedule->last_status, $schedule->last_reason, $schedule->last_reason_ar]);
        $this->assertSame(0, Notification::query()->count());
    }

    /** One line sold of each, so that the report is long enough to be stopped on the way. */
    private function manyMoreProducts(int $how): void
    {
        // Nobody is signed in here, and without a reader a company's own records answer nobody.
        $order = SalesOrder::query()->withoutGlobalScopes()->firstOrFail();
        $line = SalesOrderItem::query()->withoutGlobalScopes()->firstOrFail();
        $product = Product::query()->withoutGlobalScopes()->firstOrFail();

        foreach (range(1, $how) as $one) {
            $new = $product->replicate()->fill(['odoo_id' => 90000 + $one, 'name' => "Product {$one}", 'default_code' => "P-{$one}"]);
            $new->save();
            $line->replicate()->fill([
                'odoo_id' => 900000 + $one, 'sales_order_id' => $order->id,
                'product_id' => $new->id, 'product_odoo_id' => $new->odoo_id, 'name' => $new->name,
            ])->save();
        }
    }

    #[Test]
    public function a_second_run_in_the_same_slot_delivers_nothing(): void
    {
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        $firstExport = $schedule->refresh()->last_export_id;

        // Three more passes, as an hourly scheduler would make through the rest of the day.
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $this->assertSame($firstExport, $schedule->refresh()->last_export_id);
        $this->assertSame(1, ReportExport::query()->count());
        $this->assertSame(1, Notification::query()->where('type', 'scheduled_report')->count());
    }

    #[Test]
    public function a_new_day_is_a_new_delivery(): void
    {
        $schedule = $this->schedule();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        $this->assertSame(1, ReportExport::query()->count());

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDay());
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
        CarbonImmutable::setTestNow();

        $this->assertSame(2, ReportExport::query()->count());
        $this->assertNotNull($schedule->refresh()->last_export_id);
    }

    #[Test]
    public function a_deactivated_account_stops_the_delivery_and_records_why(): void
    {
        $schedule = $this->schedule();
        $this->owner->forceFill(['is_active' => false])->save();

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        $this->assertSame('skipped', $schedule->last_status);
        $this->assertStringContainsString('no longer active', (string) $schedule->last_reason);
        $this->assertStringContainsString('نشط', (string) $schedule->last_reason_ar);
        $this->assertSame(0, ReportExport::query()->count());
    }

    #[Test]
    public function losing_access_to_the_figures_stops_the_delivery(): void
    {
        // A reader who may export, but whose role no longer includes finance, scheduled the
        // receivables ageing report. The schedule does not become a standing grant.
        $reader = $this->userWith(['reports.view', 'reports.export', 'sales.view'], [$this->companyId]);

        $schedule = $this->schedule([
            'user_id' => $reader->id,
            'name' => 'Ageing',
            'definition' => ['report' => 'receivables_ageing', 'range' => 'last_30_days'],
        ]);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        $this->assertSame('skipped', $schedule->last_status);
        $this->assertStringContainsString('access to the figures', (string) $schedule->last_reason);
        $this->assertSame(0, ReportExport::query()->count());
    }

    #[Test]
    public function losing_permission_to_export_stops_the_delivery(): void
    {
        $reader = $this->userWith(['reports.view', 'sales.view'], [$this->companyId]);
        $schedule = $this->schedule(['user_id' => $reader->id, 'name' => 'No export']);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        $this->assertSame('skipped', $schedule->last_status);
        $this->assertStringContainsString('permission to export', (string) $schedule->last_reason);
    }

    #[Test]
    public function a_schedule_waits_for_its_own_hour_and_day(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 09:00:00', config('premier.business_timezone')); // a Wednesday

        $this->assertTrue($this->schedule(['hour' => 8])->isDue($now));
        $this->assertFalse($this->schedule(['name' => 'Later', 'hour' => 18])->isDue($now));

        $this->assertTrue($this->schedule([
            'name' => 'Weekly', 'cadence' => ReportSchedule::WEEKLY, 'hour' => 8, 'weekday' => 3,
        ])->isDue($now));
        $this->assertFalse($this->schedule([
            'name' => 'Weekly elsewhere', 'cadence' => ReportSchedule::WEEKLY, 'hour' => 8, 'weekday' => 1,
        ])->isDue($now));

        $this->assertTrue($this->schedule([
            'name' => 'Monthly', 'cadence' => ReportSchedule::MONTHLY, 'hour' => 8, 'day_of_month' => 10,
        ])->isDue($now));
        $this->assertFalse($this->schedule([
            'name' => 'Monthly elsewhere', 'cadence' => ReportSchedule::MONTHLY, 'hour' => 8, 'day_of_month' => 11,
        ])->isDue($now));
    }

    #[Test]
    public function a_disabled_schedule_is_left_alone(): void
    {
        $this->schedule(['enabled' => false]);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $this->assertSame(0, ReportExport::query()->count());
    }

    #[Test]
    public function a_schedule_can_only_be_created_for_a_report_the_reader_may_run(): void
    {
        Sanctum::actingAs($this->userWith(['reports.view', 'reports.export', 'sales.view'], [$this->companyId]));

        $this->postJson('/api/v1/reports/schedules', [
            'name' => 'Ageing', 'report' => 'receivables_ageing',
            'format' => 'csv', 'cadence' => 'daily', 'hour' => 7,
        ])->assertNotFound();

        $this->postJson('/api/v1/reports/schedules', [
            'name' => 'Products', 'report' => 'sales_by_product',
            'format' => 'csv', 'cadence' => 'daily', 'hour' => 7,
        ])->assertCreated();
    }

    #[Test]
    public function a_monthly_schedule_cannot_name_a_day_some_months_do_not_have(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/reports/schedules', [
            'name' => 'End of month', 'report' => 'sales_by_product',
            'format' => 'csv', 'cadence' => 'monthly', 'hour' => 7, 'day_of_month' => 31,
        ])->assertStatus(422);

        $this->postJson('/api/v1/reports/schedules', [
            'name' => 'Weekly with no day', 'report' => 'sales_by_product',
            'format' => 'csv', 'cadence' => 'weekly', 'hour' => 7,
        ])->assertStatus(422);
    }

    // ------------------------------------------------------- the company scope of a delivery

    /**
     * A second company with trade of its own, so a file covering one and a file covering two
     * are told apart by their figures and not only by a list of ids.
     */
    private function tradeInSecondCompany(): void
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 802, 'company_id' => null,
            'name' => 'Date Syrup 500ml', 'default_code' => 'SYR-500', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units',
            'list_price' => '9.000', 'standard_price' => '4.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 8002,
            'company_id' => $this->secondCompanyId,
            'name' => 'SO/8002', 'partner_odoo_id' => 902, 'commercial_partner_odoo_id' => 902,
            'partner_name' => 'Other Customer', 'date_order' => CarbonImmutable::now()->subDays(3),
            'state' => 'sale', 'invoice_status' => 'to invoice', 'delivery_status' => 'full',
            'currency_code' => 'AED', 'company_currency_code' => 'AED',
            'amount_untaxed' => '700.000', 'amount_tax' => '0', 'amount_total' => '700.000',
            'salesperson_name' => 'Rami', 'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 80020,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->secondCompanyId,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id, 'name' => $product->name,
            'product_uom_qty' => '100', 'qty_delivered' => '100', 'qty_invoiced' => '0',
            'price_unit' => '7.000', 'discount' => '0', 'price_subtotal' => '700.000',
            'price_total' => '700.000', 'price_tax' => '0', 'purchase_price' => '4.000',
            'currency_code' => 'AED', 'sequence' => 10, 'order_date' => $order->date_order, 'synced_at' => now(),
        ]);
    }

    /**
     * A reader granted both companies and not allowed to combine them is delivered ONE.
     *
     * `DeliverScheduledReports` resolves the scope in two steps — `ScopeSelection::resolve()`
     * for §7's single-company default and §8's combined permission, then `CompanyContext` for
     * the intersection — and the second step alone would deliver every company the reader may
     * see. Nothing in this file could tell the two apart: the only fixture that reached the
     * job seeded one company and a reader holding every permission, so the branch that
     * distinguishes them was unreachable from the suite and a future edit to that one line
     * would reinstate a documented past defect with everything green.
     *
     * The permissions are named rather than taken from `userWithEverything()` precisely
     * because `reports.view_combined` is the subject.
     */
    #[Test]
    public function a_reader_without_the_combined_permission_is_delivered_one_company(): void
    {
        $this->tradeInSecondCompany();

        $reader = $this->userWith([
            Permissions::REPORTS_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
        ], [$this->companyId, $this->secondCompanyId]);

        self::assertFalse($reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED));

        $schedule = $this->schedule(['user_id' => $reader->id]);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $schedule->refresh();
        self::assertSame('delivered', $schedule->last_status);

        $export = ReportExport::query()->findOrFail($schedule->last_export_id);

        self::assertSame(
            [$this->companyId],
            array_map(intval(...), (array) $export->filters['companies']),
            'a reader who cannot combine companies was posted a file covering several',
        );

        $file = (string) $export->file()?->contents();

        self::assertStringContainsString('Olive Oil 1L', $file);
        self::assertStringNotContainsString(
            'Date Syrup 500ml',
            $file,
            'the second company\'s trade is in a file its reader could not ask for on screen',
        );
    }

    /**
     * The control, so the narrowing above cannot be mistaken for a blanket refusal: the same
     * two companies, a reader who holds the grant, and a remembered two-company selection.
     */
    #[Test]
    public function a_reader_who_may_combine_is_delivered_the_selection_they_remembered(): void
    {
        $this->tradeInSecondCompany();

        $reader = $this->userWith([
            Permissions::REPORTS_VIEW,
            Permissions::REPORTS_EXPORT,
            Permissions::SALES_VIEW,
            Permissions::PRODUCTS_VIEW,
            Permissions::REPORTS_VIEW_COMBINED,
        ], [$this->companyId, $this->secondCompanyId]);

        app(ScopeSelection::class)
            ->remember($reader, [$this->companyId, $this->secondCompanyId]);

        $schedule = $this->schedule(['user_id' => $reader->id]);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $export = ReportExport::query()->findOrFail($schedule->refresh()->last_export_id);

        self::assertSame(
            [$this->companyId, $this->secondCompanyId],
            array_map(intval(...), (array) $export->filters['companies']),
        );

        $file = (string) $export->file()?->contents();

        self::assertStringContainsString('Olive Oil 1L', $file);
        self::assertStringContainsString('Date Syrup 500ml', $file);
    }

    #[Test]
    public function somebody_elses_schedule_does_not_exist(): void
    {
        $schedule = $this->schedule();

        Sanctum::actingAs($this->userWithEverything([$this->companyId]));

        $this->putJson("/api/v1/reports/schedules/{$schedule->id}", [
            'name' => 'Hijacked', 'report' => 'sales_by_product',
            'format' => 'csv', 'cadence' => 'daily', 'hour' => 7,
        ])->assertNotFound();

        $this->deleteJson("/api/v1/reports/schedules/{$schedule->id}")->assertNotFound();
        $this->assertSame('Daily sales', $schedule->refresh()->name);
    }
}
