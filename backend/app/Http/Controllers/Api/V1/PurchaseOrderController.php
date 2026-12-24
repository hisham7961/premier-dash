<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\RelatedDocuments;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Purchase orders.
 *
 * Amounts are served in each order's own currency, exactly as Odoo recorded them, with the
 * company-currency equivalent alongside. Deliberately not converted to the reporting currency
 * here: a list is for recognising a document, and an order placed for 12,400 AED should read
 * as 12,400 AED on screen. Converted totals belong to the analytics endpoints, where the
 * conversion basis is stated.
 *
 * A purchase order is a commitment, not an expense — see {@see PurchaseOrder}. Nothing in this
 * controller belongs in a profit or expense figure.
 *
 * Line-level unit prices are a separate permission. What a company pays its suppliers is the
 * most commercially sensitive figure in the mirror: it reveals margin on every product, and a
 * manager who may legitimately see what was ordered has no automatic business seeing what it
 * cost. So `purchases.view` opens the orders and `purchases.view_supplier_pricing` opens the
 * prices, and the response says which one is missing rather than quietly omitting a column.
 */
final class PurchaseOrderController extends Controller
{
    private const SORTABLE = [
        'date' => 'date_order',
        'number' => 'name',
        'supplier' => 'partner_name',
        'amount' => 'amount_total',
        'state' => 'state',
        'expected' => 'date_planned',
        'synced_at' => 'synced_at',
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly PartnerIdentity $partners,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // A preset resolves on the server, in the business timezone, exactly as the figures'
        // own range does. Without this the phone worked the calendar out for itself (ARC-05).
        RequestedRange::resolve($request);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'state' => ['sometimes', 'array'],
            'state.*' => [Rule::in(['draft', 'sent', 'purchase', 'done', 'cancel'])],
            'receipt_status' => ['sometimes', Rule::in(['pending', 'partial', 'full'])],
            'invoice_status' => ['sometimes', Rule::in(['to invoice', 'invoiced', 'no'])],
            ...RequestedRange::rules(),
            'min_amount' => ['sometimes', 'numeric', 'min:0'],
            'company_id' => ['sometimes', 'integer'],
            // One contact of one account: the number alone is somebody else in the next account.
            'partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'commercial_partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'product_id' => ['sometimes', 'integer'],
        ]);

        $query = PurchaseOrder::query()
            // Company isolation comes from the model's global scope, which fails closed when
            // the caller has no companies. This filter only narrows within that set.
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->filled('state'), fn ($q) => $q->whereIn('state', $request->array('state')))
            // Without an explicit state filter, drafts and cancellations are left out. A list
            // headed "purchase orders" that silently includes cancelled ones invites them to
            // be counted as commitments.
            ->when(! $request->filled('state'), fn ($q) => $q->eligible())
            ->when($request->filled('receipt_status'), fn ($q) => $q->where('receipt_status', $request->string('receipt_status')->value()))
            ->when($request->filled('invoice_status'), fn ($q) => $q->where('invoice_status', $request->string('invoice_status')->value()))
            // date_order is a UTC timestamp and from/to are business-local calendar dates, so
            // the bounds are the local days' own UTC edges. Parsing them as UTC midnights
            // would cut the first three hours off the first day and add three hours of the day
            // after the last, listing a different set of orders than the figures count.
            ->when($request->filled('from'), fn ($q) => $q->where('date_order', '>=', BusinessTime::dayStart($request->string('from')->value())))
            ->when($request->filled('to'), fn ($q) => $q->where('date_order', '<', BusinessTime::dayStart($request->string('to')->value())->addDay()))
            ->when($request->filled('min_amount'), fn ($q) => $q->where('amount_total', '>=', $request->float('min_amount')))
            ->when($request->filled('partner_odoo_id'), function ($q) use ($request): void {
                [$account, $contact] = explode(':', $request->string('partner_odoo_id')->value());
                $q->where('purchase_orders.odoo_connection_id', $account)->where('purchase_orders.partner_odoo_id', $contact);
            })
            /*
             * The counterparty as a supplier page is keyed. `purchase.order` carries no
             * commercial partner column — Odoo's own model has none — so the identity is applied
             * as the set of contacts under it, which is the route `SupplierDirectory` already
             * takes for exactly this reason. Filtering on `partner_odoo_id` against a page's id
             * returns only the orders placed with the group's head record and drops every one
             * placed with a branch, which on this table is most of them.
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
            /*
             * Documents containing a product, which is how a product page opens its own
             * purchase orders. An EXISTS over the lines rather than a join: a purchase order with four lines
             * of the same product is one document, and a join would list it four times and
             * report a page of results that is mostly one record.
             *
             * Removed lines are excluded, so a product taken off a document stops putting it
             * in that product's list. The line table is company-scoped by its own rows'
             * `purchase_order_id`, which only ever points at a document this query has already
             * narrowed, so the subquery adds no scope of its own and cannot widen one.
             */
            ->when($request->filled('product_id'), fn ($q) => $q->whereExists(
                fn ($sub) => $sub->selectRaw('1')
                    ->from('purchase_order_items as line')
                    ->whereColumn('line.purchase_order_id', 'purchase_orders.id')
                    ->whereNull('line.removed_at')
                    ->where('line.product_id', $request->integer('product_id')),
            ))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('partner_name', 'ilike', $term)
                    ->orWhere('partner_ref', 'ilike', $term));
            });

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'date');

        return response()->json([
            'data' => collect($page->items())->map(fn (PurchaseOrder $order): array => $this->present($order))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'date'),
                'company_scope' => $this->companies->ids(),
                'states_included' => $request->filled('state') ? $request->array('state') : PurchaseOrder::ELIGIBLE_STATES,
                'amounts' => 'Each order is shown in its own currency, as Odoo recorded it. Converted totals are on the analytics endpoints.',
                'basis' => 'A purchase order is a commitment. It is not an expense and is not counted as one.',
            ],
        ]);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        // The route model binding resolves through the global company scope, so an order in
        // another company is already a 404 by the time we get here. This is the belt to that
        // brace: the check is cheap and the consequence of it being missing is a data leak.
        abort_unless($this->companies->allows((int) $purchaseOrder->company_id), 404);

        $detail = $this->present($purchaseOrder);
        $canSeePricing = $request->user()->hasPermission(Permissions::PURCHASES_VIEW_SUPPLIER_PRICING);

        // V3 §22's "source company" and "source connection", the same block the sales order,
        // invoice, payment and product detail pages carry. On the detail payload and not in
        // `present()`, which the list shares: a page of fifty rows does not need fifty company
        // lookups.
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $purchaseOrder->company_id === null ? null : (int) $purchaseOrder->company_id,
            $purchaseOrder->odoo_connection_id === null ? null : (int) $purchaseOrder->odoo_connection_id,
        );

        /*
         * The unit each line's quantities are counted in, resolved the way the rest of the
         * platform resolves it. The schema records a unit ON THE LINE, and its migration says
         * why: the same product can be bought in different units. Without it a reader of this
         * payload could not tell forty cartons from forty pieces, so a receipt two cartons short
         * read as two pieces short.
         *
         * `coalesce(line, product)` and not the line alone, because Odoo leaves `uom_id` unset
         * often enough that it is the ordinary case, and an unset unit has never been in doubt:
         * it is the product's own. `PositionReader::lineOrProductUnit()` resolves it the same way
         * for the figures, so the label and the arithmetic agree.
         *
         * The unit's OWN name, never `reference_name`: the quantity on the line is in the line's
         * own unit with nothing converted, and labelling forty boxes with their category's
         * reference would publish them as forty pieces — the mistake this key exists to prevent.
         */
        $detail['items'] = $purchaseOrder->items()
            ->leftJoin('products as unit_product', 'unit_product.id', '=', 'purchase_order_items.product_id')
            ->leftJoin(
                'units_of_measure as line_unit',
                fn ($join) => $join->whereRaw('line_unit.id = coalesce(purchase_order_items.uom_id, unit_product.uom_id)'),
            )
            ->select([
                'purchase_order_items.*',
                'line_unit.name as resolved_unit',
                DB::raw('case when purchase_order_items.uom_id is not null then \'line\' when unit_product.uom_id is not null then \'product\' end as resolved_unit_basis'),
            ])
            ->orderBy('purchase_order_items.id')
            ->get()
            ->map(function (PurchaseOrderItem $item) use ($canSeePricing): array {
                $line = [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->name,
                    // A heading or a note between the goods, and no line of its own.
                    'is_note' => $item->isNote(),
                    'quantity' => (string) $item->product_qty,
                    'received' => (string) $item->qty_received,
                    'billed' => (string) $item->qty_invoiced,
                    'expected_date' => $item->date_planned?->toIso8601String(),
                    'currency' => $item->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($item->currency_code, (int) $item->odoo_connection_id),
                    // Null only where neither the line nor its product names a unit, which is a
                    // gap in the mirror and is reported as one rather than guessed at.
                    'unit' => $item->resolved_unit === null ? null : (string) $item->resolved_unit,
                    'unit_basis' => $item->resolved_unit === null ? null : (string) $item->resolved_unit_basis,
                ];

                if ($item->resolved_unit === null) {
                    $line['unit_unavailable_reason'] = 'no_unit_recorded';
                }

                // Quantities are not pricing: knowing 40 units were ordered reveals nothing
                // about margin, and an owner's warehouse manager needs them. The money on
                // the line is what the separate permission gates.
                return $canSeePricing
                    ? [
                        ...$line,
                        'unit_price' => (string) $item->price_unit,
                        // Null where this Odoo has no field for one on a purchase order.
                        'discount_percent' => $item->discount === null ? null : (string) $item->discount,
                        'subtotal' => (string) $item->price_subtotal,
                        'total' => (string) $item->price_total,
                    ]
                    : [
                        ...$line,
                        'unit_price' => null,
                        'discount_percent' => null,
                        'subtotal' => null,
                        'total' => null,
                        'pricing_unavailable_reason' => 'not_permitted',
                    ];
            })->all();

        if (! $canSeePricing) {
            $detail['pricing_unavailable_reason'] = 'not_permitted';
        }

        // V3 §22's other direction: the receipts raised against this purchase order.
        $detail['receipts'] = RelatedDocuments::shipmentsOfPurchaseOrder($purchaseOrder, $request->user());
        $detail['bills'] = RelatedDocuments::billsOfPurchaseOrder($purchaseOrder, $request->user());

        return response()->json(['data' => $detail]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PurchaseOrder $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->name,
            'company_id' => $order->company_id,
            'supplier' => [
                'partner_id' => $order->partner_id,
                'partner_odoo_id' => $order->partner_odoo_id,
                'name' => $order->partner_name,
            ],
            'date_order' => $order->date_order?->toIso8601String(),
            'approved_at' => $order->date_approve?->toIso8601String(),
            'expected_date' => $order->date_planned?->toIso8601String(),
            'state' => $order->state,
            'receipt_status' => $order->receipt_status,
            'invoice_status' => $order->invoice_status,
            // How many places this currency actually has, so a client stops hard-coding three.
            'currency' => $order->currency_code,
            'currency_decimals' => CurrencyPrecision::for($order->currency_code, (int) $order->odoo_connection_id),
            'amount_untaxed' => (string) $order->amount_untaxed,
            'amount_tax' => (string) $order->amount_tax,
            'amount_total' => (string) $order->amount_total,
            'company_currency' => $order->company_currency_code,
            // A different currency from the document's, so it needs its own precision: a
            // dinar-booked company reading an AED invoice has two answers on one payload.
            'company_currency_decimals' => CurrencyPrecision::for(
                (string) $order->company_currency_code,
                (int) $order->odoo_connection_id,
            ),
            'amount_total_company' => (string) $order->amount_total_company,
            'buyer' => $order->user_name,
            'supplier_reference' => $order->partner_ref,
            'synced_at' => $order->synced_at?->toIso8601String(),
        ];
    }
}
