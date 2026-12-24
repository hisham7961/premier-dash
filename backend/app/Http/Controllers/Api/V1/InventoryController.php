<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Inventory\StockByItemQuery;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stock on hand, and the lots it sits in.
 *
 * Only the company's own physical stock: internal locations, leaf nodes only. Parent locations
 * would double-count their children, and stock in a customer or supplier location has already
 * changed hands.
 *
 * Valuation is a separate permission from quantity. Knowing there are 400 units on a shelf is
 * an operational fact; knowing those units are worth 23,000 dinars is a financial one.
 */
final class InventoryController extends Controller
{
    private const SORTABLE = [
        'quantity' => 'quantity',
        'product' => 'products.name',
        'sku' => 'products.default_code',
        'inventory_date' => 'inventory_balances.inventory_date',
    ];

    private const LOT_SORTABLE = [
        'expiry' => 'expiration_date',
        'lot' => 'name',
        'quantity' => 'shelf_quantity',
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly StockByItemQuery $items,
    ) {}

    /**
     * Stock positions, one row per product, location and lot.
     */
    public function index(Request $request): JsonResponse
    {
        $canSeeValue = $request->user()->hasPermission(Permissions::INVENTORY_VIEW_VALUATION);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'product_id' => ['sometimes', 'integer'],
            'warehouse_id' => ['sometimes', 'integer'],
            'company_id' => ['sometimes', 'integer'],
            'in_stock_only' => ['sometimes', 'boolean'],
        ]);

        $query = InventoryBalance::query()
            ->physical()
            ->join('products', 'products.id', '=', 'inventory_balances.product_id')
            ->leftJoin('inventory_lots', 'inventory_lots.id', '=', 'inventory_balances.inventory_lot_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'inventory_balances.warehouse_id')
            ->whereIn('inventory_balances.company_id', $this->companies->ids())
            ->when($request->filled('company_id'), fn ($q) => $q->where('inventory_balances.company_id', $request->integer('company_id')))
            ->when($request->filled('product_id'), fn ($q) => $q->where('inventory_balances.product_id', $request->integer('product_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('inventory_balances.warehouse_id', $request->integer('warehouse_id')))
            ->when($request->boolean('in_stock_only', true), fn ($q) => $q->where('inventory_balances.quantity', '>', 0))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('products.name', 'ilike', $term)
                    ->orWhere('products.default_code', 'ilike', $term)
                    ->orWhere('inventory_lots.name', 'ilike', $term));
            })
            ->select([
                'inventory_balances.*',
                'products.name as product_name',
                'products.default_code as product_sku',
                'inventory_lots.name as lot_name',
                'inventory_lots.expiration_date as lot_expiry',
                'warehouses.name as warehouse_name',
            ]);

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'quantity', 'desc', 'inventory_balances.id');

        return response()->json([
            'data' => collect($page->items())->map(function (InventoryBalance $row) use ($canSeeValue): array {
                $payload = [
                    'id' => $row->id,
                    'company_id' => $row->company_id,
                    'product' => [
                        'id' => $row->product_id,
                        'name' => $row->product_name,
                        'sku' => $row->product_sku,
                    ],
                    'warehouse' => $row->warehouse_name,
                    'lot' => $row->lot_name,
                    'lot_expiry' => $row->lot_expiry === null ? null : CarbonImmutable::parse($row->lot_expiry)->toDateString(),
                    'quantity' => (string) $row->quantity,
                    'reserved' => (string) $row->reserved_quantity,
                    'available' => (string) $row->available_quantity,
                    'inventory_date' => $row->inventory_date?->toIso8601String(),
                ];

                if ($canSeeValue) {
                    $payload['value'] = $row->value === null ? null : (string) $row->value;
                    $payload['value_currency'] = $row->currency_code;
                    // How many places that currency has, so the client stops printing three.
                    $payload['value_currency_decimals'] = CurrencyPrecision::for(
                        (string) $row->currency_code,
                        (int) $row->odoo_connection_id,
                    );
                }

                return $payload;
            })->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'quantity'),
                'company_scope' => $this->companies->ids(),
                'valuation_visible' => $canSeeValue,
                'valuation_unavailable_reason' => $canSeeValue ? null : 'not_permitted',
                'scope_note' => 'Internal storage locations only, leaf locations only. Stock in customer or supplier locations has already moved.',
                'scope_note_ar' => 'مواقع التخزين الداخلية فقط، والمواقع الطرفية منها فقط. أما المخزون في مواقع العملاء أو الموردين فقد خرج فعلاً.',
            ],
        ]);
    }

    /**
     * The warehouses stock is actually held in, for the filter picker.
     *
     * Only warehouses this caller's companies own, and only those with a balance row — a
     * picker offering a warehouse that can never return anything is a picker that teaches
     * people the filter is broken. Not paginated: a business has warehouses, not thousands
     * of them, and a picker that pages is worse than one that scrolls.
     */
    public function warehouses(Request $request): JsonResponse
    {
        $rows = Warehouse::query()
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->whereIn('id', InventoryBalance::query()->select('warehouse_id')->whereNotNull('warehouse_id'))
            ->orderBy('name')
            ->get(['id', 'company_id', 'name', 'code']);

        return response()->json([
            'data' => $rows->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'company_id' => $warehouse->company_id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
            ])->all(),
            'meta' => [
                'company_scope' => $this->companies->ids(),
                'scope_note' => 'Warehouses that currently hold a stock position. One that holds nothing is not offered, because filtering by it would always return an empty list.',
                'scope_note_ar' => 'المستودعات التي تحتفظ حالياً برصيد مخزون. ولا يُعرض مستودع فارغ، لأن التصفية به ستعيد قائمة فارغة دائماً.',
            ],
        ]);
    }

    /**
     * Lots, with how long each has left.
     */
    public function lots(Request $request): JsonResponse
    {
        $request->validate([
            ...ListQuery::rules(self::LOT_SORTABLE),
            'product_id' => ['sometimes', 'integer'],
            'company_id' => ['sometimes', 'integer'],
            'within_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'expired_only' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'string', 'max:120'],
        ]);

        $today = BusinessTime::today();

        $query = InventoryLot::query()
            ->with('product:id,name,default_code')
            // One company of the ones in view where one was asked for: its lots and its shelves.
            ->heldBy($request->filled('company_id')
                ? array_values(array_intersect($this->companies->ids(), [$request->integer('company_id')]))
                : $this->companies->ids())
            ->whereNotNull('expiration_date')
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->boolean('expired_only'), fn ($q) => $q->where('expiration_date', '<', $today->toDateString()))
            ->when($request->filled('within_days'), fn ($q) => $q->where(
                'expiration_date',
                '<=',
                $today->addDays($request->integer('within_days'))->toDateString(),
            ))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where('name', 'ilike', $term);
            });

        $page = ListQuery::apply($query, $request, self::LOT_SORTABLE, 'expiry', 'asc');

        return response()->json([
            'data' => collect($page->items())->map(fn (InventoryLot $lot): array => [
                'id' => $lot->id,
                'lot' => $lot->name,
                'company_id' => $lot->company_id,
                'product' => $lot->product === null ? null : [
                    'id' => $lot->product->id,
                    'name' => $lot->product->name,
                    'sku' => $lot->product->default_code,
                ],
                'quantity' => (string) $lot->shelf_quantity,
                'expiry_date' => $lot->expiration_date?->toDateString(),
                /*
                 * Negative means it has already expired. Clamping that to zero would hide stock
                 * that is past its date and still on the shelf, which is the case that matters —
                 * and so did the arithmetic that used to be here. `expiration_date` is a date
                 * cast, which lands on UTC midnight, and `today` is a business-timezone midnight:
                 * the three-hour offset between them made a lot that expired yesterday −0.875 of
                 * a day away, and an int cast truncates toward zero, so it reported 0 — the same
                 * figure as a lot expiring today, in the same response that the `expired_only`
                 * filter above correctly calls expired. Both sides go through `dayStart()` so the
                 * difference is in whole business days, and `floor` keeps a partial day on the
                 * negative side from rounding back towards nought.
                 */
                'days_remaining' => $lot->expiration_date === null
                    ? null
                    : (int) floor(BusinessTime::dayStart($today->toDateString())
                        ->diffInDays(BusinessTime::dayStart($lot->expiration_date->toDateString()), false)),
                'removal_date' => $lot->removal_date?->toDateString(),
            ])->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::LOT_SORTABLE, 'expiry', 'asc'),
                'company_scope' => $this->companies->ids(),
                'today' => $today->toDateString(),
                'days_remaining_note' => 'Negative values are stock that has already passed its expiry date.',
            ],
        ]);
    }

    /**
     * One row per item, with the places its stock is actually held in.
     *
     * The owner's note of this round, in his own words: *"المخزون مو مبين بأي شركة. الكمية
     * المتوفرة شو هي؟ المخازن والمجموع من الصنف … لازم يكون عارفين هذا الصنف وين وكم باقي."*
     * Four things are missing from a list of quants, and three of them are missing because the
     * list is at the wrong grain: which company the line belongs to, what the number means, and
     * where the item is and how much is left in each place.
     *
     * `index()` above stays as it is — a quant list is the right answer to "what is on this
     * shelf", and the stock-take and lot screens read it. This is the same data asked the other
     * way round, so neither has to be read as if it were the other.
     *
     * ## What each figure is, said by the screen rather than guessed by the reader
     *
     * Three quantities come back for every item and for every place beneath it, and they are
     * genuinely different answers:
     *
     *  - `on_hand` — what Odoo's quants say is physically there.
     *  - `reserved` — the part of it already committed to an outgoing transfer.
     *  - `free_to_use` — on hand less reserved: what can still be promised to somebody.
     *
     * `meta.figures` maps each of those to its id in the metric registry, which is where their
     * bilingual definitions already live — `stock_quantity`, `reserved_quantity`,
     * `available_quantity`. The clients bind a hint to the figure from that map rather than
     * carrying prose of their own, so a definition cannot drift from the column it describes.
     * Three columns headed with a figure and no statement of which of the three it is are what
     * produced "الكمية المتوفرة شو هي؟" in the first place.
     *
     * ## The unit
     *
     * Named per item, and only per item. Odoo records one default unit on the product, so adding
     * a single product's quants adds pieces to pieces and the total can be read aloud. The column
     * is never totalled down the page, because that is the sum {@see UnitBasis} exists to refuse.
     */
    public function byItem(Request $request): JsonResponse
    {
        $canSeeValue = $request->user()->hasPermission(Permissions::INVENTORY_VIEW_VALUATION);

        $request->validate([
            ...ListQuery::rules(StockByItemQuery::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'warehouse_id' => ['sometimes', 'integer'],
            'company_id' => ['sometimes', 'integer'],
            'in_stock_only' => ['sometimes', 'boolean'],
        ]);

        $companyIds = $this->companies->ids();
        $warehouseId = $request->filled('warehouse_id') ? $request->integer('warehouse_id') : null;

        $page = $this->items->items(
            companyIds: $companyIds,
            perPage: min(max($request->integer('per_page', ListQuery::DEFAULT_PER_PAGE), 1), ListQuery::MAX_PER_PAGE),
            sort: (string) $request->string('sort', 'quantity'),
            direction: (string) $request->string('direction', 'desc'),
            companyId: $request->filled('company_id') ? $request->integer('company_id') : null,
            warehouseId: $warehouseId,
            search: $request->filled('search') ? $request->string('search')->trim()->value() : null,
            inStockOnly: $request->boolean('in_stock_only', true),
            withValuation: $canSeeValue,
        );

        /*
         * One breakdown query for the whole page, keyed by the pair it belongs to. The
         * alternative — a query per row — is the N+1 this screen invites: a per-warehouse
         * breakdown over a paginated product list is 26 reads of the largest table in the mirror
         * where two will do, and the inventory report has a 1,500 ms budget it currently uses
         * about a tenth of.
         */
        $pairs = array_map(
            static fn (object $row): array => [(int) $row->company_id, (int) $row->product_id],
            $page->items(),
        );

        $places = $this->items->placesFor($pairs, $companyIds, $warehouseId);

        return response()->json([
            'data' => array_map(
                fn (object $row): array => $this->itemRow($row, $places, $canSeeValue),
                $page->items(),
            ),
            'meta' => [
                ...ListQuery::meta($page, $request, StockByItemQuery::SORTABLE, 'quantity'),
                'company_scope' => $companyIds,
                /*
                 * The filter the totals were computed under, named rather than implied. With a
                 * warehouse chosen, an item's total is its total IN THAT WAREHOUSE — which is
                 * what makes the places beneath it add to the figure above them — and a reader
                 * who has forgotten the filter would otherwise read it as the whole position.
                 */
                'warehouse_id' => $warehouseId,
                /*
                 * How many warehouses the reader's companies have at all, so a client can say
                 * "held in 2 of 7" without this endpoint inventing a row for the other five.
                 *
                 * An item's places list only the warehouses the mirror holds a quant for. A
                 * warehouse that is absent is NOT a warehouse holding zero: Odoo writes no
                 * `stock.quant` for a product that has never been in a location and deletes the
                 * quant when the last unit leaves, so absence is the mirror having nothing to
                 * say. Printing 0 against the rest would be inventing a figure, which is the one
                 * thing a stock screen must never do — a buyer reading a confident 0 orders.
                 */
                'warehouses_in_scope' => $companyIds === [] ? 0 : Warehouse::query()
                    ->whereIn('company_id', $companyIds)
                    ->count(),
                'figures' => [
                    'on_hand' => 'stock_quantity',
                    'reserved' => 'reserved_quantity',
                    'free_to_use' => 'available_quantity',
                ],
                'valuation_visible' => $canSeeValue,
                'valuation_unavailable_reason' => $canSeeValue ? null : 'not_permitted',
                'scope_note' => 'Internal storage locations only. A warehouse this item is not listed under holds no stock position in the mirror, which is not the same as holding none.',
                'scope_note_ar' => 'مواقع التخزين الداخلية فقط. والمستودع الذي لا يظهر تحت الصنف ليس له رصيد مسجَّل في النسخة المحلية، وهذا غير القول بأن رصيده صفر.',
            ],
        ]);
    }

    /**
     * One item, its total, and the places beneath it.
     *
     * @param  array<string, list<array<string, mixed>>>  $places
     * @return array<string, mixed>
     */
    private function itemRow(object $row, array $places, bool $canSeeValue): array
    {
        $key = ((int) $row->company_id).':'.((int) $row->product_id);

        $payload = [
            // The company every figure on this row belongs to. Named on the row rather than
            // inferred from a filter, because the reader may be looking at several at once and a
            // figure that does not say whose it is was the first of the four complaints.
            'company_id' => (int) $row->company_id,
            'product' => [
                'id' => (int) $row->product_id,
                'name' => $row->product_name,
                'sku' => $row->product_sku,
            ],
            // Null where the mirror has no unit for the product, and null rather than a guessed
            // "unit": a quantity whose unit is unknown is read differently from one in pieces.
            'unit' => $row->unit_name,
            'total' => [
                'on_hand' => UnitBasis::trim((string) $row->on_hand),
                'reserved' => UnitBasis::trim((string) $row->reserved),
                'free_to_use' => UnitBasis::trim((string) $row->free_to_use),
            ],
            /*
             * Storage records, not warehouses: one product can have several quants in one
             * warehouse (a shelf and a bay, or two lots on the same shelf). How many WAREHOUSES
             * hold it is `places` below — counted there rather than aggregated here, because a
             * `count(distinct …)` at this grain costs a full sort of every physical quant and
             * answers a question the breakdown already answers exactly.
             */
            'storage_records' => (int) $row->place_count,
            // Whether any of this item's stock sits where the mirror cannot name a warehouse.
            // The places list carries it as a place with a null warehouse; this is the flag a
            // collapsed row needs in order to say so without being opened.
            'has_unplaced_stock' => ((int) $row->unplaced_rows) > 0,
            'counted_at' => $row->counted_at === null
                ? null
                : CarbonImmutable::parse($row->counted_at)->toIso8601String(),
            'places' => $places[$key] ?? [],
        ];

        if ($canSeeValue) {
            $payload['value'] = $this->itemValue($row);
        }

        return $payload;
    }

    /**
     * What the item's stock is worth, or why that cannot be said.
     *
     * Three outcomes, and the two refusals are not zero:
     *
     *  - **`not_recorded`** — Odoo exposes no valuation on any of these quants. `SUM` over
     *    nothing but nulls is null, and that null is stock whose worth the platform does not
     *    hold, not stock worth nothing. The same reasoning `MetricDefinition::$nullableMeasure`
     *    records for `inventory_value`.
     *  - **`mixed_currencies`** — the quants were priced in more than one currency. Adding them
     *    would be arithmetic across units of account, which is the money equivalent of adding
     *    kilograms to pieces. Converting them is not this endpoint's job: a position is converted
     *    at a rate as at a date, and `MoneyAggregator` is where that decision is made and
     *    audited.
     *  - an amount, with `rows_without_value` beside it when some quants were priced and others
     *    were not — because a total that silently omits part of its subject reads as whole.
     *
     * @return array<string, mixed>
     */
    private function itemValue(object $row): array
    {
        if (((int) $row->value_currencies) > 1) {
            return ['amount' => null, 'currency' => null, 'unavailable_reason' => 'mixed_currencies'];
        }

        if ($row->stock_value === null) {
            return ['amount' => null, 'currency' => null, 'unavailable_reason' => 'not_recorded'];
        }

        return [
            'amount' => (string) $row->stock_value,
            'currency' => $row->value_currency,
            'currency_decimals' => CurrencyPrecision::for(
                (string) $row->value_currency,
                (int) $row->odoo_connection_id,
            ),
            'rows_without_value' => (int) $row->unvalued_rows,
            'unavailable_reason' => null,
        ];
    }
}
