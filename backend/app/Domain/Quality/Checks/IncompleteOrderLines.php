<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Models\SalesOrder;

/**
 * Confirmed sales orders whose lines do not add up to the order.
 *
 * Only confirmed and done orders are compared — the same states every sales figure in this platform
 * counts. A quotation is a proposal, not a document with an obligation behind it, and its lines are
 * nobody's data quality problem.
 */
final class IncompleteOrderLines extends IncompleteLines
{
    public function key(): string
    {
        return 'incomplete_order_lines';
    }

    public function dataset(): string
    {
        return 'sales order lines';
    }

    public function affectedMetrics(): array
    {
        return ['revenue_by_product', 'quantity_sold', 'gross_margin', 'average_selling_price'];
    }

    protected function label(): string
    {
        return 'Incomplete order lines';
    }

    protected function labelAr(): string
    {
        return 'سطور طلبات ناقصة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the sales order lines step. If the gap persists, the order is older '
                .'than the imported line history: extend the backfill to the order date shown. '
                .'Nothing needs correcting in Odoo — the source is right and the mirror is short.',
            'ar' => 'أعد تشغيل خطوة سطور طلبات البيع. وإن بقي الفرق، فالطلب أقدم من تاريخ السطور '
                .'المستورد: مدِّد الاستيراد الرجعي إلى تاريخ الطلب المعروض. ولا شيء يحتاج تصحيحاً في '
                .'أودو — فالمصدر صحيح والمرآة ناقصة.',
        ];
    }

    protected function documentTable(): string
    {
        return 'sales_orders';
    }

    protected function lineTable(): string
    {
        return 'sales_order_items';
    }

    protected function lineKey(): string
    {
        return 'sales_order_id';
    }

    protected function totalColumn(): string
    {
        return 'amount_untaxed';
    }

    protected function noun(): string
    {
        return 'sales order';
    }

    protected function nounAr(): string
    {
        return 'طلب بيع';
    }

    protected function states(): array
    {
        return SalesOrder::ELIGIBLE_STATES;
    }

    protected function stateColumn(): string
    {
        return 'state';
    }

    protected function dateColumn(): string
    {
        return 'date_order';
    }
}
