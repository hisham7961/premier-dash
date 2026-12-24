<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\ProductUnit;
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
     * @param  bool  $inUnitOfProduct  tell every position in the unit its product is kept in, for a reader
     *                                 that sets demand and a price beside it, instead of the reference unit
     *                                 of the category where the three readings are in several units
     * @return array<int, array<int, InventoryPosition>> company id, then product id
     */
    public function read(array $productIds, MetricContext $context, bool $inUnitOfProduct = false): array
    {
        if ($productIds === [] || ! $context->hasCompanies()) {
            return [];
        }

        $kept = $inUnitOfProduct ? ProductUnit::of($productIds) : [];
        $names = DB::table('products')
            ->whereIn('id', $productIds)
            ->pluck('name', 'id');

        $counted = array_fill_keys(KeptOnAShelf::among($productIds), true);
        $onHand = $this->onHand($productIds, $context);
        $demand = $this->outstandingDemand($productIds, $context);
        $incoming = $this->incoming($productIds, $context);

        $out = [];

        foreach ($context->companyIds as $companyId) {
            foreach ($productIds as $productId) {
                if (isset($names[$productId]) && ! isset($counted[$productId])) {
                    // Nought on hand is an answer about what is counted. Of a service it would be a reason to buy.
                    $out[$companyId][$productId] = InventoryPosition::unreadable(
                        $productId, $companyId, (string) $names[$productId],
                        'Odoo keeps no stock of this product: it is a service, or goods that are not tracked. There is no quantity on hand to hold sales against.',
                        'لا يحتفظ أودو بمخزون لهذا المنتج: هو خدمة، أو بضاعة لا يُتتبّع مخزونها. فلا كمية متوفرة تُقارن بها المبيعات.',
                    );

                    continue;
                }

                $out[$companyId][$productId] = $this->one(
                    $companyId,
                    $productId,
                    (string) ($names[$productId] ?? '—'),
                    $onHand[$companyId][$productId] ?? [],
                    $demand[$companyId][$productId] ?? [],
                    $incoming[$companyId][$productId] ?? [],
                    $kept[$productId] ?? null,
                );
            }
        }

        return $out;
    }

    /**
     * One product's position in one company, on one scale.
     *
     * ## Which scale, and why it is not this class's decision to make
     *
     * The three readings used to be on two scales at once. On hand was left in the product's own
     * unit while the promise and the arrival were converted to the category's reference, and the
     * single unit label named the reference whichever scale the figures were on. A hundred boxes
     * of ten with four boxes promised read as a free position of sixty — a recommendation to buy
     * stock already on the shelf — and at a unit smaller than the reference it runs the other way
     * and the product stocks out.
     *
     * The scale is {@see UnitBasis}'s decision, taken here exactly as it is taken for every other
     * reader of a quantity: ONE unit across the three readings is reported in that unit's own
     * name with nothing converted, SEVERAL units inside one category are converted with Odoo's own
     * ratio and reported in the reference, and more than one category is refused below.
     *
     * Reaching the same decision matters more than which decision it is. Three surfaces had
     * already made it — the home dashboard's stock tile, the BI engine's `stock_quantity` and
     * `qty_ordered`, which is the demand series this very engine sizes an order against — so a
     * position on a scale of its own would be compared against a demand rate on another, and the
     * owner's own minimum order quantity and order multiple are typed in the unit they buy in.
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
        ?ProductUnit $kept = null,
    ): InventoryPosition {
        $readings = [$onHand, $demand, $incoming];

        $groups = $kept === null ? [] : [$kept->group => true];

        foreach ($readings as $reading) {
            foreach ($reading['groups'] ?? [] as $group) {
                $groups[$group] = true;
            }
        }

        if (count($groups) > 1) {
            /*
             * A promise in kilograms against a shelf counted in pieces. Subtracting one from
             * the other produces a figure in no unit at all, and a reorder built on it would
             * be a confident recommendation to buy a quantity of nothing in particular.
             *
             * Every row's group is now in the set, where `fold()` used to keep one per reading
             * by plain assignment: the last row's group survived and a disagreement INSIDE one
             * term — a single order carrying a line in pieces and a line in kilograms — was
             * erased before this guard could see it, while the quantities were added anyway. It
             * was also not a stable wrong answer, because which row survives is which row
             * Postgres returns last from a GROUP BY with no ORDER BY, so the same data could be
             * answered two ways. `StockoutScanner::movements()` already collected a set for the
             * same question; this is that pattern.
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

        // Counted by identity, not by name: two categories can each call a unit "Unit" and they
        // still do not convert into each other. (They would already have been refused above; the
        // point is that the count is of rows in `units_of_measure`, not of labels.)
        $units = [];

        foreach ($readings as $reading) {
            foreach ($reading['units'] ?? [] as $unitId => $unitName) {
                $units[$unitId] = $unitName;
            }
        }

        if ($kept !== null) {
            $own = $units === [] || array_keys($units) === [$kept->id];
            $figure = static fn (array $reading, string $column): BigDecimal => $own
                ? ($reading[$column]['own'] ?? BigDecimal::zero())
                : $kept->fromReference($reading[$column]['reference'] ?? BigDecimal::zero());
            $unit = $kept->name;
        } else {
            $converted = count($units) > 1;
            $figure = static fn (array $reading, string $column): BigDecimal => $reading[$column][$converted ? 'reference' : 'own']
                ?? BigDecimal::zero();
            $unit = $converted
                ? ($onHand['reference_unit'] ?? $demand['reference_unit'] ?? $incoming['reference_unit'] ?? null)
                : (count($units) === 1 ? (string) reset($units) : null);
        }

        return InventoryPosition::of(
            productId: $productId,
            companyId: $companyId,
            productName: $name,
            onHand: $figure($onHand, 'quantity'),
            reserved: $figure($onHand, 'reserved'),
            odooAvailable: $figure($onHand, 'available'),
            outstandingDemand: $figure($demand, 'quantity'),
            incoming: $figure($incoming, 'quantity'),
            unit: $unit,
            nextIncomingDate: $incoming['next'] ?? null,
        );
    }

    /**
     * What is in an internal location now, with Odoo's own reservation and availability beside it.
     *
     * A quant carries no unit of its own — the unit is the product's — so the product's unit is
     * both what these figures are counted in and the row this reading contributes to the scale
     * decision in {@see one()}. Each figure is read twice: once as it stands, and once converted
     * to the category's reference, so the choice between the two can be made after all three
     * readings are in rather than guessed per query. Reserved and available are converted beside
     * the quantity so the companion figures can never be left on a different scale from it.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function onHand(array $productIds, MetricContext $context): array
    {
        $toReference = 'coalesce('.UnitBasis::toReference('u').', 1)';

        $rows = DB::table('inventory_balances as f')
            ->leftJoin('products as p', 'p.id', '=', 'f.product_id')
            ->leftJoin('units_of_measure as u', 'u.id', '=', 'p.uom_id')
            ->whereNull('f.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            // Physical stock. A quant in a customer or supplier location records goods that have
            // left or have not yet arrived, and both are counted elsewhere in this position.
            ->where('f.location_usage', 'internal')
            ->groupBy('f.company_id', 'f.product_id', 'u.id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, '
                    .'sum(f.quantity) as quantity, '
                    .'sum(f.quantity * '.$toReference.') as quantity_ref, '
                    .'sum(f.reserved_quantity) as reserved, '
                    .'sum(f.reserved_quantity * '.$toReference.') as reserved_ref, '
                    .'sum(f.available_quantity) as available, '
                    .'sum(f.available_quantity * '.$toReference.') as available_ref, '
                    .'u.id as unit_id, u.name as unit_own, '
                    .'coalesce(u.reference_name, u.name) as unit_ref, '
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
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function outstandingDemand(array $productIds, MetricContext $context): array
    {
        $outstanding = 'greatest(f.product_uom_qty - f.qty_delivered, 0)';

        $rows = DB::table('sales_order_items as f')
            ->join('sales_orders as h', 'h.id', '=', 'f.sales_order_id')
            ->leftJoin('products as p', 'p.id', '=', 'f.product_id')
            ->leftJoin('units_of_measure as u', fn ($join) => $join->whereRaw($this->lineOrProductUnit()))
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('h.state', SalesOrder::ELIGIBLE_STATES)
            ->groupBy('f.company_id', 'f.product_id', 'u.id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, '
                    .'sum('.$outstanding.') as quantity, '
                    // Coalesced to 1, and this is not a nicety: `toReference()` is null when the
                    // join found no unit row at all — neither the line's nor the product's — null
                    // multiplies the quantity away, and the line would leave the sum without
                    // appearing anywhere as missing — a promise to a customer silently worth
                    // nothing.
                    .'sum('.$outstanding.' * coalesce('.UnitBasis::toReference('u').', 1)) as quantity_ref, '
                    .'u.id as unit_id, u.name as unit_own, '
                    .'coalesce(u.reference_name, u.name) as unit_ref, '
                    .UnitBasis::group('u').' as grp'
            )
            ->get();

        return $this->fold($rows, ['quantity']);
    }

    /**
     * The unit a document line is counted in: its own, or the product's where it names none.
     *
     * Odoo leaves `uom_id` unset often enough that this is the ordinary case, and what an unset
     * unit means has never been in doubt — it is the product's own. That was implemented as a
     * conversion factor of 1, which is the product's own scale only where the product's unit
     * happens to be its category's reference. For a product stocked in boxes of ten it put the
     * line on the reference scale and the shelf on the box scale, four units apart in the same
     * subtraction. Resolving the unit itself, rather than its factor, puts the whole of
     * {@see UnitBasis} behind the fallback instead of a number.
     */
    private function lineOrProductUnit(): string
    {
        return 'u.id = coalesce(f.uom_id, p.uom_id)';
    }

    /**
     * Ordered from a supplier and not yet received, with the nearest promised date.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function incoming(array $productIds, MetricContext $context): array
    {
        $outstanding = 'greatest(f.product_qty - f.qty_received, 0)';

        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->leftJoin('products as p', 'p.id', '=', 'f.product_id')
            ->leftJoin('units_of_measure as u', fn ($join) => $join->whereRaw($this->lineOrProductUnit()))
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $productIds)
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->groupBy('f.company_id', 'f.product_id', 'u.id', 'u.name', 'u.reference_name', 'u.unit_group', 'u.category_odoo_id')
            ->selectRaw(
                'f.company_id, f.product_id, '
                    .'sum('.$outstanding.') as quantity, '
                    .'sum('.$outstanding.' * coalesce('.UnitBasis::toReference('u').', 1)) as quantity_ref, '
                    .'u.id as unit_id, u.name as unit_own, '
                    .'coalesce(u.reference_name, u.name) as unit_ref, '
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
     * summed; here the rows are added and the units collected, and `one()` refuses a product whose
     * readings disagree about which CATEGORY it is counted in and chooses the scale where they
     * agree. Every figure is carried on both scales — `own`, the unit the rows are recorded in,
     * and `reference`, the same quantity through Odoo's own ratio — because which one is the
     * answer cannot be known until all three readings have been seen.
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
            $out[$company][$id] ??= array_fill_keys($columns, ['own' => BigDecimal::zero(), 'reference' => BigDecimal::zero()])
                + ['units' => [], 'reference_unit' => null, 'groups' => []]
                + ($earliest !== null ? [$earliest => null] : []);

            foreach ($columns as $column) {
                foreach (['own' => $column, 'reference' => $column.'_ref'] as $scale => $field) {
                    $out[$company][$id][$column][$scale] = $out[$company][$id][$column][$scale]->plus(
                        BigDecimal::of((string) ($row->{$field} ?? '0')),
                    );
                }
            }

            /*
             * A row speaks for a unit only where it contributes a quantity.
             *
             * The first column is the one the position is built from — stock on hand, the
             * outstanding part of a promise, the outstanding part of an arrival — and a row
             * contributing nought to it contributes no unit either. An order delivered in full
             * owes nothing, so the unit it was written in says nothing about what the open
             * promises are counted in, and refusing a position over it would be a refusal with
             * no quantity behind it.
             */
            $contributes = ! BigDecimal::of((string) ($row->{$columns[0]} ?? '0'))->isZero()
                || ! BigDecimal::of((string) ($row->{$columns[0].'_ref'} ?? '0'))->isZero();

            if ($row->grp !== null && $contributes) {
                $out[$company][$id]['groups'][(string) $row->grp] = (string) $row->grp;
                $out[$company][$id]['reference_unit'] ??= $row->unit_ref !== null ? (string) $row->unit_ref : null;

                if ($row->unit_id !== null) {
                    $out[$company][$id]['units'][(int) $row->unit_id] = (string) ($row->unit_own ?? $row->unit_ref);
                }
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
