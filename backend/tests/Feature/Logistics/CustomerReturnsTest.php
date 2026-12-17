<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use App\Domain\Access\Permissions;
use App\Models\InventoryMovement;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one transfer whose direction and counterparty disagree.
 *
 * `DeliveryController::allowedKinds()` maps `outgoing` to sales, `incoming` to purchases and
 * `internal` to inventory, which is right for every ordinary transfer: goods coming in come from a
 * supplier. A customer return is incoming and is not a purchase. It is the tail of a sale, and
 * without an exception a sales reader is refused their own returns and can only have them by also
 * holding the permission over the supplier list — which is not a trade anyone should have to make,
 * and is a strange way to acquire the supplier list.
 *
 * The exception has to be narrow, because `incoming` at large is the receipts list. These tests
 * pin both edges: that `returns=1` opens exactly the transfers Odoo marked as customer returns, and
 * that it opens nothing else — a sales reader asking for incoming transfers without it is refused
 * as before, and asking with it does not get the supplier receipt sitting in the same table.
 */
final class CustomerReturnsTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private Shipment $customerReturn;

    private Shipment $supplierReceipt;

    private Shipment $delivery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        // The list carries a default period, so the fixtures have to sit inside one.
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

        $this->delivery = $this->shipment('OUT-1', 'outgoing');
        $this->customerReturn = $this->shipment('IN-RET-1', 'incoming');
        $this->supplierReceipt = $this->shipment('IN-PO-1', 'incoming');

        $this->move($this->delivery, isReturn: false);
        $this->move($this->customerReturn, isReturn: true);
        $this->move($this->supplierReceipt, isReturn: false);
    }

    // ── What the exception opens ────────────────────────────────────────────────────────

    #[Test]
    public function a_sales_reader_can_list_the_goods_their_customers_sent_back(): void
    {
        $body = $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries?returns=1')
            ->assertOk()
            ->json();

        self::assertSame(['IN-RET-1'], array_column($body['data'], 'number'));
    }

    #[Test]
    public function a_sales_reader_can_open_one_of_those_returns(): void
    {
        // Both halves or neither. A list that offers a reader their returns and a record route
        // that 404s on every one of them is a working list of broken links.
        $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries/'.$this->customerReturn->id)
            ->assertOk()
            ->assertJsonPath('data.number', 'IN-RET-1');
    }

    // ── What it does not open ───────────────────────────────────────────────────────────

    #[Test]
    public function the_supplier_receipt_in_the_same_table_is_not_opened_by_it(): void
    {
        // The edge this exception lives or dies on. `incoming` is the receipts list, and relaxing
        // the kind check without narrowing the rows would have handed a sales reader the supplier
        // side of the business — which is the exposure the two permissions exist to keep apart.
        $body = $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries?returns=1')
            ->assertOk()
            ->json();

        self::assertNotContains('IN-PO-1', array_column($body['data'], 'number'));

        $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries/'.$this->supplierReceipt->id)
            ->assertNotFound();
    }

    #[Test]
    public function incoming_transfers_at_large_are_still_refused_without_the_purchases_permission(): void
    {
        $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries?kind=incoming')
            ->assertForbidden();
    }

    #[Test]
    public function asking_for_returns_does_not_quietly_add_the_receipts_to_an_ordinary_list(): void
    {
        // Without `returns=1` nothing changes: the sales reader sees their outgoing transfers and
        // neither incoming row.
        $body = $this->actingAs($this->salesReader())
            ->getJson('/api/v1/deliveries')
            ->assertOk()
            ->json();

        self::assertSame(['OUT-1'], array_column($body['data'], 'number'));
    }

    #[Test]
    public function a_reader_with_neither_permission_gets_no_returns_either(): void
    {
        $inventoryOnly = $this->userWith([Permissions::INVENTORY_VIEW], [$this->companyId]);

        $body = $this->actingAs($inventoryOnly)
            ->getJson('/api/v1/deliveries?returns=1')
            ->assertOk()
            ->json();

        // `internal` is all they may see, and no internal transfer here carries a return move. The
        // relaxation is conditional on `sales.view` and this reader does not hold it.
        self::assertSame([], array_column($body['data'], 'number'));

        $this->actingAs($inventoryOnly)
            ->getJson('/api/v1/deliveries/'.$this->customerReturn->id)
            ->assertNotFound();
    }

    #[Test]
    public function a_purchases_reader_still_sees_the_receipt_and_not_the_delivery(): void
    {
        // The existing mapping is untouched for everyone else. A customer return is incoming, so a
        // purchases reader sees it as they always have — this exception adds a reader, it does not
        // move the rows.
        $body = $this->actingAs($this->userWith([Permissions::INVENTORY_VIEW, Permissions::PURCHASES_VIEW], [$this->companyId]))
            ->getJson('/api/v1/deliveries')
            ->assertOk()
            ->json();

        $names = array_column($body['data'], 'number');
        sort($names);

        self::assertSame(['IN-PO-1', 'IN-RET-1'], $names);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────

    /**
     * A sales reader of the transfers list.
     *
     * `inventory.view` as well, because that is what the route's own middleware requires — see the
     * note on the route. It opens the door; `allowedKinds()` then decides which rows are behind it,
     * and for this reader that is `internal` and `outgoing`, never `incoming`.
     */
    private function salesReader(): User
    {
        return $this->userWith([Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
    }

    private function shipment(string $name, string $kind): Shipment
    {
        return Shipment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($name),
            'company_id' => $this->companyId,
            'name' => $name,
            'partner_odoo_id' => 8200,
            'partner_name' => 'Al Noor Clinics',
            'picking_type_code' => $kind,
            'state' => 'done',
            'scheduled_date' => '2026-06-18 09:00:00',
            'date_done' => '2026-06-18 15:00:00',
        ]);
    }

    private function move(Shipment $shipment, bool $isReturn): InventoryMovement
    {
        $product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($shipment->name.'-p'),
            'company_id' => null,
            'name' => 'Item for '.$shipment->name,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'currency_code' => 'KWD',
            'active' => true,
        ]);

        return InventoryMovement::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => crc32($shipment->name.'-m'),
            'company_id' => $this->companyId,
            'reference' => $shipment->name,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'date' => '2026-06-18 15:30:00',
            'state' => 'done',
            'quantity' => '3',
            'product_uom_qty' => '3',
            'location_usage' => $isReturn ? 'customer' : 'internal',
            'location_dest_usage' => $isReturn ? 'internal' : 'customer',
            'shipment_id' => $shipment->id,
            'picking_odoo_id' => $shipment->odoo_id,
            'is_return' => $isReturn,
            'partner_odoo_id' => 8200,
        ]);
    }
}
