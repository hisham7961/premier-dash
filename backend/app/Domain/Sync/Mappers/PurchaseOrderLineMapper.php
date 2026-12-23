<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

final class PurchaseOrderLineMapper extends BaseMapper
{
    /** @var array<int, array{id:int, date:?string, currency:?string, company:int}> */
    private array $orders = [];

    public function model(): string
    {
        return 'purchase.order.line';
    }

    public function table(): string
    {
        return 'purchase_order_items';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('products', $this->idsOf($records, 'product_id'));
        $resolver->preload('units_of_measure', array_values(array_filter(array_map(
            static fn (array $record): ?int => self::unitOf($record),
            $records,
        ))));

        $orderIds = $this->idsOf($records, 'order_id');

        if ($orderIds === []) {
            return;
        }

        foreach (DB::table('purchase_orders')
            ->where('odoo_connection_id', $resolver->connectionId())
            ->whereIn('odoo_id', $orderIds)
            ->get(['id', 'odoo_id', 'date_order', 'currency_code', 'company_id']) as $row) {
            $this->orders[(int) $row->odoo_id] = [
                'id' => (int) $row->id,
                'date' => $row->date_order,
                'currency' => $row->currency_code,
                'company' => (int) $row->company_id,
            ];
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $orderOdooId = OdooValue::id($record['order_id'] ?? null);
        $order = $orderOdooId !== null ? ($this->orders[$orderOdooId] ?? null) : null;

        if ($order === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'purchase_order_id' => $order['id'],
            'order_odoo_id' => $orderOdooId,
            'company_id' => $order['company'],
            'product_id' => $resolver->resolve('products', OdooValue::id($record['product_id'] ?? null)),
            'product_odoo_id' => OdooValue::id($record['product_id'] ?? null),
            // The brand is no answer of Odoo's: `PostSyncPasses::brandsOntoLines()` keeps it, and a second reading leaves it.
            'display_type' => OdooValue::string($record['display_type'] ?? null),
            'name' => OdooValue::string($record['name'] ?? null),
            'product_qty' => OdooValue::decimal($record['product_qty'] ?? null),
            // The unit this line was written in. Odoo keeps it on the line, not only on the
            // product, so the same product can be sold in Units on one line and Dozens on the
            // next; a quantity metric reads this to decide whether it is adding comparable
            // things. Null when Odoo did not expose the field, which reads as "unknown unit".
            'uom_id' => $resolver->resolve('units_of_measure', self::unitOf($record)),
            'uom_odoo_id' => self::unitOf($record),
            'qty_received' => OdooValue::decimal($record['qty_received'] ?? null),
            'qty_invoiced' => OdooValue::decimal($record['qty_invoiced'] ?? null),
            'price_unit' => OdooValue::decimal($record['price_unit'] ?? null),
            // Null up to 16.0, where an order has no field for it. None was given, and none can be.
            'discount' => OdooValue::nullableDecimal($record['discount'] ?? null),
            'price_subtotal' => OdooValue::decimal($record['price_subtotal'] ?? null),
            'price_total' => OdooValue::decimal($record['price_total'] ?? null),
            'price_tax' => OdooValue::decimal($record['price_tax'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $order['currency']) ?? 'KWD',
            'date_planned' => OdooValue::dateTime($record['date_planned'] ?? null),
            'order_date' => $order['date'],
        ];
    }

    /**
     * The Odoo id of the unit this line was written in, or null where this Odoo names none.
     *
     * `product_uom` up to 18.0, `product_uom_id` in 19.0 and `uom_id` from 20.0. Whichever came back is
     * read.
     *
     * @param  array<string, mixed>  $record
     */
    private static function unitOf(array $record): ?int
    {
        return OdooValue::id($record['uom_id'] ?? null)
            ?? OdooValue::id($record['product_uom_id'] ?? null)
            ?? OdooValue::id($record['product_uom'] ?? null);
    }
}
