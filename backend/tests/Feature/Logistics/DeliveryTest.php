<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use App\Domain\Access\Permissions;
use App\Models\InventoryMovement;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The delivery endpoints.
 *
 * A picking has two dates — when it was meant to happen and when it did — and most of what
 * can go wrong here is one standing in for the other. The rest is permission: an outgoing
 * delivery says what a customer received, a receipt says what a supplier sent, and seeing one
 * is not seeing the other.
 */
final class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    /** @var array<string, Shipment> */
    private array $shipments = [];

    private SalesOrder $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->travelTo('2026-06-20 09:00:00');

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8200,
            'company_id' => $this->companyId,
            'name' => 'Al Noor Clinics',
            'display_name' => 'Al Noor Clinics',
            'is_company' => true,
            'is_customer' => true,
            'active' => true,
        ]);

        $this->order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 5500,
            'company_id' => $this->companyId,
            'name' => 'SO-5500',
            'state' => 'sale',
            'partner_odoo_id' => 8200,
            'partner_name' => 'Al Noor Clinics',
            'date_order' => '2026-06-01 08:00:00',
            'currency_code' => 'KWD',
            'amount_untaxed' => '1000.000',
            'amount_tax' => '0.000',
            'amount_total' => '1000.000',
            'company_currency_code' => 'KWD',
            'rate_to_company' => '1.000000000000',
        ]);

        // Done on the 18th, but it was due on the 10th: completed, so not late any more.
        $this->shipments['OUT-DONE'] = $this->shipment('OUT-DONE', 'outgoing', 'done', '2026-06-10 08:00:00', '2026-06-18 15:30:00', saleOrder: 5500);
        // Due a week ago and still open: late.
        $this->shipments['OUT-LATE'] = $this->shipment('OUT-LATE', 'outgoing', 'assigned', '2026-06-13 08:00:00', null);
        // Due next week: open, not late.
        $this->shipments['OUT-SOON'] = $this->shipment('OUT-SOON', 'outgoing', 'confirmed', '2026-06-27 08:00:00', null);
        $this->shipments['IN-DONE'] = $this->shipment('IN-DONE', 'incoming', 'done', '2026-06-12 08:00:00', '2026-06-12 11:00:00');
        $this->shipments['INT-DONE'] = $this->shipment('INT-DONE', 'internal', 'done', '2026-06-14 08:00:00', '2026-06-14 16:00:00');
        $this->shipments['OTHER-CO'] = $this->shipment('OTHER-CO', 'outgoing', 'done', '2026-06-15 08:00:00', '2026-06-15 12:00:00', companyId: $this->otherCompanyId);
    }

    #[Test]
    public function the_kinds_returned_follow_the_permissions_the_caller_holds(): void
    {
        $salesOnly = $this->userWith([Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW], [$this->companyId]);

        $response = $this->actingAs($salesOnly)->getJson('/api/v1/deliveries');

        $response->assertOk();
        // `inventory.view` opens the endpoint and brings internal transfers with it; sales
        // brings the outgoing ones. Receipts stay behind the purchases permission.
        $this->assertSame(['outgoing', 'internal'], $response->json('meta.kinds'));

        $numbers = array_column($response->json('data'), 'number');
        $this->assertContains('OUT-DONE', $numbers);
        $this->assertContains('INT-DONE', $numbers);
        $this->assertNotContains('IN-DONE', $numbers);

        $this->actingAs($salesOnly)->getJson('/api/v1/deliveries?kind=incoming')
            ->assertForbidden()
            ->assertJsonPath('error', 'not_permitted');
    }

    #[Test]
    public function a_completed_date_range_cannot_contain_something_that_has_not_completed(): void
    {
        // The whole of June, by completion date. OUT-LATE and OUT-SOON have no completion
        // date, so they are not in it — the alternative is answering a question about
        // completion with rows that have not completed.
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/deliveries?date_basis=completed&from=2026-06-01&to=2026-06-30');

        $response->assertOk();
        $numbers = array_column($response->json('data'), 'number');

        $this->assertContains('OUT-DONE', $numbers);
        $this->assertNotContains('OUT-LATE', $numbers);
        $this->assertNotContains('OUT-SOON', $numbers);
        $this->assertSame('completed', $response->json('meta.date_basis'));
        $this->assertStringContainsString('not yet completed', (string) $response->json('meta.date_basis_note'));
    }

    #[Test]
    public function the_scheduled_basis_is_the_default_and_keeps_the_pending_ones(): void
    {
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/deliveries?from=2026-06-01&to=2026-06-30');

        $numbers = array_column($response->json('data'), 'number');

        $this->assertContains('OUT-LATE', $numbers, 'A pending delivery vanished from its own scheduled month.');
        $this->assertContains('OUT-SOON', $numbers);
        $this->assertSame('scheduled', $response->json('meta.date_basis'));
    }

    #[Test]
    public function late_means_overdue_and_still_open_not_merely_delivered_behind_schedule(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/deliveries?late=1');

        $numbers = array_column($response->json('data'), 'number');

        $this->assertSame(['OUT-LATE'], $numbers);

        $row = $response->json('data.0');
        $this->assertTrue($row['is_late']);
        $this->assertSame(7, $row['days_late']);
    }

    #[Test]
    public function a_delivery_that_ran_over_but_completed_reports_no_lateness_rather_than_zero(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/deliveries/'.$this->shipments['OUT-DONE']->id);

        $response->assertOk();
        $response->assertJsonPath('data.is_late', false);
        // Null, not 0: there is no lateness to report on a finished movement, and 0 would
        // read as "it was on time".
        $response->assertJsonPath('data.days_late', null);
        $this->assertSame('2026-06-18T15:30:00+00:00', $response->json('data.completed_at'));
    }

    /**
     * The same question, asked of the Reports Centre rather than the API.
     *
     * The two answered it differently: the API returned null with a comment explaining that 0
     * would read as "on time", and the report returned 0 — so the same finished movement was
     * "not applicable" on the deliveries screen and "delivered exactly on schedule" in the
     * report of it, and in the PDF and spreadsheet made from that report. One engine, one
     * answer: that is what §8 asks for, and a column that means two things in two places is
     * the specific failure it asks for it against.
     */
    #[Test]
    public function the_report_says_the_same_thing_about_lateness_as_the_api(): void
    {
        $reporter = $this->userWith([
            Permissions::INVENTORY_VIEW,
            Permissions::SALES_VIEW,
            Permissions::PURCHASES_VIEW,
            Permissions::REPORTS_VIEW,
        ], [$this->companyId]);

        $response = $this->actingAs($reporter)
            ->getJson('/api/v1/reports/deliveries?'.http_build_query([
                'from' => '2026-06-01',
                'to' => '2026-06-30',
                'per_page' => 50,
            ]));

        $response->assertOk();

        $rows = collect($response->json('data.rows'))->keyBy('number');

        self::assertTrue($rows->has('OUT-DONE'), 'the completed movement is not in its own report');
        self::assertNull($rows['OUT-DONE']['days_late'], 'a finished movement was reported as 0 days late');

        // And a genuinely late one still carries its figure, in both places alike.
        self::assertSame(7, $rows['OUT-LATE']['days_late']);
    }

    #[Test]
    public function the_detail_shows_what_was_asked_for_beside_what_actually_moved(): void
    {
        $this->line($this->shipments['OUT-DONE'], 'Surgical masks, box of 50', demanded: '100.000', done: '60.000');

        $response = $this->actingAs($this->reader())->getJson('/api/v1/deliveries/'.$this->shipments['OUT-DONE']->id);

        $line = $response->json('data.lines.0');

        $this->assertSame('Surgical masks, box of 50', $line['product']);
        $this->assertSame('100.000000', $line['quantity_demanded']);
        $this->assertSame('60.000000', $line['quantity_done'], 'A partial delivery reads as a full one.');
    }

    #[Test]
    public function the_detail_names_the_order_the_movement_belongs_to(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/deliveries/'.$this->shipments['OUT-DONE']->id);

        $response->assertJsonPath('data.order.kind', 'sale');
        $response->assertJsonPath('data.order.number', 'SO-5500');
        $response->assertJsonPath('data.order.id', $this->order->id);
    }

    #[Test]
    public function a_caller_without_sales_permission_sees_the_movement_but_not_the_order_behind_it(): void
    {
        // Warehouse staff may need to see that a pallet left. What it sold for, and which
        // order it belonged to, is a different disclosure.
        $stockOnly = $this->userWith([Permissions::INVENTORY_VIEW], [$this->companyId]);

        $response = $this->actingAs($stockOnly)->getJson('/api/v1/deliveries/'.$this->shipments['INT-DONE']->id);

        $response->assertOk();
        $response->assertJsonPath('data.order', null);

        // And an outgoing delivery is not theirs to read at all.
        $this->actingAs($stockOnly)->getJson('/api/v1/deliveries/'.$this->shipments['OUT-DONE']->id)
            ->assertNotFound();
    }

    #[Test]
    public function another_companys_movements_are_absent_from_the_list_and_the_detail(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/deliveries');

        $this->assertNotContains('OTHER-CO', array_column($response->json('data'), 'number'));

        $this->actingAs($this->reader())->getJson('/api/v1/deliveries/'.$this->shipments['OTHER-CO']->id)
            ->assertNotFound();
    }

    #[Test]
    public function filtering_by_an_order_the_caller_cannot_read_returns_nothing_rather_than_everything(): void
    {
        // A filter that cannot be resolved must narrow to nothing. Dropping it would answer a
        // different question than the one asked, with a full list.
        $response = $this->actingAs($this->reader())
            ->getJson('/api/v1/deliveries?sale_order_id=999999');

        $response->assertOk();
        $this->assertSame([], $response->json('data'));

        $real = $this->actingAs($this->reader())
            ->getJson('/api/v1/deliveries?sale_order_id='.$this->order->id);

        $this->assertSame(['OUT-DONE'], array_column($real->json('data'), 'number'));
    }

    private function reader(): User
    {
        return $this->userWith([
            Permissions::INVENTORY_VIEW,
            Permissions::SALES_VIEW,
            Permissions::PURCHASES_VIEW,
        ], [$this->companyId]);
    }

    private function shipment(
        string $name,
        string $kind,
        string $state,
        string $scheduled,
        ?string $done,
        ?int $saleOrder = null,
        ?int $companyId = null,
    ): Shipment {
        return Shipment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $companyId ?? $this->companyId,
            'name' => $name,
            'partner_odoo_id' => 8200,
            'partner_name' => 'Al Noor Clinics',
            'picking_type_code' => $kind,
            'state' => $state,
            'scheduled_date' => $scheduled,
            'date_done' => $done,
            'origin' => $saleOrder === null ? null : 'SO-5500',
            'sale_order_odoo_id' => $saleOrder,
        ]);
    }

    private function line(Shipment $shipment, string $productName, string $demanded, string $done): void
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($productName),
            'company_id' => $this->companyId,
            'name' => $productName,
            'default_code' => 'SKU-'.crc32($productName),
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '10.000',
            'standard_price' => '6.000',
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        InventoryMovement::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($shipment->name.$productName),
            'company_id' => $this->companyId,
            'reference' => $shipment->name,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'date' => '2026-06-18 15:30:00',
            'state' => 'done',
            'quantity' => $done,
            'product_uom_qty' => $demanded,
            'shipment_id' => $shipment->id,
            'picking_odoo_id' => $shipment->odoo_id,
            'is_return' => false,
        ]);
    }
}
