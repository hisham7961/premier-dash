<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\PurchaseOrder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the business has agreed to buy and has not yet been billed for.
 *
 * V3 §35's "confirmed commitments ... expected purchasing obligations where available". A confirmed
 * purchase order is money the company has agreed to spend: `PurchaseOrder::ELIGIBLE_STATES` is
 * `purchase` and `done`, and the reason is already written down elsewhere in this codebase — *"a
 * figure headed 'committed' that included a cancelled order would be money the company never agreed
 * to spend."* Drafts and cancellations are not commitments.
 *
 * ## The double count this class exists to avoid
 *
 * A purchase order becomes a supplier bill when the goods are received and the invoice arrives. At
 * that moment the obligation is on the payables schedule. Counting the order as well counts the
 * same money twice, and because the two sit on different dates — the order's planned date and the
 * bill's due date — the duplicate appears as two separate outflows rather than as one obviously
 * doubled figure.
 *
 * So only the **unbilled part** is counted, line by line: `price_subtotal × (product_qty −
 * qty_invoiced) / product_qty`. Not the order's state, which is coarse — a part-invoiced order has
 * `invoice_status = 'to invoice'` and some of it already on the payables schedule. Not the order
 * total either: that includes the part already billed. A line fully invoiced contributes nought and
 * a line not invoiced at all contributes its whole subtotal.
 *
 * ## Tax
 *
 * Deliberately the untaxed subtotal, not `price_total`. The tax on a purchase is recoverable where
 * the company is registered and is not where it is not, and this module has no way to tell which
 * from a purchase order line. Understating an outflow would be the imprudent direction, so the
 * omission is reported on the statement rather than silently chosen.
 *
 * ## The date
 *
 * `purchase_order_items.date_planned`, falling back to the order's. That is when Odoo expects the
 * goods — not when the bill falls due, which does not exist yet because the bill does not. The gap
 * between receiving goods and paying for them is the supplier's payment term, which this module
 * does not know for an order that has not been billed. So a commitment is dated earlier than the
 * money actually leaves, which is the prudent direction, and the statement says so.
 *
 * `date_order` is deliberately **not** a third fallback, even though the column is never null. The
 * day an order was agreed is in the past, often months in the past, and falling back to it would
 * push every commitment Odoo has no planned date for into the first bucket — asserting that the
 * money leaves immediately, in a figure indistinguishable from a planned one. It is used as the
 * rate date, where the day the amount was fixed is exactly the right day, and nowhere else. A
 * commitment with no planned date is reported beside the statement instead.
 */
final class CommitmentSchedule
{
    public function __construct(private readonly MoneyAggregator $aggregator) {}

    /**
     * @return array{buckets: array<string, Metric>, beyond: Metric, total: Metric, undated: Metric}
     */
    public function outflows(MetricContext $context, Horizon $horizon): array
    {
        if (! $context->can(Permissions::PURCHASES_VIEW)) {
            $withheld = Metric::unavailable(
                Unavailable::NOT_PERMITTED,
                'Committed purchase orders need the purchases permission, so they are not in this statement.',
                detailAr: 'تحتاج أوامر الشراء المؤكدة إلى صلاحية «عرض المشتريات»، فليست في هذا البيان.',
            );

            return [
                'buckets' => array_fill_keys($horizon->buckets(), $withheld),
                'beyond' => $withheld,
                'total' => $withheld,
                'undated' => $withheld,
            ];
        }

        $planned = 'COALESCE(f.date_planned, h.date_planned)';
        $unbilled = $this->unbilledSql();

        $inWindow = $this->committed($context, $horizon)
            ->whereRaw($horizon->windowSql($planned));

        $buckets = $this->aggregator->sumByKey(
            $inWindow,
            $horizon->bucketSql($planned),
            $unbilled,
            'f.currency_code',
            // The rate for the day the order was agreed, which is the day the amount was fixed.
            // Not the planned date: that is in the future and no rate governs it.
            'h.date_order',
            $context->reportingCurrency,
            'f.company_id',
            'f.odoo_connection_id',
        );

        return [
            'buckets' => $this->onEveryBucket($buckets, $horizon, $context),
            'beyond' => $this->aggregator->sum(
                $this->committed($context, $horizon)->whereRaw('NOT ('.$horizon->windowSql($planned).')'),
                $unbilled,
                'f.currency_code',
                'h.date_order',
                $context->reportingCurrency,
                'f.company_id',
                'f.odoo_connection_id',
            ),
            'total' => $this->aggregator->sum(
                $inWindow,
                $unbilled,
                'f.currency_code',
                'h.date_order',
                $context->reportingCurrency,
                'f.company_id',
                'f.odoo_connection_id',
            ),
            // A commitment Odoo has no planned date for. It cannot be put in a bucket and it is
            // real money, so it is reported beside the statement instead of dropped into one.
            'undated' => $this->aggregator->sum(
                $this->committed($context, $horizon)->whereRaw($planned.' IS NULL'),
                $unbilled,
                'f.currency_code',
                'h.date_order',
                $context->reportingCurrency,
                'f.company_id',
                'f.odoo_connection_id',
            ),
        ];
    }

    /**
     * Confirmed purchase order lines with something still to be billed.
     */
    private function committed(MetricContext $context, Horizon $horizon): Builder
    {
        return DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            // Agreed on or before the as-of date. An order placed after it belongs to a statement
            // asked for later, not to this one.
            ->whereRaw('h.date_order::date <= '.$horizon->asOfLiteral())
            ->where('f.product_qty', '>', 0)
            ->whereRaw('f.qty_invoiced < f.product_qty');
    }

    /**
     * The part of a line's agreed value that has not been billed yet.
     *
     * Pro-rated by quantity rather than taken whole, because a part-invoiced line has part of its
     * money already on the payables schedule. `product_qty > 0` is enforced by the query, so the
     * division is safe.
     */
    private function unbilledSql(): string
    {
        return 'f.price_subtotal * (f.product_qty - f.qty_invoiced) / f.product_qty';
    }

    /**
     * @param  array<array-key, Metric>  $found
     * @return array<string, Metric>
     */
    private function onEveryBucket(array $found, Horizon $horizon, MetricContext $context): array
    {
        $out = [];

        foreach ($horizon->buckets() as $bucket) {
            $out[$bucket] = $found[$bucket] ?? Metric::ok(Money::zero($context->reportingCurrency));
        }

        return $out;
    }
}
