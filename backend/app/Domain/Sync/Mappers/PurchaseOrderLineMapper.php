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

        $orderIds = $this->idsOf($records, 'order_id');

        if ($orderIds === []) {
            return;
        }

        foreach (DB::table('purchase_orders')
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
            'product_brand_id' => null,
            'name' => OdooValue::string($record['name'] ?? null),
            'product_qty' => OdooValue::decimal($record['product_qty'] ?? null),
            'qty_received' => OdooValue::decimal($record['qty_received'] ?? null),
            'qty_invoiced' => OdooValue::decimal($record['qty_invoiced'] ?? null),
            'price_unit' => OdooValue::decimal($record['price_unit'] ?? null),
            'discount' => OdooValue::decimal($record['discount'] ?? null),
            'price_subtotal' => OdooValue::decimal($record['price_subtotal'] ?? null),
            'price_total' => OdooValue::decimal($record['price_total'] ?? null),
            'price_tax' => OdooValue::decimal($record['price_tax'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $order['currency']) ?? 'KWD',
            'date_planned' => OdooValue::dateTime($record['date_planned'] ?? null),
            'order_date' => $order['date'],
        ];
    }
}
