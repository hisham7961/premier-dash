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
     * @param  array<int, string>  $configuredDays  product id to a lead time the owner entered
     * @return array<int, LeadTime> keyed by product id
     */
    public function read(array $productIds, MetricContext $context, array $configuredDays = []): array
    {
        if ($productIds === [] || ! $context->hasCompanies()) {
            return [];
        }

        $suppliers = $this->lastSupplierOf($productIds, $context);
        $observations = $this->observations($productIds, $context);
        $out = [];

        foreach ($productIds as $productId) {
            $supplier = $suppliers[$productId] ?? null;
            $out[$productId] = $this->decide(
                $productId,
                $supplier,
                $observations,
                $configuredDays[$productId] ?? null,
            );
        }

        return $out;
    }

    /**
     * @param  array{odoo_id: int, name: ?string}|null  $supplier
     * @param  array{byPair: array<string, list<int>>, bySupplier: array<int, list<int>>, ignored: array<int, int>}  $observations
     */
    private function decide(
        int $productId,
        ?array $supplier,
        array $observations,
        ?string $configured,
    ): LeadTime {
        $ignored = $supplier !== null ? ($observations['ignored'][$supplier['odoo_id']] ?? 0) : 0;

        if ($supplier === null) {
            return LeadTime::unknown(
                'This product has never been bought on a confirmed purchase order in the companies '
                    .'in view, so there is no lead time to measure and no supplier to ask. Entering '
                    .'one, or buying it once, would answer it.',
                'لم يُشترَ هذا المنتج قط على طلب شراء مؤكَّد في الشركات المعروضة، فلا مهلة لقياسها '
                    .'ولا مورِّد لسؤاله. ويجيب عنه إدخالُ مهلة أو شراؤه مرة.',
            );
        }

        $pair = $observations['byPair'][$productId.':'.$supplier['odoo_id']] ?? [];

        if (count($pair) >= self::PRODUCT_NEEDS) {
            return LeadTime::from(
                $pair, LeadTime::MEASURED_PRODUCT, $supplier['odoo_id'], $supplier['name'], $ignored,
            );
        }

        $across = $observations['bySupplier'][$supplier['odoo_id']] ?? [];

        // The product's own orders are preferred even below the floor when the supplier's wider
        // history is no larger: reading "across this supplier" when the only orders it covers are
        // this product's would label the same figure as a broader measurement than it is.
        $chosen = count($across) > count($pair) ? $across : $pair;
        $source = $chosen === $pair && $pair !== []
            ? LeadTime::MEASURED_PRODUCT
            : LeadTime::MEASURED_SUPPLIER;

        if ($chosen !== []) {
            return LeadTime::from($chosen, $source, $supplier['odoo_id'], $supplier['name'], $ignored);
        }

        if ($configured !== null) {
            return LeadTime::configured(
                BigDecimal::of($configured), $supplier['odoo_id'], $supplier['name'],
            );
        }

        return LeadTime::unknown(
            'This product has been ordered from '.($supplier['name'] ?? 'its supplier')
                .' and no order has been received in full, so the wait has never finished and '
                .'cannot be measured. A lead time entered for it would be used instead.',
            'طُلب هذا المنتج من '.($supplier['name'] ?? 'مورِّده').' ولم يُستلَم أي طلب بالكامل، '
                .'فالانتظار لم ينتهِ قط وتعذّر قياسه. وستُستخدَم مهلة مُدخَلة له بدلاً من ذلك.',
            $ignored,
        );
    }

    /**
     * The supplier each product was most recently bought from.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{odoo_id: int, name: ?string}>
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
            ->orderBy('f.product_id')
            ->orderByDesc('h.date_order')
            ->orderByDesc('h.id')
            ->get(['f.product_id', 'h.partner_odoo_id', 'h.partner_name']);

        $out = [];

        foreach ($rows as $row) {
            // Ordered newest first, so the first row seen for a product is its latest purchase.
            $out[(int) $row->product_id] ??= [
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
     * @param  list<int>  $productIds
     * @return array{byPair: array<string, list<int>>, bySupplier: array<int, list<int>>, ignored: array<int, int>}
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
            return ['byPair' => [], 'bySupplier' => [], 'ignored' => []];
        }

        $completed = DB::table('purchase_orders as h')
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
            ->groupBy('h.id', 'h.partner_odoo_id', 'h.date_order')
            ->selectRaw(
                'h.id as order_id, h.partner_odoo_id as supplier, '
                    .BusinessTime::localDate('max(s.date_done)').' - '
                    .BusinessTime::localDate('h.date_order').' as days'
            )
            ->get();

        $byOrder = [];
        $bySupplier = [];
        $ignored = [];

        foreach ($completed as $row) {
            $days = (int) $row->days;
            $supplier = (int) $row->supplier;

            if ($days < 0) {
                /*
                 * Received before it was ordered. Not clamped to nought: a negative wait is
                 * evidence that one of the two dates is not what this engine reads it as, and
                 * clamping would fold that into the average as a very fast supplier.
                 */
                $ignored[$supplier] = ($ignored[$supplier] ?? 0) + 1;

                continue;
            }

            $byOrder[(int) $row->order_id] = $days;
            $bySupplier[$supplier][] = $days;
        }

        return [
            'byPair' => $this->pairs($productIds, $byOrder, $context),
            'bySupplier' => $bySupplier,
            'ignored' => $ignored,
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
            ->get(['f.product_id', 'f.purchase_order_id', 'h.partner_odoo_id']);

        $out = [];

        foreach ($rows as $row) {
            $key = (int) $row->product_id.':'.(int) $row->partner_odoo_id;
            $out[$key][] = $byOrder[(int) $row->purchase_order_id];
        }

        return $out;
    }
}
