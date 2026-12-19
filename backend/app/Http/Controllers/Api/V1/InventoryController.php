<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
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
        'quantity' => 'product_qty',
    ];

    public function __construct(private readonly CompanyContext $companies) {}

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
            ->whereIn('inventory_lots.company_id', $this->companies->ids())
            ->whereNotNull('expiration_date')
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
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
                'quantity' => (string) $lot->product_qty,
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
}
