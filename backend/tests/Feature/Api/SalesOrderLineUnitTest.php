<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A sales order line says what its three quantities are counted in.
 *
 * The other half of the purchase-side finding, in the surface the owner looks at more often. The
 * line payload published `quantity`, `delivered` and `invoiced` — correctly distinguished from
 * each other — and no unit at all, while the schema records one on the line because the same
 * product can be sold in different units. A reader could not tell a line of forty cartons from a
 * line of forty pieces, so a delivery short by two cartons read as a shortfall of two pieces.
 *
 * An unset `uom_id` is the ordinary case in Odoo and is not a gap: it means the product's own
 * unit, which is what `PositionReader::lineOrProductUnit()` resolves it to everywhere else. So the
 * label falls back to the product's and says which of the two it came from, and is null only where
 * neither record names a unit.
 */
final class SalesOrderLineUnitTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $boxes = $this->unit('Boxes of 10', 'Units', '0.1');
        $units = $this->unit('Units', null, '1');

        $inBoxes = $this->product(9201, 'Gloves', $units);
        $inUnits = $this->product(9202, 'Syringes', $units);
        $noUnit = $this->product(9203, 'Gauze', null);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7801,
            'company_id' => $this->companyId,
            'name' => 'SO/7701',
            'partner_odoo_id' => 801,
            'partner_name' => 'Gulf Trading',
            'commercial_partner_odoo_id' => 801,
            'date_order' => '2026-06-10 10:00:00',
            'state' => 'sale',
            'invoice_status' => 'to invoice',
            'delivery_status' => 'partial',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(),
        ]);

        $this->orderId = $order->id;

        // One line bought in boxes, one bought in the product's own unit, and one whose product
        // carries no unit either.
        $this->line($order, $inBoxes, 'Gloves in cartons', $boxes);
        $this->line($order, $inUnits, 'Syringes, loose', null);
        $this->line($order, $noUnit, 'Gauze', null);

        $this->actingAs($this->userWithEverything([$this->companyId]));
    }

    #[Test]
    public function each_line_names_the_unit_its_own_quantities_are_counted_in(): void
    {
        $lines = $this->lines();

        self::assertSame('Boxes of 10', $lines['Gloves in cartons']['unit']);
        self::assertSame('line', $lines['Gloves in cartons']['unit_basis']);

        // Not "Units" because the box's category reference is Units: the quantity on the line is
        // in boxes, and labelling it with the reference would read as forty pieces.
        self::assertNotSame('Units', $lines['Gloves in cartons']['unit']);
    }

    #[Test]
    public function a_line_with_no_unit_of_its_own_is_counted_in_the_products(): void
    {
        $lines = $this->lines();

        self::assertSame('Units', $lines['Syringes, loose']['unit']);
        self::assertSame('product', $lines['Syringes, loose']['unit_basis']);
    }

    #[Test]
    public function a_line_whose_product_names_no_unit_either_says_so_rather_than_guessing(): void
    {
        $lines = $this->lines();

        self::assertNull($lines['Gauze']['unit']);
        self::assertNull($lines['Gauze']['unit_basis']);
        self::assertSame('no_unit_recorded', $lines['Gauze']['unit_unavailable_reason']);
    }

    #[Test]
    public function the_quantities_themselves_are_unchanged(): void
    {
        $lines = $this->lines();

        self::assertSame('40.000000', $lines['Gloves in cartons']['quantity']);
        self::assertSame('10.000000', $lines['Gloves in cartons']['delivered']);
        self::assertSame('0.000000', $lines['Gloves in cartons']['invoiced']);
    }

    /** @return array<string, array<string, mixed>> */
    private function lines(): array
    {
        $items = $this->getJson('/api/v1/orders/'.$this->orderId)->assertOk()->json('data.items');

        $byDescription = [];

        foreach ($items as $item) {
            $byDescription[$item['description']] = $item;
        }

        return $byDescription;
    }

    private function unit(string $name, ?string $reference, string $factor): UnitOfMeasure
    {
        static $odooId = 300;
        $odooId++;

        return UnitOfMeasure::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => $name,
            'reference_name' => $reference,
            'category_odoo_id' => 1,
            'factor' => $factor,
            'factor_inv' => bcdiv('1', $factor, 12),
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function product(int $odooId, string $name, ?UnitOfMeasure $unit): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'SKU-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => $unit?->name, 'uom_id' => $unit?->id,
            'uom_odoo_id' => $unit?->odoo_id,
            'list_price' => '3.000', 'standard_price' => '1.500', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $name, ?UnitOfMeasure $unit): void
    {
        static $odooId = 90000;
        $odooId++;

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'sales_order_id' => $order->id, 'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id, 'product_odoo_id' => $product->odoo_id,
            'uom_id' => $unit?->id, 'uom_odoo_id' => $unit?->odoo_id,
            'name' => $name, 'product_uom_qty' => '40', 'qty_delivered' => '10', 'qty_invoiced' => '0',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '60',
            'price_total' => '60', 'price_tax' => '0', 'purchase_price' => '1.500',
            'currency_code' => 'KWD', 'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
