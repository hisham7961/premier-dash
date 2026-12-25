<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\PurchaseOrder;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Measures lead time from the purchase history this mirror already holds.
 *
 * Odoo keeps a supplier's own quoted lead time on `product.supplierinfo.delay`, which this mirror
 * does not hold — and which is in any case what the supplier says rather than what the supplier
 * does. What the mirror does hold is every purchase order and every receipt against it, which is
 * the same question answered by the evidence.
 *
 * ## Which supplier
 *
 * The one this product was most recently bought from. Named as that and not as "the preferred
 * supplier", because a preference is a field on `product.supplierinfo` and this mirror cannot see
 * it: calling a recency a preference would put a claim on the screen that no record supports.
 *
 * ## Which measurement
 *
 * Orders of this product from that supplier, where there are enough; failing that, that
 * supplier's orders of anything. The second is a real fallback rather than a worse one — a
 * wholesaler who takes nine days takes nine days — and it is labelled, so a reader can see which
 * question was answered.
 */
final class LeadTimeReader
{
    /** Below this, the product's own orders are too few and the supplier's whole history is read. */
    public const PRODUCT_NEEDS = 3;

    /**
     * @param  list<int>  $productIds
     * @param  array<int, array<int, string>>  $configuredDays  company id, then product id, to a lead time the owner entered
     * @param  array<int, array<int, string>>  $configuredBySupplier  company id, then `partners.id`, to the same
     * @return array<int, array<int, LeadTime>> company id, then product id
     */
    public function read(
        array $productIds,
        MetricContext $context,
        array $configuredDays = [],
        array $configuredBySupplier = [],
    ): array {
        if ($productIds === [] || ! $context->hasCompanies()) {
            return [];
        }

        $suppliers = $this->lastSupplierOf($productIds, $context);
        $observations = $this->observations($productIds, $context);
        $out = [];

        foreach ($context->companyIds as $companyId) {
            foreach ($productIds as $productId) {
                $supplier = $suppliers[$companyId][$productId] ?? null;
                $partnerId = $supplier['id'] ?? null;

                $out[$companyId][$productId] = $this->decide(
                    $companyId,
                    $productId,
                    $supplier,
                    $observations,
                    $configuredDays[$companyId][$productId]
                        ?? ($partnerId === null ? null : ($configuredBySupplier[$companyId][$partnerId] ?? null)),
                );
            }
        }

        return $out;
    }

    /**
     * @param  array{id: ?int, odoo_id: int, name: ?string}|null  $supplier
     * @param  array{byPair: array<string, list<int>>, bySupplier: array<int, array<int, list<int>>>, ignored: array<int, array<int, int>>, partlyReceived: array<int, array<int, int>>}  $observations
     */
    private function decide(
        int $companyId,
        int $productId,
        ?array $supplier,
        array $observations,
        ?string $configured,
    ): LeadTime {
        $ignored = $supplier !== null
            ? ($observations['ignored'][$companyId][$supplier['odoo_id']] ?? 0)
            : 0;

        $partly = $supplier !== null
            ? ($observations['partlyReceived'][$companyId][$supplier['odoo_id']] ?? 0)
            : 0;

        if ($supplier === null) {
            return self::neverBought($configured);
        }

        $pair = $observations['byPair'][$companyId.':'.$productId.':'.$supplier['odoo_id']] ?? [];

        if (count($pair) >= self::PRODUCT_NEEDS) {
            return LeadTime::from(
                $pair, LeadTime::MEASURED_PRODUCT, $supplier['odoo_id'], $supplier['name'],
                $ignored, $supplier['id'], $partly,
            );
        }

        $across = $observations['bySupplier'][$companyId][$supplier['odoo_id']] ?? [];

        // The product's own orders are preferred even below the floor when the supplier's wider
        // history is no larger: reading "across this supplier" when the only orders it covers are
        // this product's would label the same figure as a broader measurement than it is.
        $chosen = count($across) > count($pair) ? $across : $pair;
        $source = $chosen === $pair && $pair !== []
            ? LeadTime::MEASURED_PRODUCT
            : LeadTime::MEASURED_SUPPLIER;

        if ($chosen !== []) {
            return LeadTime::from(
                $chosen, $source, $supplier['odoo_id'], $supplier['name'], $ignored,
                $supplier['id'], $partly,
            );
        }

        if ($configured !== null) {
            return LeadTime::configured(
                BigDecimal::of($configured), $supplier['odoo_id'], $supplier['name'], $supplier['id'],
            );
        }

        $name = $supplier['name'] ?? 'its supplier';
        $nameAr = $supplier['name'] ?? 'مورِّده';

        // Two different refusals, because they are two different facts and the reader acts on
        // them differently. An order whose receipts have not completed at all is a wait that has
        // not begun to finish; an order whose receipts HAVE completed but whose quantity has not
        // arrived is a wait that is still running behind a backorder. The sentence says whichever
        // of the two this is, rather than the one claim the test above cannot support.
        if ($partly > 0) {
            return LeadTime::unknown(
                'This product has been ordered from '.$name.' and the goods on '
                    .($partly === 1 ? 'that order have' : 'all '.$partly.' of those orders have')
                    .' not yet arrived in full, so no wait has finished and none can be measured. '
                    .'A lead time entered for it would be used instead.',
                'طُلب هذا المنتج من '.$nameAr.' ولم تصل بضاعة '
                    .($partly === 1 ? 'ذلك الطلب' : 'أيٍّ من طلباته الـ'.$partly)
                    .' بالكامل بعد، فلم ينتهِ أي انتظار وتعذّر قياسه. وستُستخدَم مهلة مُدخَلة له '
                    .'بدلاً من ذلك.',
                $ignored,
                $partly,
            );
        }

        return LeadTime::unknown(
            'This product has been ordered from '.$name
                .' and no receipt has completed, so the wait has never finished and cannot be '
                .'measured. A lead time entered for it would be used instead.',
            'طُلب هذا المنتج من '.$nameAr.' ولم يكتمل أي استلام، '
                .'فالانتظار لم ينتهِ قط وتعذّر قياسه. وستُستخدَم مهلة مُدخَلة له بدلاً من ذلك.',
            $ignored,
            $partly,
        );
    }

    /** Bought for the first time, it has no order to measure, and a wait somebody entered is all there is to go by. */
    private static function neverBought(?string $configured): LeadTime
    {
        return $configured !== null
            ? LeadTime::configured(BigDecimal::of($configured), supplierOdooId: null, supplierName: null)
            : LeadTime::unknown(
                'This product has never been bought on a confirmed purchase order in this company, '
                    .'so there is no lead time to measure and no supplier to ask. Another company '
                    .'in view may buy it; this one has not. Entering a wait, or buying it once, '
                    .'would answer it.',
                'لم يُشترَ هذا المنتج قط على طلب شراء مؤكَّد في هذه الشركة، فلا مهلة لقياسها ولا '
                    .'مورِّد لسؤاله. وقد تشتريه شركة أخرى معروضة، أما هذه فلا. ويجيب عنه إدخالُ '
                    .'مهلة أو شراؤه مرة.',
            );
    }

    /**
     * The supplier each product was most recently bought from, in each company.
     *
     * `partner_id` travels with the Odoo id because it is the unambiguous identity: an Odoo partner
     * id is unique within one connection and not across them, so a supplier-scoped setting has to
     * key on the local row. It is nullable in the mirror, hence nullable here.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<int, array{id: ?int, odoo_id: int, name: ?string}>>
     */
    private function lastSupplierOf(array $productIds, MetricContext $context): array
    {
        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->whereNotNull('h.partner_odoo_id')
            ->orderBy('f.company_id')
            ->orderBy('f.product_id')
            ->orderByDesc('h.date_order')
            ->orderByDesc('h.id')
            ->get(['f.company_id', 'f.product_id', 'h.partner_id', 'h.partner_odoo_id', 'h.partner_name']);

        $out = [];

        foreach ($rows as $row) {
            // Ordered newest first, so the first row seen for a product in a company is that
            // company's latest purchase of it.
            $out[(int) $row->company_id][(int) $row->product_id] ??= [
                'id' => $row->partner_id === null ? null : (int) $row->partner_id,
                'odoo_id' => (int) $row->partner_odoo_id,
                'name' => $row->partner_name !== null ? (string) $row->partner_name : null,
            ];
        }

        return $out;
    }

    /**
     * Every completed wait, as whole days, keyed both ways.
     *
     * One row per purchase order, taking the **last** of its receipts: a reorder asks for a
     * quantity and needs all of it, so a supplier who ships a tenth in two days and the rest in
     * forty waited forty. `max(date_done)` over the receipts of the order does that in one pass.
     *
     * An order with no completed receipt contributes nothing — the wait has not finished, and
     * reading it as finished today would measure the calendar rather than the supplier.
     *
     * Neither does an order whose quantity has not all arrived. Odoo raises a backorder picking
     * on every partial validation, so a part-received order ordinarily HAS a done receipt: taking
     * completeness from the existence of one reads a ten-unit order with one unit in the warehouse
     * as a finished two-day wait, and with three such orders publishes a two-day lead time with no
     * deviation over three waits that are still running. The measured set is therefore the orders
     * whose received quantity has reached the quantity ordered, and the rest are set aside and
     * counted so the figure can say what it left out.
     *
     * @param  list<int>  $productIds
     * @return array{byPair: array<string, list<int>>, bySupplier: array<int, array<int, list<int>>>, ignored: array<int, array<int, int>>, partlyReceived: array<int, array<int, int>>}
     */
    private function observations(array $productIds, MetricContext $context): array
    {
        /*
         * Two queries rather than one, because the pair figures and the supplier-wide figures ask
         * different questions of the same table: the first is restricted to orders carrying one of
         * these products and the second is not. Measured on the suppliers of a product list, the
         * second is the one that makes the fallback worth having at all.
         */
        $suppliers = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereNull('purchase_order_items.removed_at')
            ->whereIn('purchase_order_items.company_id', $context->companyIds)
            ->whereIn('purchase_order_items.product_id', $productIds)
            ->whereIn('purchase_orders.state', PurchaseOrder::ELIGIBLE_STATES)
            ->distinct()
            ->pluck('purchase_orders.partner_odoo_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($suppliers === []) {
            return ['byPair' => [], 'bySupplier' => [], 'ignored' => [], 'partlyReceived' => []];
        }

        // One row per order: what it asked for and what has arrived. Aggregated in a subquery
        // rather than joined line by line, because the receipts are joined below and a line-level
        // join would multiply the quantities by the number of receipts.
        $lines = DB::table('purchase_order_items')
            ->whereNull('removed_at')
            ->groupBy('purchase_order_id')
            ->selectRaw('purchase_order_id, SUM(product_qty) as ordered_qty, SUM(qty_received) as received_qty');

        $completed = DB::table('purchase_orders as h')
            ->leftJoinSub($lines, 'lines', 'lines.purchase_order_id', '=', 'h.id')
            ->join('shipments as s', function ($join): void {
                $join->on('s.purchase_order_odoo_id', '=', 'h.odoo_id')
                    ->on('s.company_id', '=', 'h.company_id')
                    // Both halves of the key, because `odoo_id` is unique per connection and not
                    // across them: two Odoo accounts can each hold a purchase order 41.
                    ->on('s.odoo_connection_id', '=', 'h.odoo_connection_id');
            })
            ->whereNull('h.removed_at')
            ->whereNull('s.removed_at')
            ->whereIn('h.company_id', $context->companyIds)
            ->whereIn('h.partner_odoo_id', $suppliers)
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->where('s.picking_type_code', 'incoming')
            ->where('s.state', 'done')
            ->whereNotNull('s.date_done')
            ->groupBy('h.id', 'h.company_id', 'h.partner_odoo_id', 'h.date_order', 'lines.ordered_qty', 'lines.received_qty')
            ->selectRaw(
                'h.id as order_id, h.company_id, h.partner_odoo_id as supplier, '
                    .'lines.ordered_qty, lines.received_qty, '
                    .BusinessTime::localDate('max(s.date_done)').' - '
                    .BusinessTime::localDate('h.date_order').' as days'
            )
            ->get();

        $byOrder = [];
        $bySupplier = [];
        $ignored = [];
        $partly = [];

        foreach ($completed as $row) {
            $days = (int) $row->days;
            $supplier = (int) $row->supplier;
            $company = (int) $row->company_id;

            $ordered = $row->ordered_qty === null ? null : BigDecimal::of($row->ordered_qty);
            $received = $row->received_qty === null
                ? BigDecimal::zero()
                : BigDecimal::of($row->received_qty);

            /*
             * Complete when the quantity received has reached the quantity ordered. An order whose
             * lines this mirror does not hold has no quantity to compare, and is set aside on the
             * same ground rather than measured on an assumption: the direction that withholds a
             * figure is the safe one, since everything downstream multiplies this by a demand rate.
             */
            if ($ordered === null || $ordered->isLessThanOrEqualTo(0) || $received->isLessThan($ordered)) {
                $partly[$company][$supplier] = ($partly[$company][$supplier] ?? 0) + 1;

                continue;
            }

            if ($days < 0) {
                /*
                 * Received before it was ordered. Not clamped to nought: a negative wait is
                 * evidence that one of the two dates is not what this engine reads it as, and
                 * clamping would fold that into the average as a very fast supplier.
                 */
                $ignored[$company][$supplier] = ($ignored[$company][$supplier] ?? 0) + 1;

                continue;
            }

            $byOrder[(int) $row->order_id] = $days;
            $bySupplier[$company][$supplier][] = $days;
        }

        return [
            'byPair' => $this->pairs($productIds, $byOrder, $context),
            'bySupplier' => $bySupplier,
            'ignored' => $ignored,
            'partlyReceived' => $partly,
        ];
    }

    /**
     * The same waits, attributed to the products the orders carried.
     *
     * An order of five products gives all five the same wait, which is right: the delivery is the
     * delivery. It also means a product's observation count is a count of orders and not of lines.
     *
     * @param  list<int>  $productIds
     * @param  array<int, int>  $byOrder
     * @return array<string, list<int>>
     */
    private function pairs(array $productIds, array $byOrder, MetricContext $context): array
    {
        if ($byOrder === []) {
            return [];
        }

        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereNull('f.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('f.purchase_order_id', array_keys($byOrder))
            ->distinct()
            ->get(['f.company_id', 'f.product_id', 'f.purchase_order_id', 'h.partner_odoo_id']);

        $out = [];

        foreach ($rows as $row) {
            $key = (int) $row->company_id.':'.(int) $row->product_id.':'.(int) $row->partner_odoo_id;
            $out[$key][] = $byOrder[(int) $row->purchase_order_id];
        }

        return $out;
    }
}
