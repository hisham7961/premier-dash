<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\InventoryMovement;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Deliveries, receipts and internal transfers — Odoo's stock pickings.
 *
 * A picking has two dates and they answer different questions. `scheduled_date` is when it
 * was meant to happen and is the only date a pending delivery has; `date_done` is when it
 * actually did and is null until then. Filtering a date range against one and displaying the
 * other is how a list of "this month's deliveries" ends up containing last month's. The
 * basis is therefore chosen explicitly, defaults to the scheduled date, and is named in
 * `meta` — and asking for the completed basis excludes everything that has not completed,
 * because a row with no completion date cannot be inside a range of completion dates.
 *
 * The three kinds of picking are three different disclosures. An outgoing delivery says what
 * a customer received, a receipt says what a supplier sent, and an internal transfer is
 * warehouse movement. They are permitted separately, by `sales.view`, `purchases.view` and
 * `inventory.view`.
 */
final class DeliveryController extends Controller
{
    private const SORTABLE = [
        'scheduled' => 'scheduled_date',
        'completed' => 'date_done',
        'number' => 'name',
        'partner' => 'partner_name',
        'state' => 'state',
        'synced_at' => 'synced_at',
    ];

    /** Odoo's own picking states. `done` is the only one that moved stock. */
    private const STATES = ['draft', 'waiting', 'confirmed', 'assigned', 'done', 'cancel'];

    private const KINDS = ['outgoing', 'incoming', 'internal'];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly PartnerIdentity $partners,
    ) {}

    public function index(Request $request): JsonResponse
    {
        RequestedRange::resolve($request);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'kind' => ['sometimes', Rule::in(self::KINDS)],
            'state' => ['sometimes', 'array'],
            'state.*' => [Rule::in(self::STATES)],
            'date_basis' => ['sometimes', Rule::in(['scheduled', 'completed'])],
            'late' => ['sometimes', 'boolean'],
            'returns' => ['sometimes', 'boolean'],
            'partner_id' => ['sometimes', 'integer'],
            'commercial_partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'sale_order_id' => ['sometimes', 'integer'],
            ...RequestedRange::rules(),
            'company_id' => ['sometimes', 'integer'],
        ]);

        $allowed = $this->allowedKinds($request);

        if ($allowed === []) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'Viewing deliveries requires permission to view sales, purchases or inventory.',
                'message_ar' => 'يحتاج الاطلاع على التسليمات إلى صلاحية عرض المبيعات أو المشتريات أو المخزون.',
            ], 403);
        }

        /*
         * Returns are the one place where direction and counterparty disagree.
         *
         * `allowedKinds()` maps `outgoing` to sales, `incoming` to purchases and `internal` to
         * inventory, which is right for every ordinary transfer: goods coming in come from a
         * supplier. A customer return is incoming and is not a purchase — it is the tail of a sale,
         * and a sales reader asking what came back from their own customers is asking a sales
         * question. Without this they would be refused their own returns and granted them only by
         * also holding the permission over the supplier list, which is not a trade anyone should
         * have to make.
         *
         * The widening and the narrowing are written as one statement so neither can be applied
         * without the other. `is_return` is set by `StockMoveMapper` only for the
         * customer-to-internal direction, so what this opens is exactly customer returns and not
         * incoming transfers at large.
         */
        $returnsOnly = $request->boolean('returns');

        if ($returnsOnly && $request->user()->hasPermission(Permissions::SALES_VIEW)) {
            $allowed = array_values(array_unique([...$allowed, 'incoming']));
        }

        $asked = $request->string('kind')->value();

        if ($asked !== '' && ! in_array($asked, $allowed, true)) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'That kind of movement is behind a permission this account does not hold.',
                'message_ar' => 'يحتاج هذا النوع من الحركات إلى صلاحية لا يملكها حسابك.',
            ], 403);
        }

        $kinds = $asked === '' ? $allowed : [$asked];
        $basis = $request->string('date_basis')->value() ?: 'scheduled';
        $column = $basis === 'completed' ? 'date_done' : 'scheduled_date';

        $query = Shipment::query()
            ->whereIn('picking_type_code', $kinds)
            ->when($request->filled('state'), fn ($q) => $q->whereIn('state', $request->array('state')))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->filled('partner_id'), fn ($q) => $q->where('partner_id', $request->integer('partner_id')))
            /*
             * The counterparty as a customer or supplier page is keyed. `stock.picking` carries
             * no commercial partner column, so the identity goes in as its set of contacts. This
             * matters more here than anywhere: a delivery is addressed to a ward or a warehouse
             * far more often than to the group's head record.
             *
             * The value is the identity TOKEN, `<connectionId>:<odooId>`. Both halves go into the
             * query: an Odoo id names a contact only inside one Odoo database, so the contact ids
             * alone would have matched the other account's documents at the same ids.
             */
            ->when(
                $request->filled('commercial_partner_odoo_id'),
                fn ($q) => $this->partners->narrowToIdentityByContacts(
                    $q,
                    CounterpartyKey::parse($request->string('commercial_partner_odoo_id')->value()),
                    $this->companies->ids(),
                ),
            )
            ->when($returnsOnly, fn ($q) => $q->whereExists(
                fn ($sub) => $sub->selectRaw('1')
                    ->from('inventory_movements as returned_line')
                    ->whereColumn('returned_line.shipment_id', 'shipments.id')
                    ->whereNull('returned_line.removed_at')
                    ->where('returned_line.is_return', true),
            ))
            ->when($request->boolean('late'), function ($q): void {
                // Late means it was due before today and has not happened. A picking already
                // completed is not late however badly it ran over, because the question this
                // filter answers is "what is still outstanding".
                $q->whereNotNull('scheduled_date')
                    ->where('scheduled_date', '<', BusinessTime::today()->toDateString())
                    ->whereNotIn('state', ['done', 'cancel']);
            })
            /*
             * Both columns are UTC timestamps and from/to are business-local calendar dates, so
             * the bounds are the local days' own UTC edges — the same form, and for the same
             * reason, as `PurchaseOrderController`. Parsed as UTC midnights these cut the first
             * three hours off the first day and added three hours of the day after the last, so
             * the same date typed on this screen and on the purchase orders it reconciles against
             * selected different movements: a receipt completed at 01:00 was missing from the day
             * it happened and present in the day before.
             *
             * Half-open at the top rather than `endOfDay()`, so a timestamp in the final fraction
             * of the last second of the day is not dropped.
             */
            ->when($request->filled('from'), fn ($q) => $q->where($column, '>=', BusinessTime::dayStart($request->string('from')->value())))
            ->when($request->filled('to'), fn ($q) => $q->where($column, '<', BusinessTime::dayStart($request->string('to')->value())->addDay()))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('partner_name', 'ilike', $term)
                    ->orWhere('origin', 'ilike', $term));
            });

        if ($request->filled('sale_order_id')) {
            $order = SalesOrder::query()->find($request->integer('sale_order_id'));
            // An unreadable order narrows to nothing rather than to everything. Dropping an
            // unresolvable filter would answer a different question than the one asked.
            $query->where('sale_order_odoo_id', $order?->odoo_id ?? -1);
        }

        $page = ListQuery::apply($query, $request, self::SORTABLE, $basis === 'completed' ? 'completed' : 'scheduled');

        return response()->json([
            'data' => collect($page->items())->map(fn (Shipment $shipment): array => $this->present($shipment))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, $basis === 'completed' ? 'completed' : 'scheduled'),
                'company_scope' => $this->companies->ids(),
                'kinds' => $kinds,
                'date_basis' => $basis,
                'date_basis_note' => $basis === 'completed'
                    ? 'Filtered and sorted by the date the movement actually completed. Anything not yet completed has no such date and is therefore absent.'
                    : 'Filtered and sorted by the date the movement was scheduled for, which is the only date a pending movement has.',
                'date_basis_note_ar' => $basis === 'completed'
                    ? 'التصفية والترتيب بتاريخ تنفيذ الحركة فعلياً. وما لم يُنفَّذ بعد لا تاريخ تنفيذ له، فلا يظهر هنا.'
                    : 'التصفية والترتيب بالتاريخ المجدول للحركة، وهو التاريخ الوحيد المتاح لحركة لم تُنفَّذ بعد.',
            ],
        ]);
    }

    public function show(Request $request, Shipment $shipment): JsonResponse
    {
        abort_unless($this->companies->allows((int) $shipment->company_id), 404);

        // The same exception the list makes, for the same reason, and it has to be made in both
        // places: a list that offers a reader their returns and a record route that 404s on every
        // one of them is a working list of broken links.
        $kinds = $this->allowedKinds($request);

        if ($this->isCustomerReturn($shipment) && $request->user()->hasPermission(Permissions::SALES_VIEW)) {
            $kinds[] = 'incoming';
        }

        abort_unless(in_array($shipment->picking_type_code, $kinds, true), 404);

        $detail = $this->present($shipment);
        $detail['lines'] = $this->lines($shipment);
        $detail['order'] = $this->order($request, $shipment);

        // V3 §22's "source company" and "source connection", the same block the sales order,
        // invoice, payment and product detail pages carry. On the detail payload and not in
        // `present()`, which the list shares: a page of fifty rows does not need fifty company
        // lookups.
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $shipment->company_id === null ? null : (int) $shipment->company_id,
            $shipment->odoo_connection_id === null ? null : (int) $shipment->odoo_connection_id,
        );

        return response()->json(['data' => $detail]);
    }

    /** Whether Odoo marked any of this transfer's goods as coming back from a customer. */
    private function isCustomerReturn(Shipment $shipment): bool
    {
        return InventoryMovement::query()
            ->where('shipment_id', $shipment->id)
            ->where('is_return', true)
            ->exists();
    }

    /**
     * The kinds of movement this caller may see.
     *
     * @return list<string>
     */
    private function allowedKinds(Request $request): array
    {
        $user = $request->user();

        return array_values(array_filter([
            $user->hasPermission(Permissions::SALES_VIEW) ? 'outgoing' : null,
            $user->hasPermission(Permissions::PURCHASES_VIEW) ? 'incoming' : null,
            $user->hasPermission(Permissions::INVENTORY_VIEW) ? 'internal' : null,
        ]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(Shipment $shipment): array
    {
        return InventoryMovement::query()
            ->where('shipment_id', $shipment->id)
            ->with('product:id,name,default_code')
            ->orderBy('id')
            ->get()
            ->map(fn (InventoryMovement $move): array => [
                'id' => $move->id,
                'product_id' => $move->product_id,
                'product' => $move->product?->name,
                'sku' => $move->product?->default_code,
                // `quantity` is what moved; `product_uom_qty` is what was asked for. They
                // differ on a partial delivery, and showing only one hides the shortfall.
                //
                // Said of a finished move only: until then Odoo keeps in the same field what is set
                // aside for it. Null on a finished one is Odoo not saying how much.
                'quantity_done' => $move->state === 'done' && $move->quantity !== null ? (string) $move->quantity : null,
                'quantity_demanded' => (string) $move->product_uom_qty,
                'state' => $move->state,
                'is_return' => (bool) $move->is_return,
            ])->all();
    }

    /**
     * The order this movement belongs to, when the caller may see that kind of order.
     *
     * @return array<string, mixed>|null
     */
    private function order(Request $request, Shipment $shipment): ?array
    {
        $user = $request->user();

        /*
         * Matched on the transfer's own Odoo account as well as the id, and the account is the
         * load-bearing half. `sale_order_odoo_id` is Odoo's number for the order and Odoo numbers
         * each database from one, so two connected accounts hold colliding order ids as a matter
         * of course — it is why every mirrored table carries a composite unique on
         * (odoo_connection_id, odoo_id) and not a unique on the id alone. Matching on the id
         * alone put another business's order number on this transfer's page, and offered a link
         * to it, for any reader entitled to see companies from both accounts. The company scope
         * does not catch it: a reader with `reports.view_combined` may legitimately see companies
         * from several accounts, which is the whole of V3 §9.
         */
        $connectionId = (int) $shipment->odoo_connection_id;

        if ($shipment->sale_order_odoo_id !== null && $user->hasPermission(Permissions::SALES_VIEW)) {
            $order = SalesOrder::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('odoo_id', $shipment->sale_order_odoo_id)
                ->first();

            if ($order !== null) {
                return ['kind' => 'sale', 'id' => $order->id, 'number' => $order->name, 'state' => $order->state];
            }
        }

        if ($shipment->purchase_order_odoo_id !== null && $user->hasPermission(Permissions::PURCHASES_VIEW)) {
            $order = PurchaseOrder::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('odoo_id', $shipment->purchase_order_odoo_id)
                ->first();

            if ($order !== null) {
                return ['kind' => 'purchase', 'id' => $order->id, 'number' => $order->name, 'state' => $order->state];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Shipment $shipment): array
    {
        $scheduled = $shipment->scheduled_date;
        $done = $shipment->date_done;
        $open = ! in_array($shipment->state, ['done', 'cancel'], true);

        // Lateness is counted between calendar days in the business timezone, not between
        // timestamps. A delivery due at 08:00 on the 13th is seven days late on the 20th
        // whatever o'clock it is now; subtracting instants makes it six and a half, which
        // truncates to six and reads as a different week.
        $dueOn = $scheduled === null ? null : BusinessTime::dayStart($scheduled->setTimezone(BusinessTime::zone()));
        $today = BusinessTime::dayStart(BusinessTime::today());
        $late = $open && $dueOn !== null && $dueOn->isBefore($today);

        return [
            'id' => $shipment->id,
            'number' => $shipment->name,
            'company_id' => $shipment->company_id,
            'kind' => $shipment->picking_type_code,
            'state' => $shipment->state,
            'partner' => [
                'partner_id' => $shipment->partner_id,
                'name' => $shipment->partner_name,
            ],
            'scheduled_at' => $scheduled?->toIso8601String(),
            'completed_at' => $done?->toIso8601String(),
            'is_late' => $late,
            // Only ever measured between two dates that exist. A completed picking, or one
            // with no scheduled date, has no lateness to report, and zero would read as "on
            // time" rather than "not applicable".
            'days_late' => $late ? (int) $dueOn->diffInDays($today) : null,
            'source_document' => $shipment->origin,
            'synced_at' => $shipment->synced_at?->toIso8601String(),
        ];
    }
}
