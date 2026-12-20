<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Inventory;

use App\Domain\Analytics\Support\UnitBasis;
use App\Models\InventoryBalance;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Where one item's stock actually sits, and what it adds up to.
 *
 * The stock list has always been a list of *quants*: one row per product, location and lot, each
 * carrying a single figure. That answers "what is on this shelf" and not the question an owner
 * asks, which is "I have this item — where is it, and how much is left in each place". Reading the
 * second off the first means scrolling a paginated list and adding up by eye, and a page boundary
 * in the middle of a product makes even that wrong.
 *
 * So this reads the same table at the grain the question is asked at: the item, with its places
 * beneath it.
 *
 * ## Two queries, whatever the page holds
 *
 * The obvious shape — list the products, then ask each one where its stock is — is a query per
 * row, and at 25 rows a page that is 26 round trips against the largest table in the mirror.
 * Instead:
 *
 *  1. `items()` groups `inventory_balances` by (company, product) and paginates THAT. One query
 *     (two with the paginator's count), whose cost does not depend on how many warehouses the
 *     business has.
 *  2. `placesFor()` takes the (company, product) pairs the page actually returned and groups the
 *     same table by (company, product, warehouse, location) for exactly those pairs. One query,
 *     bounded by the page size rather than by the catalogue.
 *
 * The second result is folded into a warehouse level and a location level in PHP, which is a pass
 * over the rows already fetched and not a second visit to the database. The fold adds with
 * {@see BigDecimal}: `quantity` is `numeric(20,6)` and a warehouse total that is a float is a
 * warehouse total that does not match the item total it is supposed to decompose.
 *
 * ## Stock the mirror cannot place is its own row, never nobody's
 *
 * A quant's warehouse is resolved from the quant's own `warehouse_id` or, failing that, from the
 * location it sits in. Neither resolves when a lane has not caught up, or when the location
 * genuinely belongs to no warehouse tree — a scrap bench, an inspection table, a van.
 * `Quality\Checks\MissingWarehouseMappings` names that state and the harm it does: the stock is
 * counted in the company total and missing from every per-warehouse figure, "the quiet kind of
 * wrong: both screens look finished and they disagree".
 *
 * This query refuses to repeat that. Unplaced stock comes back as a place whose `warehouse` is
 * null, so the parts always add to the whole, and the client says "not placed in a warehouse"
 * rather than dropping it or — worse — showing a warehouse with a zero against it.
 *
 * ## What it does NOT do
 *
 * It does not invent a row for a warehouse that holds none of the item. A warehouse absent from
 * an item's places is a warehouse the mirror has no quant for, which is not the same claim as
 * "zero on the shelf": Odoo writes no `stock.quant` for a product that has never been in a
 * location, and it deletes the quant when the last unit leaves. Printing 0 against every other
 * branch would be presenting missing data as a figure. `meta.warehouses_in_scope` says how many
 * warehouses the reader has, so the client can say "3 of 7 named" without this query pretending
 * to know what the other four hold.
 */
final class StockByItemQuery
{
    /**
     * Sortable columns, public name => the expression the page is ordered by.
     *
     * The three quantity entries name the select alias rather than the aggregate again.
     * PostgreSQL resolves an `ORDER BY` against the output column list, and repeating
     * `SUM(...)` here would be two places to change the definition of one figure.
     */
    public const SORTABLE = [
        'quantity' => 'on_hand',
        'available' => 'free_to_use',
        'reserved' => 'reserved',
        'places' => 'place_count',
        'product' => 'product_name',
        'sku' => 'product_sku',
    ];

    /**
     * One page of items, each with its total across every place it is held in.
     *
     * @param  list<int>  $companyIds  the resolved company scope; never the request's own list
     * @param  bool  $withValuation  whether this reader may be told what the stock is worth
     */
    public function items(
        array $companyIds,
        int $perPage,
        string $sort = 'quantity',
        string $direction = 'desc',
        ?int $companyId = null,
        ?int $warehouseId = null,
        ?string $search = null,
        bool $inStockOnly = true,
        bool $withValuation = false,
    ): LengthAwarePaginator {
        $column = self::SORTABLE[$sort] ?? self::SORTABLE['quantity'];
        $direction = mb_strtolower($direction) === 'asc' ? 'asc' : 'desc';

        $query = $this->scoped($companyIds)
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->leftJoin('units_of_measure as item_uom', 'item_uom.id', '=', 'products.uom_id')
            ->when($companyId !== null, fn ($q) => $q->where('inventory_balances.company_id', $companyId))
            /*
             * A warehouse filter narrows which ITEMS are listed, not what their totals cover.
             *
             * A reader filtering to the cold room is asking "what is in the cold room", and the
             * item's own total is then the total of what is in the cold room — anything else
             * would be a figure whose parts, as shown beneath it, do not add to it. `placesFor()`
             * takes the same filter for the same reason, and `meta.warehouse_id` names it so a
             * total read out of context cannot be mistaken for the item's whole position.
             */
            ->when($warehouseId !== null, fn ($q) => $q->where('inventory_balances.warehouse_id', $warehouseId))
            /*
             * Filtered after the sum, not before it. `where quantity > 0` per quant would keep an
             * item whose branches cancel out — 40 in one store and −40 of a correction in another
             * — and show it with a total of nought, and would drop a negative row from an item
             * that is genuinely in stock, so the places beneath the total would no longer add to
             * it. The condition is the same arithmetic as the column it filters, written once.
             */
            ->when($inStockOnly, fn ($q) => $q->havingRaw('sum(inventory_balances.quantity) > 0'))
            ->when($search !== null && $search !== '', function ($q) use ($search): void {
                $term = '%'.trim($search).'%';
                $q->where(fn ($inner) => $inner
                    ->where('products.name', 'ilike', $term)
                    ->orWhere('products.default_code', 'ilike', $term));
            })
            ->groupBy('inventory_balances.company_id', 'inventory_balances.product_id')
            ->selectRaw(implode(', ', array_filter([
                'inventory_balances.company_id',
                'inventory_balances.product_id',
                // Grouped by product id, so every row in a group carries the same product: max()
                // is how PostgreSQL is told that, not an aggregation over differing values.
                'max(products.name) as product_name',
                'max(products.default_code) as product_sku',
                /*
                 * The unit, which is the half of "الكمية المتوفرة شو هي؟" that a figure alone
                 * cannot answer. Safe to name at this grain and only at this grain: Odoo records
                 * one default unit per product, so summing a single product's quants adds pieces
                 * to pieces. {@see UnitBasis} is what refuses the same sum across products, and
                 * nothing here second-guesses it — the item list never totals its column.
                 */
                'max(coalesce(item_uom.name, products.uom_name)) as unit_name',
                'sum(inventory_balances.quantity) as on_hand',
                'sum(inventory_balances.reserved_quantity) as reserved',
                'sum(inventory_balances.available_quantity) as free_to_use',
                /*
                 * How many storage records the item has, and how many of them the mirror could
                 * not place in a warehouse. Both are plain counts.
                 *
                 * `count(distinct warehouse_id)` and `count(distinct inventory_lot_id)` were here
                 * too and have been removed, because they were not free and nothing read them. A
                 * DISTINCT aggregate cannot be computed by a hash, so PostgreSQL switched the
                 * whole statement from a `HashAggregate` to a `GroupAggregate` over a full sort
                 * of every physical quant — which spilled to disk at 80,000 rows (an external
                 * merge of about 5 MB) and would spill further as the mirror grows. Both figures
                 * are derivable from `places` below, which every client already receives, so the
                 * cost bought a duplicate.
                 */
                'count(*) as place_count',
                'count(*) filter (where inventory_balances.warehouse_id is null) as unplaced_rows',
                'max(inventory_balances.inventory_date) as counted_at',
                $withValuation ? 'sum(inventory_balances.value) as stock_value' : null,
                // A value this reader may see is still only a figure where every quant behind it
                // was priced in one currency and every quant was priced at all. Both counts
                // travel with the sum so the controller can withhold it rather than publish a
                // total that is short by the rows Odoo did not price.
                $withValuation ? 'count(distinct inventory_balances.currency_code) as value_currencies' : null,
                $withValuation ? 'max(inventory_balances.currency_code) as value_currency' : null,
                $withValuation ? 'count(*) filter (where inventory_balances.value is null) as unvalued_rows' : null,
                // The account the quants were read from, which is what a currency's precision is
                // published by: `CurrencyPrecision` is namespaced per connection because two
                // Odoo databases can disagree about how many places a currency takes. One group
                // is one company, and a company belongs to one account, so max() is identity.
                $withValuation ? 'max(inventory_balances.odoo_connection_id) as odoo_connection_id' : null,
            ])))
            ->orderBy($column, $direction)
            /*
             * The group key itself as the tiebreaker, both halves of it.
             *
             * `ListQuery` takes one tiebreaker column and `inventory_balances.id` is not in this
             * query's output at all — the row IS a group of ids. Two items with the same total
             * and no stable order swap places between page one and page two, so one is served
             * twice and another never appears.
             */
            ->orderBy('inventory_balances.company_id')
            ->orderBy('inventory_balances.product_id');

        return $query->paginate(perPage: $perPage)->withQueryString();
    }

    /**
     * Where each of those items is held, as warehouses with their locations beneath them.
     *
     * @param  list<array{int, int}>  $pairs  the (company, product) pairs on the page
     * @param  list<int>  $companyIds  the same resolved scope the page was read under
     * @return array<string, list<array<string, mixed>>> keyed `companyId:productId`
     */
    public function placesFor(array $pairs, array $companyIds, ?int $warehouseId = null): array
    {
        if ($pairs === []) {
            return [];
        }

        /*
         * A row-value IN over the exact pairs, rather than `product_id IN (…) AND company_id IN
         * (…)`. The looser pair of conditions would also read the OTHER companies' holdings of
         * every product on the page — rows this reader may see, so not a leak, but rows that
         * would then have to be thrown away in PHP, and a filter that over-fetches by the number
         * of companies in scope is a filter that gets slower the more the owner connects.
         *
         * The tuple form matches `inventory_balances (company_id, product_id)`, which is indexed.
         */
        $tuples = implode(', ', array_fill(0, count($pairs), '(?, ?)'));
        $bindings = [];

        foreach ($pairs as [$company, $product]) {
            $bindings[] = $company;
            $bindings[] = $product;
        }

        $rows = $this->scoped($companyIds)
            ->leftJoin('warehouses', 'warehouses.id', '=', 'inventory_balances.warehouse_id')
            ->leftJoin('inventory_locations', 'inventory_locations.id', '=', 'inventory_balances.inventory_location_id')
            ->whereRaw('(inventory_balances.company_id, inventory_balances.product_id) in ('.$tuples.')', $bindings)
            ->when($warehouseId !== null, fn ($q) => $q->where('inventory_balances.warehouse_id', $warehouseId))
            ->groupBy(
                'inventory_balances.company_id',
                'inventory_balances.product_id',
                'inventory_balances.warehouse_id',
                'inventory_balances.inventory_location_id',
            )
            ->selectRaw(implode(', ', [
                'inventory_balances.company_id',
                'inventory_balances.product_id',
                'inventory_balances.warehouse_id',
                'inventory_balances.inventory_location_id',
                'max(warehouses.name) as warehouse_name',
                'max(warehouses.code) as warehouse_code',
                // The full path, because "Shelf A" means nothing on its own and WH/Stock/Shelf A
                // means where it is. The leaf name is the fallback for a location row the mirror
                // read before it had the tree to build the path from.
                'max(coalesce(inventory_locations.complete_name, inventory_locations.name)) as location_name',
                'sum(inventory_balances.quantity) as on_hand',
                'sum(inventory_balances.reserved_quantity) as reserved',
                'sum(inventory_balances.available_quantity) as free_to_use',
                'count(distinct inventory_balances.inventory_lot_id) as lot_count',
                'max(inventory_balances.inventory_date) as counted_at',
            ]))
            ->orderByDesc('on_hand')
            ->get();

        return $this->fold($rows->all());
    }

    /**
     * The one definition of "stock this company physically holds", shared by both queries.
     *
     * Read through the model, so `CompanyScope` and `PresentInOdooScope` both apply: a quant Odoo
     * no longer has is not stock on a shelf. `physical()` is the scope the dashboard tile, the BI
     * engine's `stock_quantity` and the existing balances list all read through, so a breakdown
     * built on anything else would decompose a different total from the one above it.
     *
     * The explicit `whereIn` on top of the global scope is not redundant: `InventoryBalance`
     * declares its company column nullable, so `CompanyScope` also admits a quant with no company
     * from one of the reader's connections. `InventoryMetrics::onHandFor()` excludes those from
     * every figure on the inventory screen, and a breakdown that included them would not add up
     * to the tile it sits under.
     *
     * @param  list<int>  $companyIds
     * @return Builder<InventoryBalance>
     */
    private function scoped(array $companyIds): Builder
    {
        return InventoryBalance::query()
            ->physical()
            ->whereIn('inventory_balances.company_id', $companyIds);
    }

    /**
     * Location rows into warehouses, adding exactly.
     *
     * One pass over rows already in memory. The warehouse figure is the sum of its locations'
     * because it is built from them, rather than being a second aggregate that has to be trusted
     * to agree — the owner opening a warehouse must not find its children adding to something
     * else.
     *
     * @param  list<object>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private function fold(array $rows): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $byItem */
        $byItem = [];

        foreach ($rows as $row) {
            $item = ((int) $row->company_id).':'.((int) $row->product_id);
            $warehouseId = $row->warehouse_id === null ? null : (int) $row->warehouse_id;
            // Null is a key as much as an id is: the unplaced stock is one place, not none.
            $slot = $warehouseId === null ? 'unplaced' : 'w'.$warehouseId;

            if (! isset($byItem[$item][$slot])) {
                $byItem[$item][$slot] = [
                    'warehouse' => $warehouseId === null ? null : [
                        'id' => $warehouseId,
                        'name' => $row->warehouse_name,
                        'code' => $row->warehouse_code,
                    ],
                    'on_hand' => BigDecimal::zero(),
                    'reserved' => BigDecimal::zero(),
                    'free_to_use' => BigDecimal::zero(),
                    'lot_count' => 0,
                    'counted_at' => null,
                    'locations' => [],
                ];
            }

            $bucket = &$byItem[$item][$slot];

            $bucket['on_hand'] = $bucket['on_hand']->plus(BigDecimal::of((string) $row->on_hand));
            $bucket['reserved'] = $bucket['reserved']->plus(BigDecimal::of((string) $row->reserved));
            $bucket['free_to_use'] = $bucket['free_to_use']->plus(BigDecimal::of((string) $row->free_to_use));
            $bucket['lot_count'] += (int) $row->lot_count;

            // The most recent count across the warehouse's locations. A warehouse is as freshly
            // counted as its most recent shelf, and stating the oldest would read as staler than
            // the figures are.
            if ($row->counted_at !== null && ($bucket['counted_at'] === null || $row->counted_at > $bucket['counted_at'])) {
                $bucket['counted_at'] = $row->counted_at;
            }

            $bucket['locations'][] = [
                'id' => $row->inventory_location_id === null ? null : (int) $row->inventory_location_id,
                'name' => $row->location_name,
                'on_hand' => UnitBasis::trim((string) $row->on_hand),
                'reserved' => UnitBasis::trim((string) $row->reserved),
                'free_to_use' => UnitBasis::trim((string) $row->free_to_use),
                'lot_count' => (int) $row->lot_count,
            ];

            unset($bucket);
        }

        $out = [];

        foreach ($byItem as $item => $places) {
            // Biggest holding first, and the stock the mirror could not place last whatever its
            // size: it is a caveat about the breakdown rather than a branch to compare with the
            // others, and a reader scanning for "where is most of it" should not meet it first.
            uasort($places, function (array $a, array $b): int {
                if (($a['warehouse'] === null) !== ($b['warehouse'] === null)) {
                    return $a['warehouse'] === null ? 1 : -1;
                }

                return $b['on_hand']->compareTo($a['on_hand']);
            });

            $out[$item] = array_values(array_map(static fn (array $place): array => [
                ...$place,
                'on_hand' => UnitBasis::trim((string) $place['on_hand']),
                'reserved' => UnitBasis::trim((string) $place['reserved']),
                'free_to_use' => UnitBasis::trim((string) $place['free_to_use']),
            ], $places));
        }

        return $out;
    }
}
