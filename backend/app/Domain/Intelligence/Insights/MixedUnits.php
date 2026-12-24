<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

/** Products bought in more than one unit of measure, whose prices cannot be set against each other. */
final class MixedUnits
{
    /**
     * @param  list<int|string>  $products
     * @return array<int, true>
     */
    public static function among(array $products, MetricContext $context, DateRange $days): array
    {
        if ($products === [] || $context->companyIds === []) {
            return [];
        }

        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $products)
            ->where('f.order_date', '>=', $days->utcStart())
            ->where('f.order_date', '<', $days->utcEndExclusive())
            ->groupBy('f.product_id')
            ->havingRaw('count(distinct coalesce(f.uom_odoo_id, -1)) > 1')
            ->pluck('f.product_id');

        return array_fill_keys($rows->all(), true);
    }
}
