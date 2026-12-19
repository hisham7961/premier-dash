<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The same date typed on two screens selects the same movement.
 *
 * Purchase orders and the receipts raised against them are the two documents an owner reconciles
 * against each other, and they are filtered from the same date box. `PurchaseOrderController`
 * bounds that filter on business-timezone days and writes out why; `DeliveryController` bounded it
 * on `startOfDay()` and `endOfDay()`, which Laravel resolves in the app timezone — UTC. Three hours
 * apart, so a movement completed in the first three hours of a business day was missing from a
 * report filtered from that day and present in one filtered to the day before.
 */
final class DeliveryDateFilterTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        // One shipment and one purchase order at 01:00 Asia/Kuwait on 2026-06-10, which is
        // 22:00 UTC on 2026-06-09 — the three hours the two screens used to disagree about.
        Shipment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5501,
            'company_id' => $this->companyId,
            'name' => 'WH/IN/5501',
            'picking_type_code' => 'incoming',
            'state' => 'done',
            'scheduled_date' => '2026-06-09 22:00:00',
            'date_done' => '2026-06-09 22:00:00',
            'synced_at' => now(),
        ]);

        DB::table('purchase_orders')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 6601,
            'company_id' => $this->companyId,
            'name' => 'PO/6601',
            'partner_odoo_id' => 701,
            'partner_name' => 'Wholesaler',
            'date_order' => '2026-06-09 22:00:00',
            'state' => 'purchase',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    #[Test]
    public function a_movement_in_the_first_hours_of_a_business_day_is_listed_under_that_day(): void
    {
        self::assertSame(1, $this->deliveries('2026-06-10', '2026-06-10'), 'deliveries on the 10th');
        self::assertSame(1, $this->purchaseOrders('2026-06-10', '2026-06-10'), 'orders on the 10th');
    }

    #[Test]
    public function it_is_not_listed_under_the_day_before(): void
    {
        self::assertSame(0, $this->deliveries('2026-06-09', '2026-06-09'), 'deliveries on the 9th');
        self::assertSame(0, $this->purchaseOrders('2026-06-09', '2026-06-09'), 'orders on the 9th');
    }

    #[Test]
    public function a_movement_in_the_last_second_of_the_day_is_not_lost(): void
    {
        // The half-open bound is preferred to endOfDay() for this: 23:59:59 in business time is
        // 20:59:59 UTC on the same date, and a bound written as `<= endOfDay` on a timestamp
        // column drops whatever falls in the last fraction of a second.
        Shipment::query()->where('odoo_id', 5501)->update([
            'date_done' => '2026-06-10 20:59:59',
            'scheduled_date' => '2026-06-10 20:59:59',
        ]);

        self::assertSame(1, $this->deliveries('2026-06-10', '2026-06-10'));
    }

    private function deliveries(string $from, string $to): int
    {
        return count($this->getJson(
            '/api/v1/deliveries?date_basis=completed&from='.$from.'&to='.$to
        )->assertOk()->json('data'));
    }

    private function purchaseOrders(string $from, string $to): int
    {
        return count($this->getJson(
            '/api/v1/purchase-orders?from='.$from.'&to='.$to
        )->assertOk()->json('data'));
    }
}
