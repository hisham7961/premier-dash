<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Business\PaymentAllocations;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Money that actually moved: customer receipts and supplier payments.
 *
 * Two decisions shape this endpoint, and both are visible in the response rather than
 * applied behind the reader's back.
 *
 * **Internal transfers are excluded by default.** A transfer between the business's own bank
 * and its own cash box is not a receipt from anybody, and counting it was `FIN-02`. But a
 * list headed "payments" that quietly drops rows disagrees with the bank statement and
 * nobody can see why, so the exclusion is named in `meta` and `include_internal_transfers`
 * turns it off.
 *
 * **Unsettled payments are excluded by default.** A draft payment is an intention. The
 * `state` filter brings them back for anyone who wants to see what is pending.
 *
 * The payment type is a permission boundary, not a filter. What the business receives and what it
 * pays out are different disclosures, gated by `finance.view_receivables` and
 * `finance.view_payables` respectively, exactly as customer invoices and vendor bills are.
 */
final class PaymentController extends Controller
{
    private const SORTABLE = [
        'date' => 'date',
        // `amount`, not `amount_company`: the latter is a nullable mirror column that
        // nothing in this application writes, so sorting by it would order the list by
        // null and look like no sort at all.
        'amount' => 'amount',
        'partner' => 'partner_name',
        'number' => 'name',
        'synced_at' => 'synced_at',
    ];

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
            // Not `direction`: ListQuery already owns that for asc/desc.
            'payment_type' => ['sometimes', Rule::in(['inbound', 'outbound'])],
            'partner_type' => ['sometimes', Rule::in(['customer', 'supplier'])],
            'partner_id' => ['sometimes', 'integer'],
            'commercial_partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'state' => ['sometimes', 'array'],
            'state.*' => ['string', 'max:40'],
            'reconciled' => ['sometimes', 'boolean'],
            'include_internal_transfers' => ['sometimes', 'boolean'],
            ...RequestedRange::rules(),
            'company_id' => ['sometimes', 'integer'],
        ]);

        $allowed = $this->allowedTypes($request);

        if ($allowed === []) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'Viewing payments requires permission to view receivables or payables.',
                'message_ar' => 'يحتاج الاطلاع على المدفوعات إلى صلاحية عرض الذمم المدينة أو الذمم الدائنة.',
            ], 403);
        }

        $asked = $request->string('payment_type')->value();

        if ($asked !== '' && ! in_array($asked, $allowed, true)) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => $asked === 'inbound'
                    ? 'Customer receipts require permission to view receivables.'
                    : 'Supplier payments require permission to view payables.',
                'message_ar' => $asked === 'inbound'
                    ? 'تحتاج مقبوضات العملاء إلى صلاحية عرض الذمم المدينة.'
                    : 'تحتاج مدفوعات الموردين إلى صلاحية عرض الذمم الدائنة.',
            ], 403);
        }

        $types = $asked === '' ? $allowed : [$asked];
        $states = $request->filled('state')
            ? $request->array('state')
            : Payment::SETTLED_STATES;
        $withTransfers = $request->boolean('include_internal_transfers');

        $query = Payment::query()
            ->whereIn('payment_type', $types)
            ->whereIn('state', $states)
            ->when($request->filled('partner_type'), fn ($q) => $q->where('partner_type', $request->string('partner_type')->value()))
            ->when($request->filled('partner_id'), fn ($q) => $q->where('partner_id', $request->integer('partner_id')))
            /*
             * The counterparty as a customer or supplier page is keyed, which `partner_id` above
             * is not: that one takes a local row id and names one contact. `account.payment`
             * carries no commercial partner column, so the identity goes in as its set of
             * contacts — the same route `PartnerIdentity` documents for this table.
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
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->has('reconciled'), fn ($q) => $q->where('is_reconciled', $request->boolean('reconciled')))
            ->when($request->filled('from'), fn ($q) => $q->where('date', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn ($q) => $q->where('date', '<=', $request->date('to')->toDateString()))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('partner_name', 'ilike', $term)
                    ->orWhere('memo', 'ilike', $term));
            });

        /*
         * Counted before the transfer predicate narrows the query, and counted whether or not
         * it will: this number says how many payments in this range Odoo never classified,
         * not how many were hidden. Reporting it as 0 when the reader has asked to see them
         * would be the same sleight of hand in a smaller place — an absent measurement
         * published as a measurement of none.
         *
         * It matters because excluding those rows is the safe direction (an unclassified
         * payment cannot inflate collections) but a silent one, and a list that is quietly
         * shorter than the bank statement is the half-truth this product exists not to tell.
         * The count travels as a number rather than a finished sentence, so each client says
         * it in its own language and its own plural.
         */
        $unclassified = (clone $query)->transferStatusUnknown()->count();

        $query->unless($withTransfers, fn ($q) => $q->where('is_internal_transfer', false));

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'date');

        return response()->json([
            'data' => collect($page->items())->map(fn (Payment $payment): array => $this->present($payment))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'date'),
                'company_scope' => $this->companies->ids(),
                'payment_types' => $types,
                'states' => array_values($states),
                'internal_transfers' => $withTransfers ? 'included' : 'excluded',
                'unclassified_transfers' => $unclassified,
                'scope_note' => $withTransfers
                    ? 'Transfers between the business\'s own accounts are included. They are not receipts from anyone, so this list no longer matches collections.'
                    : 'Transfers between the business\'s own accounts are excluded.',
                'scope_note_ar' => $withTransfers
                    ? 'التحويلات بين حسابات المنشأة نفسها مشمولة، وهي ليست تحصيلاً من أحد، فلم تعد هذه القائمة تطابق التحصيلات.'
                    : 'التحويلات بين حسابات المنشأة نفسها مستبعدة.',
                'amounts_note' => 'Each amount is in the currency it was paid in, so amounts here cannot be added together. The converted collections total is on the finance summary.',
                'amounts_note_ar' => 'كل مبلغ بالعملة التي دُفع بها، فلا تُجمع المبالغ هنا. أما إجمالي التحصيلات المحوّل فيظهر في الملخص المالي.',
            ],
        ]);
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($this->companies->allows((int) $payment->company_id), 404);

        // A payment the caller is not permitted to see by direction is absent, not refused:
        // a 403 here would confirm that a payment with this id exists.
        abort_unless(in_array($payment->payment_type, $this->allowedTypes($request), true), 404);

        $detail = $this->present($payment);

        // V3 §24's "company" and "connection", named rather than left as the bare
        // `company_id` the list carries. On the detail payload and not in `present()`, which
        // the list shares: a page of fifty rows does not need fifty company lookups.
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $payment->company_id === null ? null : (int) $payment->company_id,
            $payment->odoo_connection_id === null ? null : (int) $payment->odoo_connection_id,
        );

        $settled = PaymentAllocations::for($payment);

        $detail['settles'] = $settled['allocations'];
        $detail['settles_state'] = $settled['state'];
        $detail['settles_reason'] = $settled['reason'];
        $detail['settles_reason_ar'] = $settled['reason_ar'];

        return response()->json(['data' => $detail]);
    }

    /**
     * The payment types this caller may see at all.
     *
     * @return list<string>
     */
    private function allowedTypes(Request $request): array
    {
        $user = $request->user();

        return array_values(array_filter([
            $user->hasPermission(Permissions::FINANCE_VIEW_RECEIVABLES) ? 'inbound' : null,
            $user->hasPermission(Permissions::FINANCE_VIEW_PAYABLES) ? 'outbound' : null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'number' => $payment->name,
            'company_id' => $payment->company_id,
            'payment_type' => $payment->payment_type,
            'partner_type' => $payment->partner_type,
            'partner' => [
                'partner_id' => $payment->partner_id,
                'name' => $payment->partner_name,
            ],
            'date' => $payment->date?->toDateString(),
            'state' => $payment->state,
            'is_settled' => in_array($payment->state, Payment::SETTLED_STATES, true),
            /*
             * Three states, not two. Odoo 18 removed the field this was read from, so a
             * payment the connected database never classified is null here — and casting
             * that to `false` on the wire would re-tell, one layer further out, exactly the
             * lie the nullable column was introduced to stop telling.
             */
            'is_internal_transfer' => $payment->is_internal_transfer === null
                ? null
                : (bool) $payment->is_internal_transfer,
            'is_reconciled' => (bool) $payment->is_reconciled,
            // How many places this currency actually has, so a client stops hard-coding three
            // and printing every AED figure with a fils it has not got. The amounts stay at
            // their stored scale; this says how to read them.
            'currency' => $payment->currency_code,
            'currency_decimals' => CurrencyPrecision::for($payment->currency_code, (int) $payment->odoo_connection_id),
            'amount' => (string) $payment->amount,
            // The company's reporting currency, for context. There is deliberately no
            // converted amount beside it: `payments.amount_company` and
            // `payments.rate_to_company` are nullable mirror columns that neither
            // PaymentMapper nor the demo generator ever writes, and Odoo's own
            // company-currency field for account.payment has not been verified against
            // Odoo 19. Publishing an empty string there would read as zero.
            'company_currency' => $payment->company_currency_code,
            // A different currency from the document's, so it needs its own precision: a
            // dinar-booked company reading an AED invoice has two answers on one payload.
            'company_currency_decimals' => CurrencyPrecision::for(
                (string) $payment->company_currency_code,
                (int) $payment->odoo_connection_id,
            ),
            'journal_type' => $payment->journal_type,
            'memo' => $payment->memo,
            'synced_at' => $payment->synced_at?->toIso8601String(),
        ];
    }
}
