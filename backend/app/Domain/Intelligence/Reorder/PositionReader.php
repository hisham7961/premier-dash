<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\UnitBasis;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Reads the three quantities an inventory position is made of, for a set of products.
 *
 * Three queries rather than one join, deliberately. On hand lives on `inventory_balances`, one
 * row per product per location per lot; the promise lives on `sales_order_items`; the arrival on
 * `purchase_order_items`. Joining them would multiply the rows of each by the rows of the others
 * and the sums would be wrong by whatever the row counts happen to be — the classic fan-out, and
 * the hardest kind of wrong to see, because every figure stays plausible.
 *
 * All three group by company as well as by product, so each company in view gets its own position
 * out of one pass over each table. A company with no record of a product gets a position of nought
 * rather than no entry: nothing on hand, nothing promised and nothing coming is an answer, and it
 * is a different answer from "this product is not in your scope".
 */
final class PositionReader
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, array<int, InventoryPosition>> company id, then product id
     */
    public function read(array $productIds, MetricContext $context): array
    {
        if ($productIds === [] || ! $context->hasCompanies()) {
            return [];
        }

        $names = DB::table('products')
            ->whereIn('id', $productIds)
            ->pluck('name', 'id');

        $onHand = $this->onHand($productIds, $context);
        $demand = $this->outstandingDemand($productIds, $context);
        $incoming = $this->incoming($productIds, $context);

        $out = [];

        foreach ($context->companyIds as $companyId) {
            foreach ($productIds as $productId) {
                $out[$companyId][$productId] = $this->one(
                    $companyId,
                    $productId,
                    (string) ($names[$productId] ?? '—'),
                    $onHand[$companyId][$productId] ?? [],
                    $demand[$companyId][$productId] ?? [],
                    $incoming[$companyId][$productId] ?? [],
                );
            }
        }

        return $out;
    }

    /**
     * One product's position in one company.
     *
     * @param  array<string, mixed>  $onHand
     * @param  array<string, mixed>  $demand
     * @param  array<string, mixed>  $incoming
     */
    private function one(
        int $companyId,
        int $productId,
        string $name,
        array $onHand,
        array $demand,
        array $incoming,
    ): InventoryPosition {
        $units = array_filter([
            $onHand['group'] ?? null,
            $demand['group'] ?? null,
            $incoming['group'] ?? null,
        ]);

        if (count(array_unique($units)) > 1) {
            /*
             * A promise in kilograms against a shelf counted in pieces. Subtracting one from
             * the other produces a figure in no unit at all, and a reorder built on it would
             * be a confident recommendation to buy a quantity of nothing in particular.
             */
            return InventoryPosition::unreadable(
                $productId,
                $companyId,
                $name,
                'The stock, the open orders and the incoming purchases for this product are '
                    .'written in units that do not convert into one another, so they cannot be '
                    .'added or subtracted. A position needs one unit.',
                'المخزون والطلبات المفتوحة والمشتريات الواردة لهذا المنتج مكتوبة بوحدات لا '
                    .'تتحوّل إحداها إلى الأخرى، فلا يمكن جمعها ولا طرحها. والمركز يحتاج وحدة واحدة.',
            );
        }

        return InventoryPosition::of(
            productId: $productId,
            companyId: $companyId,
            productName: $name,
            onHand: $onHand['quantity'] ?? BigDecimal::zero(),
            reserved: $onHand['reserved'] ?? BigDecimal::zero(),
            odooAvailable: $onHand['available'] ?? BigDecimal::zero(),
            outstandingDemand: $demand['quantity'] ?? BigDecimal::zero(),
            incoming: $incoming['quantity'] ?? BigDecimal::zero(),
            unit: $onHand['unit'] ?? $demand['unit'] ?? $incoming['unit'] ?? null,
            nextIncomingDate: $incoming['next'] ?? null,
        );
    }

    /**
     * What is in an internal location now, with Odoo's own reservation and availability beside it.
     *
     * A quant is counted in the product's own unit, so there is nothing to convert here; the unit
     * is read off the product so the three readings can be checked against each other.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{quantity: BigDecimal, reserved: BigDecimal, available: BigDecimal, unit: ?string, group: ?string}>
     */
    private function onHand(array $productIds, MetricContext $context): array
    {
        $rows = DB::table('inventory_balances as f')
            ->leftJoin('products as p', 'p.id', '=', 'f.product_id')
            ->leftJoin('units_of_measure as u', 'u.id', '=', 'p.uom_id')
            ->whereNull('f.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            // Physical stock. A quant in a customer or supplier location records goods that have
            // left or have not yet arrived, and both are counted elsewhere in this position.
            ->where('f.location_usage', 'internal')
            ->groupBy('f.company_id', 'f.product_id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, sum(f.quantity) as quantity, '
                    .'sum(f.reserved_quantity) as reserved, sum(f.available_quantity) as available, '
                    .'coalesce(u.reference_name, u.name) as unit, '
                    .UnitBasis::group('u').' as grp'
            )
            ->get();

        return $this->fold($rows, ['quantity', 'reserved', 'available']);
    }

    /**
     * Promised to a customer and not yet delivered.
     *
     * `max(0, ordered − delivered)` line by line rather than on the total, because an
     * over-delivered line would otherwise contribute a negative demand and lift the position of a
     * product that is genuinely short. What was delivered beyond the order is already off the
     * shelf and counted in the on-hand figure; it is not a quantity owed back.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{quantity: BigDecimal, unit: ?string, group: ?string}>
     */
    private function outstandingDemand(array $productIds, MetricContext $context): array
    {
        $rows = DB::table('sales_order_items as f')
            ->join('sales_orders as h', 'h.id', '=', 'f.sales_order_id')
            ->leftJoin('units_of_measure as u', 'u.id', '=', 'f.uom_id')
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('h.state', SalesOrder::ELIGIBLE_STATES)
            ->groupBy('f.company_id', 'f.product_id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, '
                    // Coalesced to 1, and this is not a nicety: `toReference()` is null when the
                    // join found no unit row, null multiplies the quantity away, and the line
                    // would leave the sum without appearing anywhere as missing — a promise to a
                    // customer silently worth nothing. Odoo leaves the unit unset often enough
                    // that this is the ordinary case, and an unset unit means the product's own.
                    .'sum(greatest(f.product_uom_qty - f.qty_delivered, 0) * '
                    .'coalesce('.UnitBasis::toReference('u').', 1)) as quantity, '
                    .'coalesce(u.reference_name, u.name) as unit, '
                    .UnitBasis::group('u').' as grp'
            )
            ->get();

        return $this->fold($rows, ['quantity']);
    }

    /**
     * Ordered from a supplier and not yet received, with the nearest promised date.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{quantity: BigDecimal, unit: ?string, group: ?string, next: ?string}>
     */
    private function incoming(array $productIds, MetricContext $context): array
    {
        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->leftJoin('units_of_measure as u', 'u.id', '=', 'f.uom_id')
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->groupBy('f.company_id', 'f.product_id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, '
                    .'sum(greatest(f.product_qty - f.qty_received, 0) * '
                    .'coalesce('.UnitBasis::toReference('u').', 1)) as quantity, '
                    .'coalesce(u.reference_name, u.name) as unit, '
                    .UnitBasis::group('u').' as grp, '
                    // The nearest date anything is still expected on. A line already received in
                    // full has no date to give, so the filter is on the outstanding quantity and
                    // not on the line.
                    .'min(case when f.product_qty > f.qty_received '
                    .'then coalesce(f.date_planned, h.date_planned) end) as next'
            )
            ->get();

        return $this->fold($rows, ['quantity'], 'next');
    }

    /**
     * Collapse the per-unit rows one product at a time.
     *
     * The group-by carries the unit so that a product written in two units is visible rather than
     * summed; here the rows are added and the unit groups collected, and `read()` refuses a
     * product whose three readings disagree about which unit it is counted in.
     *
     * @param  iterable<object>  $rows
     * @param  list<string>  $columns
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function fold(iterable $rows, array $columns, ?string $earliest = null): array
    {
        $out = [];

        foreach ($rows as $row) {
            $company = (int) $row->company_id;
            $id = (int) $row->product_id;
            $out[$company][$id] ??= array_fill_keys($columns, BigDecimal::zero())
                + ['unit' => null, 'group' => null]
                + ($earliest !== null ? [$earliest => null] : []);

            foreach ($columns as $column) {
                $out[$company][$id][$column] = $out[$company][$id][$column]->plus(
                    BigDecimal::of((string) ($row->{$column} ?? '0')),
                );
            }

            if ($row->grp !== null) {
                $out[$company][$id]['group'] = (string) $row->grp;
                $out[$company][$id]['unit'] ??= $row->unit !== null ? (string) $row->unit : null;
            }

            if ($earliest !== null && $row->{$earliest} !== null) {
                $value = substr((string) $row->{$earliest}, 0, 10);
                $out[$company][$id][$earliest] = $out[$company][$id][$earliest] === null
                    ? $value
                    : min($out[$company][$id][$earliest], $value);
            }
        }

        return $out;
    }
}
