<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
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
