<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\OrderLineBasis;
use App\Domain\Business\RelatedDocuments;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\InvoiceItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sales orders.
 *
 * Amounts are served in each order's own currency, exactly as Odoo recorded them, with the
 * company-currency equivalent alongside. Deliberately not converted to the reporting currency
 * here: a list is for recognising a document, and an order a customer signed for 12,400 SAR
 * should read as 12,400 SAR on screen. Converted totals belong to the analytics endpoints,
 * where the conversion basis is stated.
 *
 * Company isolation is not this controller's doing — `SalesOrder` carries the global company
 * scope, which fails closed when a caller has no companies at all. The explicit `whereIn` here
 * narrows further to the companies the request asked for.
 */
final class OrderController extends Controller
{
    private const SORTABLE = [
        'date' => 'date_order',
        'number' => 'name',
        'customer' => 'partner_name',
        'amount' => 'amount_total',
        'state' => 'state',
        'synced_at' => 'synced_at',
    ];

    public function __construct(private readonly CompanyContext $companies) {}

    public function index(Request $request): JsonResponse
    {
        // A preset resolves on the server, in the business timezone, exactly as the figures'
        // own range does. Without this the phone worked the calendar out for itself (ARC-05).
        RequestedRange::resolve($request);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'state' => ['sometimes', 'array'],
            'state.*' => [Rule::in(['draft', 'sent', 'sale', 'done', 'cancel'])],
            'invoice_status' => ['sometimes', Rule::in(['upselling', 'invoiced', 'to invoice', 'no'])],
            ...RequestedRange::rules(),
            'min_amount' => ['sometimes', 'numeric', 'min:0'],
            'company_id' => ['sometimes', 'integer'],
            'salesperson_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'commercial_partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'product_id' => ['sometimes', 'integer'],
            'subscriptions' => ['sometimes', 'boolean'],
            'subscription_state' => ['sometimes', 'array'],
            'subscription_state.*' => [Rule::in(SubscriptionState::ALL)],
        ]);

        $query = SalesOrder::query()
            // Company isolation comes from the model's global scope, which fails closed when
            // the caller has no companies. This filter only narrows within that set.
            ->when($request->filled('company_id'), function ($q) use ($request): void {
                // A company the caller cannot see yields no rows rather than an error: the
                // filter narrows the permitted set, it never reaches outside it.
                $q->where('company_id', $request->integer('company_id'));
            })
            ->when($request->filled('state'), fn ($q) => $q->whereIn('state', $request->array('state')))
            // Without an explicit state filter, drafts and cancellations are left out. A list
            // headed "orders" that silently includes cancelled ones invites them to be counted.
            ->when(! $request->filled('state'), fn ($q) => $q->whereIn('state', ['sale', 'done']))
            ->when($request->filled('invoice_status'), fn ($q) => $q->where('invoice_status', $request->string('invoice_status')->value()))
            // date_order is a UTC timestamp and from/to are business-local calendar dates, so the
            // bounds are the local days' own UTC edges. Parsing them as UTC midnights instead would
            // cut the first three hours off the first day and add three hours of the day after the
            // last, listing a different set of orders than the dashboard's own figures count.
            ->when($request->filled('from'), fn ($q) => $q->where('date_order', '>=', BusinessTime::dayStart($request->string('from')->value())))
            ->when($request->filled('to'), fn ($q) => $q->where('date_order', '<', BusinessTime::dayStart($request->string('to')->value())->addDay()))
            ->when($request->filled('min_amount'), fn ($q) => $q->where('amount_total', '>=', $request->float('min_amount')))
            /*
             * The salesperson as the by-salesperson breakdown keys them: `<connectionId>:<odooId>`.
             * Odoo numbers every database's salespeople from 1, so a bare id listed one account's
             * rep's orders under the other's — the breakdown itself reproduced that, merging two
             * accounts' revenue under one of the two names. Both halves go into the query.
             */
            ->when($request->filled('salesperson_odoo_id'), function ($q) use ($request): void {
                $key = CounterpartyKey::parse($request->string('salesperson_odoo_id')->value());

                $q->where('odoo_connection_id', $key->connectionId)
                    ->where('salesperson_odoo_id', $key->odooId);
            })
            /*
             * The subscriptions among these orders, which is what §17's figures are opened into.
             *
             * `is_subscription` is nullable in the mirror and null means the field was never read,
             * so this tests for TRUE and `subscriptions=0` tests for "not true" — the asymmetry is
             * deliberate and is the same rule `FactSource::SUBSCRIPTIONS` follows. A database
             * without Odoo's subscription module answers an empty list to the first and every
             * order to the second, which is correct: it has no subscriptions, and all of its
             * orders are not subscriptions.
             */
            ->when($request->filled('subscriptions'), fn ($q) => $request->boolean('subscriptions')
                ? $q->where('is_subscription', true)
                : $q->where(fn ($inner) => $inner->where('is_subscription', false)->orWhereNull('is_subscription')))
            ->when($request->filled('subscription_state'), fn ($q) => $q->whereIn('subscription_state', $request->array('subscription_state')))
            /*
             * The counterparty as a customer page is keyed, which is the commercial partner and
             * not the contact the order happens to name. A hospital that orders to three wards
             * is one customer with one page, so its page's own orders have to include all three;
             * filtering on `partner_odoo_id` would return whichever of them matched the page's id
             * and silently drop the rest. `PartnerIdentity::identityOnDocument` is the identity
             * every other surface already groups this table by.
             *
             * The value is the identity TOKEN, `<connectionId>:<odooId>`, not the bare Odoo id —
             * an Odoo id names a partner only inside one Odoo database, and two connected
             * accounts collide on every one of them, so a bare id here listed two unrelated
             * businesses' orders as one counterparty's. It is what the by-customer breakdowns
             * key on and what `DrilldownRegistry` hands to this filter, and the rule refuses
             * anything else rather than falling back to whichever account answers.
             */
            ->when($request->filled('commercial_partner_odoo_id'), fn ($q) => $q->whereRaw(
                PartnerIdentity::identityOnDocument('sales_orders').' = ?',
                [$request->string('commercial_partner_odoo_id')->value()],
            ))
            /*
             * Documents containing a product, which is how a product page opens its own
             * orders. An EXISTS over the lines rather than a join: a order with four lines
             * of the same product is one document, and a join would list it four times and
             * report a page of results that is mostly one record.
             *
             * Removed lines are excluded, so a product taken off a document stops putting it
             * in that product's list. The line table is company-scoped by its own rows'
             * `sales_order_id`, which only ever points at a document this query has already
             * narrowed, so the subquery adds no scope of its own and cannot widen one.
             */
            ->when($request->filled('product_id'), fn ($q) => $q->whereExists(
                fn ($sub) => $sub->selectRaw('1')
                    ->from('sales_order_items as line')
                    ->whereColumn('line.sales_order_id', 'sales_orders.id')
                    ->whereNull('line.removed_at')
                    ->where('line.product_id', $request->integer('product_id')),
            ))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('partner_name', 'ilike', $term)
                    ->orWhere('client_order_ref', 'ilike', $term));
            });

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'date');

        return response()->json([
            'data' => collect($page->items())->map(fn (SalesOrder $order): array => $this->present($order, $request))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'date'),
                'company_scope' => $this->companies->ids(),
                'states_included' => $request->filled('state') ? $request->array('state') : ['sale', 'done'],
                'amounts' => 'Each order is shown in its own currency, as Odoo recorded it. Converted totals are on the analytics endpoints.',
            ],
        ]);
    }

    public function show(Request $request, SalesOrder $order): JsonResponse
    {
        // The route model binding resolves through the global company scope, so an order in
        // another company is already a 404 by the time we get here. This is the belt to that
        // brace: the check is cheap and the consequence of it being missing is a data leak.
        abort_unless($this->companies->allows((int) $order->company_id), 404);

        $detail = $this->present($order, $request);

        // V3 §22's "source company" and "source connection", named rather than left as the
        // bare `company_id` the list carries. On the detail payload and not in `present()`,
        // which the list shares: a page of fifty rows does not need fifty company lookups.
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $order->company_id === null ? null : (int) $order->company_id,
            $order->odoo_connection_id === null ? null : (int) $order->odoo_connection_id,
        );

        if ($request->user()->hasPermission(Permissions::SALES_VIEW_ORDER_DETAIL)) {
            /*
             * The unit each quantity is counted in, resolved the way the purchase side resolves
             * it: the line's own unit where it names one, otherwise the product's, which is what
             * an unset line unit means everywhere else in this platform. Three quantities with
             * no unit beside them read as pieces, and forty boxes is not forty pieces.
             *
             * The unit's OWN name, never its category reference: nothing on the line is
             * converted, so labelling the quantity with the reference would publish forty boxes
             * as forty pieces — the mistake this key exists to prevent.
             */
            $lines = $order->items()
                ->leftJoin('products as unit_product', 'unit_product.id', '=', 'sales_order_items.product_id')
                ->leftJoin(
                    'units_of_measure as line_unit',
                    fn ($join) => $join->whereRaw('line_unit.id = coalesce(sales_order_items.uom_id, unit_product.uom_id)'),
                )
                ->select([
                    'sales_order_items.*',
                    'line_unit.name as resolved_unit',
                    DB::raw('case when sales_order_items.uom_id is not null then \'line\' when unit_product.uom_id is not null then \'product\' end as resolved_unit_basis'),
                    'unit_product.product_type as product_kind',
                ])
                ->orderBy('sequence')
                ->get();

            $sold = $lines->whereNull('display_type');
            $detail['items_remarks'] = OrderLineBasis::remarks($sold->count(), $sold
                ->filter(static fn (SalesOrderItem $item): bool => $item->countsAs($item->product_kind) === InvoiceItem::DOWN_PAYMENT_NOT_SAID)
                ->count());

            $detail['items'] = $lines
                ->map(function (SalesOrderItem $item): array {
                    $line = [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'description' => $item->name,
                        'quantity' => (string) $item->product_uom_qty,
                        'delivered' => (string) $item->qty_delivered,
                        'invoiced' => (string) $item->qty_invoiced,
                        'unit_price' => (string) $item->price_unit,
                        'discount_percent' => (string) $item->discount,
                        'subtotal' => (string) $item->price_subtotal,
                        'total' => (string) $item->price_total,
                        'currency' => $item->currency_code,
                        'currency_decimals' => CurrencyPrecision::for($item->currency_code, (int) $item->odoo_connection_id),
                        // Null only where neither the line nor its product names a unit, which is
                        // a gap in the mirror and is reported as one rather than guessed at.
                        'unit' => $item->resolved_unit === null ? null : (string) $item->resolved_unit,
                        'unit_basis' => $item->resolved_unit === null ? null : (string) $item->resolved_unit_basis,
                        'is_note' => $item->display_type !== null,
                        // Goods, a down payment, or a line Odoo has not said it of.
                        'counts_as' => $item->display_type === null ? $item->countsAs($item->product_kind) : null,
                    ];

                    if ($item->resolved_unit === null) {
                        $line['unit_unavailable_reason'] = 'no_unit_recorded';
                    }

                    return $line;
                })->all();
        } else {
            $detail['items'] = null;
            $detail['items_unavailable_reason'] = 'not_permitted';
        }

        // V3 §22: the order's own shipments, read from the id Odoo wrote on each transfer. Not a
        // guess from a matching customer and date — the column either names this order or it does
        // not.
        $detail['shipments'] = RelatedDocuments::shipmentsOfSalesOrder($order, $request->user());

        // §22's related invoices. Odoo links these by the order's name in a text field and not by
        // id, so the answer carries its basis — see RelatedDocuments::ORIGIN_BASIS.
        $detail['invoices'] = RelatedDocuments::invoicesOfSalesOrder($order, $request->user());

        return response()->json(['data' => $detail]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SalesOrder $order, Request $request): array
    {
        return [
            'id' => $order->id,
            'number' => $order->name,
            'company_id' => $order->company_id,
            'customer' => [
                'partner_id' => $order->partner_id,
                'name' => $order->partner_name,
            ],
            'date_order' => $order->date_order?->toIso8601String(),
            'commitment_date' => $order->commitment_date?->toIso8601String(),
            'state' => $order->state,
            'invoice_status' => $order->invoice_status,
            'delivery_status' => $order->delivery_status,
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
            'salesperson' => $order->salesperson_name,
            'customer_reference' => $order->client_order_ref,
            /*
             * The subscription facts, on every order rather than only the subscriptions, because
             * a client cannot tell "this order is not a subscription" from "nothing here was
             * read" without seeing the null. `is_subscription` is passed through as it is stored:
             * true, false, or null for a database whose Odoo never offered the field.
             */
            'is_subscription' => $order->is_subscription,
            'subscription' => $order->is_subscription === true ? [
                'state' => $order->subscription_state,
                'state_label' => $order->subscription_state === null ? null : SubscriptionState::label($order->subscription_state),
                'state_label_ar' => $order->subscription_state === null ? null : SubscriptionState::labelAr($order->subscription_state),
                'plan_id' => $order->subscription_plan_id,
                'plan_name' => $order->subscription_plan_name,
                'recurring_monthly' => $order->recurring_monthly === null ? null : (string) $order->recurring_monthly,
                'next_invoice_date' => $order->next_invoice_date?->toDateString(),
                'start_date' => $order->subscription_start_date?->toDateString(),
                'end_date' => $order->subscription_end_date?->toDateString(),
                'first_contract_date' => $order->first_contract_date?->toDateString(),
            ] : null,
            'synced_at' => $order->synced_at?->toIso8601String(),
        ];
    }
}
