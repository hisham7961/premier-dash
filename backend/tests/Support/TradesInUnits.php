<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Product;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** What a business that counts in pieces and in dozens has: goods, a shelf, sales and purchases. */
trait TradesInUnits
{
    private int $companyId;

    private int $connectionId;

    private int $productId;

    private function lot(?int $company): int
    {
        return DB::table('inventory_lots')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 77, 'company_id' => $company, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'name' => 'LOT-1', 'expiration_date' => now()->addDays(20)->toDateTimeString(),
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0: int, 1: int} */
    private function unitsOf(): array
    {
        $unit = fn (int $odoo, string $name, string $of): int => (int) DB::table('units_of_measure')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odoo, 'name' => $name,
            'category_odoo_id' => 1, 'unit_group' => 'category:1', 'reference_name' => 'Units',
            'factor' => $of === '1' ? '1' : '0.083333333333', 'factor_inv' => $of, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$unit(13, 'Units', '1'), $unit(14, 'Dozens', '12')];
    }

    private function product(int $odooId, string $name): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
    }

    private function balance(string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 3001 + ($companyId ?? 0),
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function salesOrder(
        int $odooId,
        string $orderedAt,
        int $companyId,
        int $productOdooId,
        string $quantity,
    ): void {
        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $orderedAt, 'state' => 'sale',
            'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $companyId,
            'product_id' => $this->productId, 'product_odoo_id' => $productOdooId, 'name' => 'Line',
            // Delivered in full, so nothing is outstanding: the position under test is the shelf.
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $orderedAt,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completedPurchase(
        int $odooId,
        string $orderedOn,
        string $doneOn,
        string $price = '1.500',
        string $state = 'purchase',
        ?int $companyId = null,
    ): void {
        $companyId ??= $this->companyId;

        $partnerId = DB::table('partners')->where('odoo_id', 700)->value('id')
            ?? DB::table('partners')->insertGetId([
                'odoo_connection_id' => $this->connectionId, 'odoo_id' => 700, 'company_id' => null,
                'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
                'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId, 'name' => 'PO/'.$odooId, 'partner_id' => $partnerId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'state' => $state,
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'name' => 'Line', 'product_qty' => '100',
            // Received in full, so nothing of this is still incoming.
            'qty_received' => '100', 'qty_invoiced' => '100', 'price_unit' => $price,
            'discount' => '0', 'price_subtotal' => '0', 'price_total' => '0', 'price_tax' => '0',
            'currency_code' => 'KWD', 'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 5000,
            'company_id' => $companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function movement(string $at, string $quantity, bool $out, ?int $companyId = null): void
    {
        DB::table('inventory_movements')->insert([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => (int) abs(crc32($at.($companyId ?? 0))) % 100000,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'product_odoo_id' => 601, 'quantity' => (string) BigDecimal::of($quantity)->abs(),
            'location_usage' => $out ? 'internal' : 'supplier',
            'location_dest_usage' => $out ? 'customer' : 'internal',
            'state' => 'done', 'date' => $at, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
