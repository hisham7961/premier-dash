<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

final class SalesOrderLineMapper extends BaseMapper
{
    /** @var array<int, array{id:int, date:?string, currency:?string}> */
    private array $orders = [];

    public function model(): string
    {
        return 'sale.order.line';
    }

    public function table(): string
    {
        return 'sales_order_items';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('products', $this->idsOf($records, 'product_id'));

        // Order date is denormalised onto the line so period aggregation never needs a
        // join; load it for the whole page in one query.
        $orderOdooIds = $this->idsOf($records, 'order_id');

        if ($orderOdooIds === []) {
            return;
        }

        $rows = DB::table('sales_orders')
            ->whereIn('odoo_id', $orderOdooIds)
            ->get(['id', 'odoo_id', 'date_order', 'currency_code']);

        foreach ($rows as $row) {
            $this->orders[(int) $row->odoo_id] = [
                'id' => (int) $row->id,
                'date' => $row->date_order,
                'currency' => $row->currency_code,
            ];
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $orderOdooId = OdooValue::id($record['order_id'] ?? null);
        $order = $orderOdooId !== null ? ($this->orders[$orderOdooId] ?? null) : null;

        // The parent order must already be mirrored. Sync order guarantees it; if the line
        // still arrives first (a race on a very busy database) it is skipped and picked up
        // on the next incremental pass, when the order exists.
        if ($order === null) {
            return null;
        }

        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        if ($companyId === null) {
            return null;
        }

        $productId = $resolver->resolve('products', OdooValue::id($record['product_id'] ?? null));

        return [
            ...$this->envelope($record, $connection),
            'sales_order_id' => $order['id'],
            'order_odoo_id' => $orderOdooId,
            'company_id' => $companyId,
            'product_id' => $productId,
            'product_odoo_id' => OdooValue::id($record['product_id'] ?? null),
            'product_brand_id' => null, // assigned by the brand-mapping pass after sync
            'name' => OdooValue::string($record['name'] ?? null),
            'product_uom_qty' => OdooValue::decimal($record['product_uom_qty'] ?? null),
            'qty_delivered' => OdooValue::decimal($record['qty_delivered'] ?? null),
            'qty_invoiced' => OdooValue::decimal($record['qty_invoiced'] ?? null),
            'price_unit' => OdooValue::decimal($record['price_unit'] ?? null),
            'discount' => OdooValue::decimal($record['discount'] ?? null),
            'price_subtotal' => OdooValue::decimal($record['price_subtotal'] ?? null),
            'price_total' => OdooValue::decimal($record['price_total'] ?? null),
            'price_tax' => OdooValue::decimal($record['price_tax'] ?? null),
            // Present only when the sale_margin module is installed; null otherwise, which
            // is what makes gross profit fall back to an explicitly labelled estimate.
            'purchase_price' => OdooValue::nullableDecimal($record['purchase_price'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null, $order['currency']),
            'sequence' => OdooValue::int($record['sequence'] ?? null, 10),
            // Section headers and notes are rows in Odoo but not sellable lines.
            'display_type' => OdooValue::string($record['display_type'] ?? null),
            'order_date' => $order['date'],
        ];
    }
}
