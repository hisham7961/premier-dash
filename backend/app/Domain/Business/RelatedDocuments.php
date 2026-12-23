<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
use App\Domain\Money\CurrencyPrecision;
use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * The documents a document is actually linked to.
 *
 * V3 §22 asks an order's page for its shipments, §23 asks an invoice's page for its credit notes,
 * and both say the links must be real: §22 forbids inventing an order-to-payment relationship from
 * a matching customer and amount, §23 asks for related documents "where verified". So this class
 * answers only from columns Odoo itself filled in with another record's id:
 *
 *   `shipments.sale_order_odoo_id`       the order a transfer was raised from
 *   `shipments.purchase_order_odoo_id`   the purchase order a receipt was raised from
 *   `invoices.reversed_entry_odoo_id`    the document a credit note reverses
 *
 * `invoices.invoice_origin` is deliberately not read here. It is text — Odoo writes the source
 * document's *name* into it, and several names when documents are merged — so matching on it is
 * string work with its own failure modes, and it belongs in its own change with its own tests
 * rather than mixed in with three exact id links.
 *
 * Every lookup carries the source record's `odoo_connection_id`. Odoo numbers each database from
 * one, so these ids collide between connected accounts as a matter of course; four walks that
 * matched on the id alone are what `CrossConnectionLinkTest` was written for, and this class does
 * not add a fifth. The company scope does not substitute for it: a caller holding
 * `reports.view_combined` may see companies from several accounts.
 *
 * Permissions are the caller's to pass in, and refusal is stated rather than silent. An order's
 * shipments are inventory information: a reader holding `sales.view` and not `inventory.view` gets
 * a reason, not an empty list that reads as "there were none".
 */
final class RelatedDocuments
{
    /**
     * The `payment_state` values in which Odoo says something reached this invoice.
     *
     * `reversed` belongs here: an invoice cancelled by a credit note is settled through a
     * reconciliation against that note, so an empty reconciliation set is as much of a gap there
     * as it is for a paid one. `in_payment` likewise — the money is recorded as on its way, which
     * means a reconciliation should exist.
     */
    private const SETTLED_STATES = ['paid', 'partial', 'in_payment', 'reversed'];

    /**
     * What a client should tell the reader about an origin-matched link.
     *
     * Every other link in this class is an id Odoo wrote. These are a name Odoo wrote in a text
     * field, and §23 admits related documents only "where verified", so the basis travels with the
     * answer instead of being left to look as solid as the rest.
     */
    public const ORIGIN_BASIS = 'document_name';

    /**
     * Transfers raised from a sales order, newest promise first.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    public static function shipmentsOfSalesOrder(SalesOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::INVENTORY_VIEW)) {
            return self::refused();
        }

        return self::ok(self::transfers((int) $order->odoo_connection_id, 'sale_order_odoo_id', (int) $order->odoo_id));
    }

    /**
     * Receipts raised from a purchase order.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    public static function shipmentsOfPurchaseOrder(PurchaseOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::INVENTORY_VIEW)) {
            return self::refused();
        }

        return self::ok(self::transfers((int) $order->odoo_connection_id, 'purchase_order_odoo_id', (int) $order->odoo_id));
    }

    /**
     * The credit notes raised against an invoice, and — when the document in hand is itself a
     * credit note — the invoice it reverses.
     *
     * Both directions, because a reader arrives from either side and the question is the same one.
     * Odoo's `reversed_entry_odoo_id` points from the reversal to the thing reversed, so the two
     * directions are one column read two ways.
     *
     * A supplier document's reversals are payables information, so they need the payables
     * permission the document itself needs — and a related document of the other direction is
     * withheld and counted rather than dropped, so a figure is never quietly short.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, reverses: ?array<string, mixed>, reversed_by: list<array<string, mixed>>, withheld: int}
     */
    public static function reversalsOf(Invoice $invoice, User $user): array
    {
        if (! $user->hasPermission(Permissions::FINANCE_VIEW)) {
            return [
                'state' => 'not_permitted',
                'reason' => 'Seeing the documents behind this one needs permission to view invoices.',
                'reason_ar' => 'يتطلب عرض المستندات المرتبطة بهذا المستند صلاحية عرض الفواتير.',
                'reverses' => null,
                'reversed_by' => [],
                'withheld' => 0,
            ];
        }

        $payables = $user->hasPermission(Permissions::FINANCE_VIEW_PAYABLES);

        if (! $payables && in_array($invoice->move_type, Invoice::SUPPLIER_TYPES, true)) {
            return [
                'state' => 'not_permitted',
                'reason' => 'Seeing the documents behind a supplier bill needs permission to view payables.',
                'reason_ar' => 'يتطلب عرض المستندات المرتبطة بفاتورة مورّد صلاحية عرض الذمم الدائنة.',
                'reverses' => null,
                'reversed_by' => [],
                'withheld' => 0,
            ];
        }

        $connectionId = (int) $invoice->odoo_connection_id;
        $withheld = 0;

        $readable = static function (Invoice $other) use ($payables, &$withheld): bool {
            if ($payables || ! in_array($other->move_type, Invoice::SUPPLIER_TYPES, true)) {
                return true;
            }

            $withheld++;

            return false;
        };

        $reverses = null;

        if ($invoice->reversed_entry_odoo_id !== null) {
            $original = Invoice::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('odoo_id', $invoice->reversed_entry_odoo_id)
                ->first();

            if ($original !== null && ! $readable($original)) {
                // Not the "not in the mirror" shape below: that would be a lie about why the
                // reader cannot see it. The document is there; it is not theirs to read.
                $original = null;
                $reverses = [
                    'id' => null,
                    'number' => null,
                    'state' => 'not_permitted',
                    'detail' => 'The document this reverses needs permission to view payables.',
                    'detail_ar' => 'يتطلب المستند الذي يعكسه هذا القيد صلاحية عرض الذمم الدائنة.',
                ];
            }

            $reverses ??= $original === null
                // Odoo says this reverses something the mirror has not reached. Saying so beats
                // saying nothing, which would read as a credit note that reverses no document.
                ? [
                    'id' => null,
                    'number' => null,
                    'state' => 'unavailable',
                    'detail' => 'The document this reverses is not in the mirror yet.',
                    'detail_ar' => 'المستند الذي يعكسه هذا القيد غير موجود في النسخة بعد.',
                ]
                : self::document($original);
        }

        $reversedBy = Invoice::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('reversed_entry_odoo_id', $invoice->odoo_id)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->filter($readable)
            ->map(static fn (Invoice $note): array => self::document($note))
            ->values()
            ->all();

        return [
            'state' => 'ok',
            'reason' => null,
            'reason_ar' => null,
            'reverses' => $reverses,
            'reversed_by' => $reversedBy,
            'withheld' => $withheld,
        ];
    }

    /**
     * What settled an invoice: the other end of `PaymentAllocations`.
     *
     * §23 asks an invoice for its "actual reconciliations" and "related payments", and §24 asks
     * that one invoice settled by three payments be supported as readily as one payment settling
     * three invoices. The forward direction has existed since V2; this is the same four hops run
     * backwards — the invoice's own journal items, the reconciliations touching them, the item on
     * the other side of each, and the payment that item's entry belongs to.
     *
     * The walk starts from `move_odoo_id` and not from the `invoice_id` foreign key. That key is a
     * cache: `AccountingEntryLineMapper` fills it only when the invoice landed before the lines,
     * and `PostSyncPasses` backfills the rest afterwards on exactly `v.odoo_id = l.move_odoo_id`.
     * A reader asking why a paid invoice shows no payments is most likely asking during a partial
     * sync, which is precisely when the cache is empty and the raw fact is not.
     *
     * Not every counterpart is a payment. An invoice settled by a credit note reconciles against
     * another document's journal item, and reporting that as a payment would overstate collections
     * — so each row says which kind it is, and a counterpart that is neither says `ledger_only`
     * rather than being dropped.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, settlements: list<array<string, mixed>>}
     */
    public static function settlementsOf(Invoice $invoice, User $user): array
    {
        if (! $user->hasPermission(Permissions::FINANCE_VIEW)) {
            return self::noSettlements(
                'not_permitted',
                'Seeing what settled this invoice needs permission to view invoices.',
                'يتطلب عرض ما سدّد هذه الفاتورة صلاحية عرض الفواتير.',
            );
        }

        if (! $user->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)
            && in_array($invoice->move_type, Invoice::SUPPLIER_TYPES, true)) {
            return self::noSettlements(
                'not_permitted',
                'Seeing what settled a supplier bill needs permission to view payables.',
                'يتطلب عرض ما سدّد فاتورة مورّد صلاحية عرض الذمم الدائنة.',
            );
        }

        // Every hop is narrowed to the invoice's own Odoo account, for the reason the forward
        // walk documents at length: these are Odoo's ids, Odoo numbers each database from one,
        // and the company scope does not narrow to one account.
        $connectionId = (int) $invoice->odoo_connection_id;

        $ourLines = AccountingEntryLine::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('move_odoo_id', $invoice->odoo_id)
            ->pluck('odoo_id')
            ->all();

        if ($ourLines === []) {
            return self::noSettlements(
                'unavailable',
                'The journal items for this invoice have not been synchronised yet.',
                'لم تُزامَن بنود القيد الخاصة بهذه الفاتورة بعد.',
            );
        }

        $reconciliations = AccountingReconciliation::query()
            ->where('odoo_connection_id', $connectionId)
            ->where(fn ($q) => $q
                ->whereIn('debit_move_line_odoo_id', $ourLines)
                ->orWhereIn('credit_move_line_odoo_id', $ourLines))
            ->get();

        if ($reconciliations->isEmpty()) {
            // Odoo says money reached this invoice and the mirror holds nothing to show for it.
            // That is a gap in the mirror, not an invoice nobody paid.
            return in_array($invoice->payment_state, self::SETTLED_STATES, true)
                ? self::noSettlements(
                    'unavailable',
                    'Odoo records this invoice as settled, but the matching entries are not in the mirror.',
                    'يسجّل أودو هذه الفاتورة كمسدّدة، لكن قيود المطابقة غير موجودة في النسخة.',
                )
                : ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'settlements' => []];
        }

        $ours = array_flip($ourLines);
        $counterparts = [];

        foreach ($reconciliations as $reconciliation) {
            $debit = (int) $reconciliation->debit_move_line_odoo_id;
            $credit = (int) $reconciliation->credit_move_line_odoo_id;
            $other = isset($ours[$debit]) ? $credit : $debit;

            // Two reconciliations can touch the same pair of items; the amounts add. BigDecimal
            // because a float would round the fils away.
            $counterparts[$other] = ($counterparts[$other] ?? BigDecimal::zero())
                ->plus(BigDecimal::of((string) $reconciliation->amount));
        }

        $lines = AccountingEntryLine::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('odoo_id', array_keys($counterparts))
            ->get()
            ->keyBy('odoo_id');

        $moveIds = $lines->pluck('move_odoo_id')->filter()->unique()->all();

        $payments = $moveIds === [] ? collect() : Payment::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('move_odoo_id', $moveIds)
            ->get()
            ->keyBy('move_odoo_id');

        // A counterpart may be another document rather than a payment — a credit note offsetting
        // this invoice settles it without any cash moving.
        $documents = $moveIds === [] ? collect() : Invoice::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('odoo_id', $moveIds)
            ->get()
            ->keyBy('odoo_id');

        $settlements = [];

        foreach ($counterparts as $lineId => $total) {
            $amount = (string) $total;
            $line = $lines->get($lineId);

            if ($line === null) {
                // The reconciliation names an item the mirror does not hold. Say so rather than
                // dropping the amount, which would make the parts stop adding up.
                $settlements[] = [
                    'kind' => 'unavailable',
                    'payment_id' => null,
                    'invoice_id' => null,
                    'number' => null,
                    'state' => 'unavailable',
                    'detail' => 'The matched journal item is not in the mirror.',
                    'detail_ar' => 'بند القيد المطابِق غير موجود في النسخة.',
                    'allocated_company' => $amount,
                    'company_currency' => null,
                ];

                continue;
            }

            $moveId = $line->move_odoo_id;
            $payment = $moveId === null ? null : $payments->get($moveId);
            $document = $moveId === null ? null : $documents->get($moveId);

            $settlements[] = [
                'kind' => match (true) {
                    $payment !== null => 'payment',
                    $document !== null => 'document',
                    default => 'ledger_only',
                },
                'payment_id' => $payment?->id,
                'invoice_id' => $document?->id,
                'number' => $payment?->name ?? $document?->name ?? $line->move_name,
                'date' => $payment?->date?->toDateString()
                    ?? $document?->invoice_date?->toDateString()
                    ?? $line->date?->toDateString(),
                'direction' => $payment?->payment_type,
                'is_internal_transfer' => $payment === null ? null : (bool) $payment->is_internal_transfer,
                'move_type' => $document?->move_type,
                'state' => $payment === null && $document === null ? 'ledger_only' : 'ok',
                // Odoo's reconciliation amount, in the company's currency — not the payment's own
                // currency and not necessarily its full amount. One payment can settle four
                // invoices, so calling this key `amount` would invite the wrong total.
                'allocated_company' => $amount,
                'company_currency' => $line->company_currency_code,
            ];
        }

        return ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'settlements' => $settlements];
    }

    /** @return array{state: string, reason: string, reason_ar: string, settlements: list<array<string, mixed>>} */
    private static function noSettlements(string $state, string $reason, string $reasonAr): array
    {
        return ['state' => $state, 'reason' => $reason, 'reason_ar' => $reasonAr, 'settlements' => []];
    }

    /**
     * The journal items of an invoice: the ledger's own record of it, kept apart from its lines.
     *
     * The owner's report is explicit on both halves of this. *"Do not mix accounting entries with
     * commercial product lines"*, and *"preserve the accounting records required for financial
     * reporting ... do not delete valid accounting records simply because they should not appear
     * in commercial invoice quantities."* The lines of the document now hold only what Odoo counts
     * as lines of the document; this is where everything else went, and an owner who wondered what
     * happened to the four rows that disappeared from their invoice can see them here.
     *
     * The walk starts from `move_odoo_id` for the reason `settlementsOf()` sets out: `invoice_id`
     * is a cache that `PostSyncPasses` backfills, and the moment somebody asks this question is
     * most likely mid-sync, which is precisely when the cache is empty and the raw fact is not.
     *
     * ## Why this list says how much of itself is missing
     *
     * `LedgerDisclosure` narrows the ledger to the segments a reader holds, and it is an allowlist
     * over `internal_group` and `account_type`: expense, income, receivable, payable, liquidity.
     * **An invoice's tax line is none of those.** It posts to a tax account — a liability — which
     * belongs to no segment, so it is withheld from every reader, including one holding all six
     * permissions. Nor is that the only case: a reader entitled to receivables and not to income
     * sees one leg of a two-legged entry.
     *
     * A journal entry whose rows do not sum to zero is not a journal entry, and a reader who adds
     * these up and finds they do not balance has been told something false by omission. So the
     * count of rows in the entry is reported beside the count shown, the balance is declared to be
     * the balance *of what is shown*, and where the two counts differ the answer says so in both
     * languages. A count of rows is not their content; being unable to say how much is missing is
     * what would make this list dangerous.
     *
     * Who may read tax accounts is an open question for the owner, recorded in the tracker. Until
     * it is answered, this reports the gap rather than inventing a permission to close it.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, lines: list<array<string, mixed>>, segments: list<string>, lines_in_entry: int, lines_shown: int, balance_shown: ?string, currency: ?string, partial: bool}
     */
    public static function ledgerItemsOf(Invoice $invoice, User $user): array
    {
        $open = LedgerDisclosure::visibleTo($user);

        if ($open === []) {
            return self::noLedgerItems(
                'not_permitted',
                'Reading the journal items behind an invoice needs permission to view expenses, income, receivables, payables or bank balances.',
                'يتطلب عرض بنود القيد خلف الفاتورة صلاحية عرض المصروفات أو الإيرادات أو الذمم المدينة أو الذمم الدائنة أو أرصدة البنوك.',
            );
        }

        // Odoo numbers each database from one, and the company scope does not narrow to one
        // account — so the account is named explicitly, as every id walk in this class does.
        $connectionId = (int) $invoice->odoo_connection_id;

        $inEntry = AccountingEntryLine::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('move_odoo_id', $invoice->odoo_id)
            ->count();

        if ($inEntry === 0) {
            return self::noLedgerItems(
                'unavailable',
                'The journal items for this invoice have not been synchronised yet.',
                'لم تُزامَن بنود القيد الخاصة بهذه الفاتورة بعد.',
            );
        }

        $lines = LedgerDisclosure::narrow(
            AccountingEntryLine::query()
                ->with('partner:id,name')
                ->where('odoo_connection_id', $connectionId)
                ->where('move_odoo_id', $invoice->odoo_id),
            $open,
        )
            ->orderBy('id')
            ->get();

        $balance = BigDecimal::zero();

        foreach ($lines as $line) {
            $balance = $balance->plus(BigDecimal::of((string) $line->balance));
        }

        return [
            'state' => 'ok',
            'reason' => null,
            'reason_ar' => null,
            'lines' => $lines->map(static fn (AccountingEntryLine $line): array => [
                'id' => $line->id,
                'date' => $line->date?->toDateString(),
                'entry' => $line->move_name,
                'entry_state' => $line->move_state,
                'label' => $line->name,
                'account_code' => $line->account_code,
                'account_type' => $line->account_type,
                'internal_group' => $line->internal_group,
                'partner_name' => $line->partner?->name,
                // In the company's own currency, which is what makes them addable across accounts.
                'debit' => (string) $line->debit,
                'credit' => (string) $line->credit,
                'balance' => (string) $line->balance,
                'company_currency' => $line->company_currency_code,
                'company_currency_decimals' => CurrencyPrecision::for(
                    (string) $line->company_currency_code,
                    (int) $line->odoo_connection_id,
                ),
            ])->all(),
            'segments' => $open,
            'lines_in_entry' => $inEntry,
            'lines_shown' => $lines->count(),
            // The balance of the rows above and of nothing else. Where they are a part of the
            // entry it will not be zero, and that is the omission showing rather than an error.
            'balance_shown' => (string) $balance,
            'currency' => $lines->first()?->company_currency_code,
            'partial' => $lines->count() < $inEntry,
        ];
    }

    /**
     * @return array{state: string, reason: ?string, reason_ar: ?string, lines: list<array<string, mixed>>, segments: list<string>, lines_in_entry: int, lines_shown: int, balance_shown: ?string, currency: ?string, partial: bool}
     */
    private static function noLedgerItems(string $state, string $reason, string $reasonAr): array
    {
        return [
            'state' => $state,
            'reason' => $reason,
            'reason_ar' => $reasonAr,
            'lines' => [],
            'segments' => [],
            'lines_in_entry' => 0,
            'lines_shown' => 0,
            'balance_shown' => null,
            'currency' => null,
            'partial' => false,
        ];
    }

    /**
     * The invoices raised from a sales order, and the bills raised from a purchase order.
     *
     * This is the one link in this class that Odoo did not record as an id. `account.move` carries
     * `invoice_origin`, a text field holding the source document's *name* — and several names,
     * comma-separated, when an invoice covers more than one order. The mirror holds no line-level
     * link to fall back on: `invoice_items` has no sale-order-line column, because Odoo's own link
     * is a many-to-many between lines that the sync does not read.
     *
     * §23 admits related documents "where verified", and this is the weaker evidence, so it is
     * matched narrowly rather than loosely:
     *
     *   - Whole tokens only. The origin is split on commas and each token trimmed, then compared
     *     for equality. A `LIKE '%SO0012%'` would match `SO00120` as readily, and an order list
     *     numbered past nine thousand is where that starts mattering.
     *   - Same company. Odoo's document sequences are per-company, so `INV/2026/0001` exists once
     *     in every company of one account. This is the predicate the id walks above did not need —
     *     an Odoo id is unique within an account, a document name is not — and the one a name match
     *     cannot do without.
     *   - Same Odoo account, as `odoo_connection_id`. Unlike the id walks, this one is not
     *     load-bearing and the tests say so: mutation-testing these lookups showed that dropping it
     *     changes no answer, because `companies.odoo_connection_id` is NOT NULL, so a query already
     *     narrowed by the local `company_id` cannot reach a second account. It is kept as a
     *     statement of intent and because a later change to how companies are resolved would make
     *     it load-bearing again — but it is not claimed here as the thing holding the boundary.
     *     The company predicate is.
     *
     * The trigram prefilter narrows the scan before the exact test; the exact test is what decides.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>, basis: string}
     */
    public static function invoicesOfSalesOrder(SalesOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::FINANCE_VIEW)) {
            return self::noOrigin(
                'not_permitted',
                'Seeing the invoices raised from this order needs permission to view invoices.',
                'يتطلب عرض الفواتير الصادرة عن هذا الطلب صلاحية عرض الفواتير.',
            );
        }

        return [...self::ok(self::documentsNaming(
            $order->name,
            (int) $order->odoo_connection_id,
            (int) $order->company_id,
            Invoice::CUSTOMER_TYPES,
        )), 'basis' => self::ORIGIN_BASIS];
    }

    /**
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>, basis: string}
     */
    public static function billsOfPurchaseOrder(PurchaseOrder $order, User $user): array
    {
        if (! $user->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)) {
            return self::noOrigin(
                'not_permitted',
                'Seeing the bills raised against this purchase order needs permission to view payables.',
                'يتطلب عرض فواتير المورّد لأمر الشراء هذا صلاحية عرض الذمم الدائنة.',
            );
        }

        return [...self::ok(self::documentsNaming(
            $order->name,
            (int) $order->odoo_connection_id,
            (int) $order->company_id,
            Invoice::SUPPLIER_TYPES,
        )), 'basis' => self::ORIGIN_BASIS];
    }

    /**
     * The documents an invoice says it came from, read from its own `invoice_origin`.
     *
     * The other direction of the same text. Each token is resolved against the orders of the same
     * company and account, and a token that resolves to nothing is reported as itself rather than
     * dropped — "this invoice names SO0012 and the mirror has no such order" is a data-quality
     * fact worth seeing, and silently returning fewer documents than the invoice claims is not.
     *
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>, basis: string}
     */
    public static function sourceDocumentsOf(Invoice $invoice, User $user): array
    {
        $supplier = in_array($invoice->move_type, Invoice::SUPPLIER_TYPES, true);

        if ($supplier && ! $user->hasPermission(Permissions::PURCHASES_VIEW)) {
            return self::noOrigin(
                'not_permitted',
                'Seeing the purchase order behind this bill needs permission to view purchases.',
                'يتطلب عرض أمر الشراء وراء هذه الفاتورة صلاحية عرض المشتريات.',
            );
        }

        if (! $supplier && ! $user->hasPermission(Permissions::SALES_VIEW)) {
            return self::noOrigin(
                'not_permitted',
                'Seeing the order behind this invoice needs permission to view sales.',
                'يتطلب عرض الطلب وراء هذه الفاتورة صلاحية عرض المبيعات.',
            );
        }

        $tokens = self::originTokens($invoice->invoice_origin);

        if ($tokens === []) {
            return [...self::ok([]), 'basis' => self::ORIGIN_BASIS];
        }

        $connectionId = (int) $invoice->odoo_connection_id;
        $companyId = (int) $invoice->company_id;

        $found = $supplier
            ? PurchaseOrder::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('company_id', $companyId)
                ->whereIn('name', $tokens)
                ->get()
                ->keyBy('name')
            : SalesOrder::query()
                ->where('odoo_connection_id', $connectionId)
                ->where('company_id', $companyId)
                ->whereIn('name', $tokens)
                ->get()
                ->keyBy('name');

        $documents = [];

        foreach ($tokens as $token) {
            $document = $found->get($token);

            $documents[] = $document === null
                ? [
                    'id' => null,
                    'number' => $token,
                    'kind' => $supplier ? 'purchase_order' : 'sales_order',
                    'state' => 'unresolved',
                    'detail' => 'This invoice names a document the mirror does not hold for this company.',
                    'detail_ar' => 'تذكر هذه الفاتورة مستنداً غير موجود في النسخة لهذه الشركة.',
                ]
                : [
                    'id' => $document->id,
                    'number' => $document->name,
                    'kind' => $supplier ? 'purchase_order' : 'sales_order',
                    'state' => 'ok',
                    'date' => $document->date_order?->toDateString(),
                    'order_state' => $document->state,
                    'amount_total' => (string) $document->amount_total,
                    'currency' => $document->currency_code,
                ];
        }

        return [...self::ok($documents), 'basis' => self::ORIGIN_BASIS];
    }

    /**
     * Invoices whose `invoice_origin` names `$name` as a whole token.
     *
     * Two predicates doing different jobs. `LIKE '%name%'` is the prefilter: with a trigram index
     * on `invoice_origin` the planner serves it from a bitmap index scan. The `unnest`/`btrim` test
     * after it is what decides, and it compares whole tokens, so `SO0012` does not answer for
     * `SO00120`.
     *
     * The prefilter is written as `LIKE` and not as `position(? in invoice_origin) > 0`, which
     * reads better and was the first version here. Measured on 200,000 rows, one company, with the
     * trigram index in place:
     *
     *   position() prefilter    11.31 ms   Seq Scan — the planner does not use the index for it
     *   LIKE prefilter           0.81 ms   Bitmap Index Scan
     *   token test alone        47.27 ms   Seq Scan
     *
     * `pg_trgm` only teaches the planner about `LIKE`, `ILIKE` and the match operators; `position`
     * is an ordinary function call it cannot see into, so the tidier spelling cost the index
     * entirely.
     *
     * The name is escaped before interpolation because `%` and `_` are `LIKE` wildcards and a
     * document number is Odoo's data. That escaping cannot change the answer, and the tests say so:
     * reverting it leaves them green, because an unescaped pattern matches a *superset* — `_`
     * matches any character including itself — and the whole-token test then rejects the extras. It
     * is kept because a number full of wildcards would otherwise let the prefilter through to the
     * 47 ms token test on most of the table, which is the cost this index exists to avoid.
     *
     * @param  list<string>  $moveTypes
     * @return list<array<string, mixed>>
     */
    private static function documentsNaming(?string $name, int $connectionId, int $companyId, array $moveTypes): array
    {
        if ($name === null || trim($name) === '') {
            return [];
        }

        return Invoice::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('company_id', $companyId)
            ->whereIn('move_type', $moveTypes)
            ->whereNotNull('invoice_origin')
            ->where('invoice_origin', 'like', '%'.addcslashes($name, '%_\\').'%')
            ->whereRaw(
                'exists (select 1 from unnest(string_to_array(invoice_origin, \',\')) as origin_token(token) where btrim(origin_token.token) = ?)',
                [$name],
            )
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->map(static fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->name,
                'state' => 'ok',
                'move_type' => $invoice->move_type,
                'payment_state' => $invoice->payment_state,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'amount_total' => (string) $invoice->amount_total,
                'amount_residual' => (string) $invoice->amount_residual,
                'currency' => $invoice->currency_code,
            ])
            ->all();
    }

    /**
     * Odoo's origin text, split into the document names it holds.
     *
     * @return list<string>
     */
    private static function originTokens(?string $origin): array
    {
        if ($origin === null) {
            return [];
        }

        $tokens = array_filter(array_map(trim(...), explode(',', $origin)), static fn (string $t): bool => $t !== '');

        return array_values(array_unique($tokens));
    }

    /** @return array{state: string, reason: string, reason_ar: string, documents: list<array<string, mixed>>, basis: string} */
    private static function noOrigin(string $state, string $reason, string $reasonAr): array
    {
        return [
            'state' => $state,
            'reason' => $reason,
            'reason_ar' => $reasonAr,
            'documents' => [],
            'basis' => self::ORIGIN_BASIS,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function transfers(int $connectionId, string $column, int $orderOdooId): array
    {
        return Shipment::query()
            ->where('odoo_connection_id', $connectionId)
            ->where($column, $orderOdooId)
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get()
            ->map(static fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'number' => $shipment->name,
                'kind' => $shipment->picking_type_code,
                'state' => $shipment->state,
                'scheduled_date' => $shipment->scheduled_date?->toJSON(),
                'date_done' => $shipment->date_done?->toJSON(),
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private static function document(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->name,
            'state' => 'ok',
            'move_type' => $invoice->move_type,
            'invoice_date' => $invoice->invoice_date?->toDateString(),
            'amount_total' => (string) $invoice->amount_total,
            'currency' => $invoice->currency_code,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return array{state: string, reason: ?string, reason_ar: ?string, documents: list<array<string, mixed>>}
     */
    private static function ok(array $documents): array
    {
        return ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'documents' => $documents];
    }

    /** @return array{state: string, reason: string, reason_ar: string, documents: list<array<string, mixed>>} */
    private static function refused(): array
    {
        return [
            'state' => 'not_permitted',
            'reason' => 'Seeing the transfers behind this document needs permission to view inventory.',
            'reason_ar' => 'يتطلب عرض التحويلات المرتبطة بهذا المستند صلاحية عرض المخزون.',
            'documents' => [],
        ];
    }
}
