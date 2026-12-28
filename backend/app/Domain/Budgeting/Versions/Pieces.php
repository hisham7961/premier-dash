<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use App\Domain\Intelligence\MetricRegistry;

/** Which figure counts the pieces behind an amount, so that a difference can be told apart into more of them and dearer ones. */
final class Pieces
{
    private const OF = [
        'revenue' => 'qty_ordered', 'revenue_incl_tax' => 'qty_ordered', 'invoiced_revenue' => 'invoiced_qty', 'invoiced_revenue_incl_tax' => 'invoiced_qty', 'purchase_cost' => 'purchase_qty_ordered', 'purchase_cost_incl_tax' => 'purchase_qty_ordered',
        'purchase_total' => 'purchase_order_count', 'store_sales' => 'store_order_count', 'store_sales_net' => 'store_order_count', 'store_line_sales' => 'store_items_sold', 'ad_spend' => 'ad_clicks', 'parcel_cost' => 'parcels_sent', 'captured' => 'payments_taken',
    ];

    public static function countedBy(string $measure): ?string
    {
        $counts = self::OF[$measure] ?? null;

        return $counts !== null && MetricRegistry::has($counts) ? $counts : null;
    }
}
