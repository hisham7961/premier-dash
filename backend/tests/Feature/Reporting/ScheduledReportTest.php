<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Models\Notification;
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

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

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
