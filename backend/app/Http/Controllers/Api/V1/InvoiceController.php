<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Business\RelatedDocuments;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Tax\TaxRate;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecordSourceResource;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Tax;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Customer invoices and credit notes.
 *
 * Only posted documents by default. A draft invoice is not a receivable and not revenue, and
 * including it in a list the owner reads as "what customers owe us" would overstate the
 * business by whatever happens to be sitting unposted.
 *
 * Credit notes carry a negative signed amount from Odoo, which is why `amount_total_signed` is
 * served alongside the raw total: the raw figure is what the document shows, the signed figure
 * is what it does to the books. Summing the raw totals of invoices and credit notes together
 * would add a refund to revenue.
 */
final class InvoiceController extends Controller
{
    private const SORTABLE = [
        'date' => 'invoice_date',
        'due_date' => 'invoice_date_due',
        'number' => 'name',
        'customer' => 'partner_name',
        'amount' => 'amount_total',
        'outstanding' => 'amount_residual',
        'synced_at' => 'synced_at',
    ];

    /** Customer-facing document types. Vendor bills are a different permission. */
    private const CUSTOMER_TYPES = ['out_invoice', 'out_refund'];

    private const VENDOR_TYPES = ['in_invoice', 'in_refund'];

    public function __construct(private readonly CompanyContext $companies) {}

    public function index(Request $request): JsonResponse
    {
        // A preset resolves on the server, in the business timezone, exactly as the figures'
        // own range does. Without this the phone worked the calendar out for itself (ARC-05).
        RequestedRange::resolve($request);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'direction_type' => ['sometimes', Rule::in(['customer', 'vendor'])],
            'move_type' => ['sometimes', 'array'],
            'move_type.*' => [Rule::in([...self::CUSTOMER_TYPES, ...self::VENDOR_TYPES])],
            'payment_state' => ['sometimes', 'array'],
            'payment_state.*' => [Rule::in(['not_paid', 'in_payment', 'paid', 'partial', 'reversed', 'blocked', 'invoicing_legacy'])],
            'state' => ['sometimes', Rule::in(['draft', 'posted', 'cancel'])],
            'overdue' => ['sometimes', 'boolean'],
            ...RequestedRange::rules(),
            'company_id' => ['sometimes', 'integer'],
            'commercial_partner_odoo_id' => ['sometimes', 'string', 'regex:/^[0-9]+:[0-9]+$/'],
            'product_id' => ['sometimes', 'integer'],
        ]);

        $wantsVendor = $request->string('direction_type')->value() === 'vendor'
            || array_intersect($request->array('move_type'), self::VENDOR_TYPES) !== [];

        // Vendor bills say what the business owes and at what prices it buys. That is a
        // different disclosure from customer invoices and is gated separately.
        if ($wantsVendor && ! $request->user()->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'Vendor bills require permission to view payables.',
                'message_ar' => 'تحتاج فواتير الموردين إلى صلاحية عرض الذمم الدائنة.',
            ], 403);
        }

        $types = match (true) {
            $request->filled('move_type') => $request->array('move_type'),
            $request->string('direction_type')->value() === 'vendor' => self::VENDOR_TYPES,
            default => self::CUSTOMER_TYPES,
        };

        $state = $request->string('state')->value() ?: 'posted';

        $query = Invoice::query()
            // Company isolation comes from the model's global scope, which fails closed when
            // the caller has no companies. This filter only narrows within that set.
            ->whereIn('move_type', $types)
            ->where('state', $state)
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            /*
             * The counterparty as the customer and supplier pages are keyed: the commercial
             * partner, so a group's invoices raised against one of its branches are on the
             * group's page rather than lost between them. Same identity the receivables and
             * payables figures already group this table by.
             *
             * Which is the TOKEN `<connectionId>:<odooId>` and not the bare Odoo id. An Odoo id
             * names a partner only inside one Odoo database and two connected accounts collide on
             * every one of them, so a bare id listed two unrelated businesses' invoices under one
             * counterparty. The rule refuses anything but the pair rather than falling back.
             */
            ->when($request->filled('commercial_partner_odoo_id'), fn ($q) => $q->whereRaw(
                PartnerIdentity::identityOnDocument('invoices').' = ?',
                [$request->string('commercial_partner_odoo_id')->value()],
            ))
            /*
             * Documents containing a product, which is how a product page opens its own
             * invoices. An EXISTS over the lines rather than a join: a invoice with four lines
             * of the same product is one document, and a join would list it four times and
             * report a page of results that is mostly one record.
             *
             * Removed lines are excluded, so a product taken off a document stops putting it
             * in that product's list. The line table is company-scoped by its own rows'
             * `invoice_id`, which only ever points at a document this query has already
             * narrowed, so the subquery adds no scope of its own and cannot widen one.
             */
            ->when($request->filled('product_id'), fn ($q) => $q->whereExists(
                fn ($sub) => $sub->selectRaw('1')
                    ->from('invoice_items as line')
                    ->whereColumn('line.invoice_id', 'invoices.id')
                    ->whereNull('line.removed_at')
                    ->where('line.product_id', $request->integer('product_id')),
            ))
            ->when($request->filled('payment_state'), fn ($q) => $q->whereIn('payment_state', $request->array('payment_state')))
            ->when($request->boolean('overdue'), function ($q): void {
                // Overdue means a due date in the past AND money still outstanding. Due date
                // alone would list invoices that were paid late but are now settled.
                $q->whereNotNull('invoice_date_due')
                    ->where('invoice_date_due', '<', BusinessTime::today()->toDateString())
                    ->where('amount_residual', '>', 0);
            })
            ->when($request->filled('from'), fn ($q) => $q->where('invoice_date', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn ($q) => $q->where('invoice_date', '<=', $request->date('to')->toDateString()))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner
                    ->where('name', 'ilike', $term)
                    ->orWhere('partner_name', 'ilike', $term)
                    ->orWhere('ref', 'ilike', $term)
                    ->orWhere('invoice_origin', 'ilike', $term));
            });

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'date');

        return response()->json([
            'data' => collect($page->items())->map(fn (Invoice $invoice): array => $this->present($invoice))->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'date'),
                'company_scope' => $this->companies->ids(),
                'move_types' => $types,
                'state' => $state,
                'signed_amounts' => 'Signed amounts are negative for credit notes AND are stated in the company currency, not the document currency. Total the signed figures; the document total is what the invoice itself shows.',
                'signed_amounts_ar' => 'المبالغ الموقَّعة سالبة لإشعارات الدائن، وهي بعملة الشركة لا بعملة المستند. اجمع المبالغ الموقَّعة؛ أما إجمالي المستند فهو ما يظهر على الفاتورة نفسها.',
            ],
        ]);
    }

    public function show(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($this->companies->allows((int) $invoice->company_id), 404);

        if (in_array($invoice->move_type, self::VENDOR_TYPES, true)
            && ! $request->user()->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)) {
            abort(404);
        }

        $detail = $this->present($invoice);

        // V3 §23's "company" and "connection", named rather than left as the bare
        // `company_id` the list carries. On the detail payload and not in `present()`, which
        // the list shares: a page of fifty rows does not need fifty company lookups.
        $detail['source'] = RecordSourceResource::forRecord(
            $this->companies,
            $invoice->company_id === null ? null : (int) $invoice->company_id,
            $invoice->odoo_connection_id === null ? null : (int) $invoice->odoo_connection_id,
        );

        /*
         * The lines of the document, which is not every line of the move. Odoo posts the cost of
         * a sale onto the invoice move itself, carrying the product and the quantity of what was
         * sold; those are the ledger's record of the sale and belong on `accounting_entry_lines`,
         * not on the screen a customer's invoice is read from. `removed_at` is excluded for the
         * same reason the sibling query at the top of this class excludes it: a line Odoo no
         * longer has is not a line of this invoice.
         */
        $lines = $invoice->items()
            ->commercialLines()
            ->whereNull('invoice_items.removed_at')
            /*
             * The product's own name and reference, which the line does not carry. `name` on the
             * line is the text as it was billed, and the two are deliberately different: a line
             * may have been edited after the product was named, and the invoice says what the
             * customer was told. Both are served, because the reference that identifies the goods
             * is on the product and the words the customer read are on the line.
             */
            ->leftJoin('products as line_product', 'line_product.id', '=', 'invoice_items.product_id')
            /*
             * The unit each quantity is counted in, resolved the way the sales and purchase sides
             * resolve it: the line's own unit where it names one, otherwise the product's. Three
             * quantities with no unit beside them read as pieces, and forty boxes is not forty
             * pieces. The unit's OWN name, never its category reference — nothing on the line is
             * converted, so labelling forty boxes with the reference would publish them as forty
             * pieces.
             */
            ->leftJoin(
                'units_of_measure as line_unit',
                fn ($join) => $join->whereRaw('line_unit.id = coalesce(invoice_items.uom_id, line_product.uom_id)'),
            )
            ->select([
                'invoice_items.*',
                'line_product.name as resolved_product_name',
                'line_product.default_code as resolved_sku',
                'line_unit.name as resolved_unit',
                DB::raw('case when invoice_items.uom_id is not null then \'line\' when line_product.uom_id is not null then \'product\' end as resolved_unit_basis'),
            ])
            /*
             * `invoice_items` has no `sequence` column — `sales_order_items` does and is ordered
             * by it, but `account.move.line` does not expose one this mirror reads. Odoo's own row
             * id is the next best thing and is at least deterministic; without it the same invoice
             * can list its lines in a different order on two consecutive requests, which on a
             * document somebody is reconciling by eye is its own small defect. It is not a claim
             * that this is the order the document prints in.
             */
            ->orderBy('invoice_items.odoo_id')
            ->get();

        $taxes = $this->taxesOf($lines);

        $detail['items'] = $lines
            ->map(function (InvoiceItem $item) use ($taxes): array {
                $line = [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->resolved_product_name === null
                        ? null
                        : (string) $item->resolved_product_name,
                    'sku' => $item->resolved_sku === null ? null : (string) $item->resolved_sku,
                    'description' => $item->name,
                    'quantity' => (string) $item->quantity,
                    // Goods, a down payment, or which of the two questions Odoo has not answered.
                    'counts_as' => $item->countsAs(),
                    // Null only where neither the line nor its product names a unit, which is a
                    // gap in the mirror and is reported as one rather than guessed at.
                    'unit' => $item->resolved_unit === null ? null : (string) $item->resolved_unit,
                    'unit_basis' => $item->resolved_unit === null ? null : (string) $item->resolved_unit_basis,
                    'unit_price' => (string) $item->price_unit,
                    'discount_percent' => (string) $item->discount,
                    'net_unit_price' => self::netUnitPrice($item),
                    'subtotal' => (string) $item->price_subtotal,
                    'total' => (string) $item->price_total,
                    'currency' => $item->currency_code,
                    'currency_decimals' => CurrencyPrecision::for($item->currency_code, (int) $item->odoo_connection_id),
                    ...self::taxOf($item),
                    'taxes' => self::taxesOn($item, $taxes),
                ];

                if ($item->resolved_unit === null) {
                    $line['unit_unavailable_reason'] = 'no_unit_recorded';
                }

                return $line;
            })->all();

        $states = $lines->countBy(static fn (InvoiceItem $item): string => $item->countsAs());
        $detail['items_remarks'] = CommercialBasis::remarks(
            $lines->count(),
            $states[InvoiceItem::KIND_NOT_SAID] ?? 0,
            $states[InvoiceItem::DOWN_PAYMENT_NOT_SAID] ?? 0,
        );

        // V3 §23: credit notes, both ways round. Odoo points from the reversal to the thing
        // reversed, so a document in hand may be either end of that pair.
        $detail['reversals'] = RelatedDocuments::reversalsOf($invoice, $request->user());

        // V3 §23's "actual reconciliations" and "related payments", §24's one invoice settled by
        // several payments: the other end of the walk PaymentAllocations runs from a payment.
        $detail['settlements'] = RelatedDocuments::settlementsOf($invoice, $request->user());

        // §23's "related sales or purchase documents where verified" — Odoo's own origin text,
        // matched on whole document names within this company and account.
        $detail['source_documents'] = RelatedDocuments::sourceDocumentsOf($invoice, $request->user());

        /*
         * The ledger's own record of this invoice, apart from the invoice's lines and never mixed
         * into them. `items` above holds only what Odoo counts as a line of the document; this is
         * where the rest of the move went, which is what the owner's report asks for and what
         * makes the correction legible rather than a disappearance.
         *
         * It says how much of itself a reader is not being shown. An invoice's tax line posts to a
         * liability account, which belongs to no segment `LedgerDisclosure` discloses, so it is
         * withheld from everyone — and a list of journal items that quietly does not balance would
         * be its own small lie.
         */
        $detail['ledger_items'] = RelatedDocuments::ledgerItemsOf($invoice, $request->user());

        return response()->json(['data' => $detail]);
    }

    /**
     * What one unit actually cost after the discount on the line.
     *
     * Odoo keeps `price_unit` gross and applies `discount` to reach `price_subtotal`, so an
     * invoice showing "1,200 at 6.000 = 3,960.000" is a 45% discount and not a pricing error.
     * The owner asked for both numbers because only together do they explain the subtotal.
     *
     * Derived from the discount rather than from `price_subtotal / quantity`, which is the same
     * figure wherever both exist and is undefined on a line of zero quantity. Rounded to the six
     * decimals this mirror stores a unit price at: a unit price is not money in the currency's
     * sense — it is never summed and never converted — and 5.000 less 20% is 4 exactly, not
     * 4.00 rounded from something longer.
     */
    private static function netUnitPrice(InvoiceItem $item): string
    {
        $unit = BigDecimal::of((string) $item->price_unit);
        $discount = BigDecimal::of((string) $item->discount);

        if ($discount->isZero()) {
            return (string) $item->price_unit;
        }

        return (string) $unit
            ->multipliedBy(BigDecimal::of(100)->minus($discount))
            ->dividedBy(100, 6, RoundingMode::HalfUp);
    }

    /**
     * The tax on one line, as the difference between the two totals Odoo recorded on it.
     *
     * Not a rate applied by this application to a base — §11 forbids that, and `TaxRate` says why
     * at length. `price_total` and `price_subtotal` are both figures Odoo posted, and their
     * difference is the tax it posted with them.
     *
     * Both columns default to zero and neither is nullable, so an instance that does not serve
     * `price_total` — it is optional in `ModelRegistry`, and the comment there says what happens
     * without it — leaves a line whose total is zero beneath a subtotal that is not. The
     * difference would then be the whole subtotal with its sign flipped, printed as tax. A tax
     * and the base it was charged on share a sign, so a difference that does not is reported as
     * unavailable rather than published. That also catches the honest version of the same shape:
     * a line whose total is simply below its own subtotal, which this mirror cannot explain.
     *
     * @return array<string, mixed>
     */
    private static function taxOf(InvoiceItem $item): array
    {
        $subtotal = BigDecimal::of((string) $item->price_subtotal);
        $tax = BigDecimal::of((string) $item->price_total)->minus($subtotal);

        if (! $tax->isZero() && ! $subtotal->isZero() && $tax->isNegative() !== $subtotal->isNegative()) {
            return [
                'tax' => null,
                'tax_unavailable_reason' => 'line_total_is_below_its_subtotal',
            ];
        }

        return ['tax' => (string) $tax];
    }

    /**
     * Every tax named on any line of this invoice, by Odoo id, in one query.
     *
     * @param  Collection<int, InvoiceItem>  $lines
     * @return array<int, Tax>
     */
    private function taxesOf(Collection $lines): array
    {
        $ids = [];
        $connections = [];

        foreach ($lines as $line) {
            $connections[(int) $line->odoo_connection_id] = true;

            foreach ((array) ($line->tax_odoo_ids ?? []) as $id) {
                $ids[(int) $id] = true;
            }
        }

        if ($ids === []) {
            return [];
        }

        return Tax::query()
            ->whereIn('odoo_connection_id', array_keys($connections))
            ->whereIn('odoo_id', array_keys($ids))
            ->get()
            ->keyBy(static fn (Tax $tax): int => (int) $tax->odoo_id)
            ->all();
    }

    /**
     * Which taxes Odoo applied to this line, named, with the rate each was recorded at.
     *
     * Deliberately not an apportionment of the line's tax between them: a line can carry several
     * taxes, one can be computed on a base that already includes another, and dividing the posted
     * figure between them is Odoo's arithmetic and not this application's. This says which taxes
     * applied. The amount beside it is what they came to together.
     *
     * A tax named on the line and absent from the mirror is still named — by its Odoo id, with no
     * rate — because dropping it would make a line carrying two taxes look like a line carrying
     * one.
     *
     * @param  array<int, Tax>  $taxes
     * @return array<int, array<string, mixed>>|null
     */
    private static function taxesOn(InvoiceItem $item, array $taxes): ?array
    {
        // Null and `[]` are different answers on this column, and the migration that added it
        // says so: null is "the instance did not serve `tax_ids`", `[]` is "Odoo applied no tax
        // to this line". Folding the first into the second would turn a gap in our own history
        // into a statement about the owner's business, and neither is a zero-rated supply.
        if ($item->getRawOriginal('tax_odoo_ids') === null) {
            return null;
        }

        $named = [];

        foreach ((array) ($item->tax_odoo_ids ?? []) as $id) {
            $tax = $taxes[(int) $id] ?? null;

            $named[] = [
                'odoo_id' => (int) $id,
                'name' => $tax === null ? null : (string) ($tax->invoice_label ?? $tax->name),
                'rate' => $tax === null
                    ? TaxRate::NOT_RECORDED
                    : TaxRate::label($tax->amount_type, $tax->amount),
            ];
        }

        return $named;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Invoice $invoice): array
    {
        $dueDate = $invoice->invoice_date_due;

        // A decimal string, compared in decimal. The cast was `(float)`, and the value it held
        // is the one column on this row that decides whether the document is still owed — the
        // sign test below. Nothing visibly wrong came of it, because the amounts beside it are
        // emitted as strings and a float is only wrong about money in the last places; what was
        // wrong is that the one layer where a value reaches the owner directly sat outside
        // `FinancialEngineTest`'s Rule 2, so the next `(float)` on a presenter would not have
        // been caught either. Rule 2 covers `app/Http` now, and this is what it would have found.
        $outstanding = BigDecimal::of((string) $invoice->amount_residual);

        return [
            'id' => $invoice->id,
            'number' => $invoice->name,
            'company_id' => $invoice->company_id,
            'move_type' => $invoice->move_type,
            'is_credit_note' => in_array($invoice->move_type, ['out_refund', 'in_refund'], true),
            'state' => $invoice->state,
            'payment_state' => $invoice->payment_state,
            'customer' => [
                'partner_id' => $invoice->partner_id,
                'name' => $invoice->partner_name,
            ],
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'accounting_date' => $invoice->date?->toDateString(),
            'due_date' => $dueDate?->toDateString(),
            /*
             * A credit note is never overdue, whatever its residual says.
             *
             * Odoo reports a customer credit note's `amount_residual` as a positive magnitude and
             * keeps the sign on `amount_residual_signed`, so this test was true of an unapplied
             * credit and the register drew it with the same red "321 days overdue" chip as a
             * debt. The owner reads that list to chase late payers, and this is money the
             * business owes. The handset's register already refused to draw the chip; the day
             * count behind it was still being published, so every other reader of this payload —
             * the web register, an export, the assistant — had the same wrong fact.
             */
            'days_overdue' => $dueDate !== null
                && ! in_array($invoice->move_type, ['out_refund', 'in_refund'], true)
                && $outstanding->isPositive() && $dueDate->isPast()
                    ? (int) $dueDate->diffInDays(CarbonImmutable::now())
                    : null,
            'currency' => $invoice->currency_code,
            // How many places this currency is written in — `res.currency.decimal_places` as the
            // account that published it has it, two for the dirham and three for the dinar. The
            // KPI path has always served this (`Metric::jsonSerialize()`), and the record
            // registers did not, so both clients hard-coded the owner's home-currency scale and
            // printed every AED document with a third decimal the currency does not have. The
            // amounts stay at their stored scale of six: this says how to read them, and the
            // reader rounds. `CurrencyPrecision` is memoised per process and per cache, so one
            // answer per currency serves the whole page.
            'currency_decimals' => CurrencyPrecision::for($invoice->currency_code, (int) $invoice->odoo_connection_id),
            'amount_untaxed' => (string) $invoice->amount_untaxed,
            'amount_tax' => (string) $invoice->amount_tax,
            'amount_total' => (string) $invoice->amount_total,
            'amount_outstanding' => (string) $invoice->amount_residual,
            'company_currency' => $invoice->company_currency_code,
            // A different currency from the document's, so it needs its own precision: a
            // dinar-booked company reading an AED invoice has two answers on one payload.
            'company_currency_decimals' => CurrencyPrecision::for(
                (string) $invoice->company_currency_code,
                (int) $invoice->odoo_connection_id,
            ),
            // The signed amounts are Odoo's own, already converted into the company's currency
            // — a 4,748 OMR invoice carries a signed total of 45,310 AED. The key says so,
            // because `amount_total_signed` sitting next to `amount_total` reads as the same
            // money with a sign, and it is not.
            'amount_untaxed_signed_company' => (string) $invoice->amount_untaxed_signed,
            'amount_total_signed_company' => (string) $invoice->amount_total_signed,
            'source_document' => $invoice->invoice_origin,
            'reference' => $invoice->ref,
            'synced_at' => $invoice->synced_at?->toIso8601String(),
        ];
    }
}
