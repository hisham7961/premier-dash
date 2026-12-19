<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\AccountingEntryLine;
use App\Models\AccountingReconciliation;
use App\Models\Invoice;
use App\Models\Payment;
use Brick\Math\BigDecimal;

/**
 * What a payment actually settled.
 *
 * Odoo does not record "this payment paid that invoice". It records partial reconciliations
 * between journal items, and the link has to be walked: the payment's own ledger lines, the
 * reconciliations that touch them, the journal item on the other side of each, and the
 * invoice that item belongs to. The allocated figure is the reconciliation's own amount, not
 * the payment's — one payment can settle four invoices, and an invoice can be settled by
 * three payments.
 *
 * The result distinguishes three things that look alike in a list and are not alike at all:
 * a payment that settled nothing because it is sitting on account, a payment whose links
 * cannot be read because the ledger has not been synchronised, and a payment Odoo believes is
 * reconciled while the mirror holds no reconciliation for it. Reporting the second or third
 * as "settled nothing" would be a fabricated zero.
 */
final class PaymentAllocations
{
    /**
     * @return array{
     *     state: string,
     *     reason: string|null,
     *     reason_ar: string|null,
     *     allocations: list<array<string, mixed>>,
     * }
     */
    public static function for(Payment $payment): array
    {
        if ($payment->move_odoo_id === null) {
            return self::unavailable(
                'This payment has no journal entry in the mirror, so what it settled cannot be read.',
                'لا يوجد قيد محاسبي لهذه الدفعة في النسخة، فلا يمكن معرفة ما سدّدته.',
            );
        }

        /*
         * Narrowed to the payment's own Odoo account at every hop, and that is not belt and
         * braces — it is the only thing keeping this walk inside one business.
         *
         * `move_odoo_id`, the journal item ids and the reconciliation ids are all Odoo's, and
         * Odoo numbers each database from one. Two connected accounts therefore hold colliding
         * ids as a matter of course, which is why every mirrored table carries a composite
         * unique on (odoo_connection_id, odoo_id) rather than a unique on the id alone. Walking
         * these links on the id alone would let a payment in one account pick up the journal
         * items of another and report another business's invoices as settled by it — on the
         * page of a reader entitled to see both, which is exactly the reader V3 §4 is about.
         *
         * The company scope narrows to the companies the caller may see; it does not narrow to
         * one account, because a caller with `reports.view_combined` may legitimately see
         * companies from several.
         */
        $connectionId = (int) $payment->odoo_connection_id;

        $ourLines = AccountingEntryLine::query()
            ->where('odoo_connection_id', $connectionId)
            ->where('move_odoo_id', $payment->move_odoo_id)
            ->pluck('odoo_id')
            ->all();

        if ($ourLines === []) {
            return self::unavailable(
                'The journal items for this payment have not been synchronised yet.',
                'لم تُزامَن بنود القيد الخاصة بهذه الدفعة بعد.',
            );
        }

        $reconciliations = AccountingReconciliation::query()
            ->where('odoo_connection_id', $connectionId)
            ->where(fn ($q) => $q
                ->whereIn('debit_move_line_odoo_id', $ourLines)
                ->orWhereIn('credit_move_line_odoo_id', $ourLines))
            ->get();

        if ($reconciliations->isEmpty()) {
            // Odoo says this payment is reconciled and the mirror holds nothing to show for
            // it. That is a gap in the mirror, not a payment that settled nothing.
            return $payment->is_reconciled
                ? self::unavailable(
                    'Odoo records this payment as reconciled, but the matching entries are not in the mirror.',
                    'يسجّل أودو هذه الدفعة كمسوّاة، لكن قيود المطابقة غير موجودة في النسخة.',
                )
                : ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'allocations' => []];
        }

        // The journal item on the other side of each reconciliation — the invoice's side.
        $ours = array_flip($ourLines);
        $counterparts = [];

        foreach ($reconciliations as $reconciliation) {
            $debit = (int) $reconciliation->debit_move_line_odoo_id;
            $credit = (int) $reconciliation->credit_move_line_odoo_id;
            $other = isset($ours[$debit]) ? $credit : $debit;

            // Two reconciliations can touch the same pair of journal items; the amounts add.
            // BigDecimal because this PHP has no bcmath and a float would round the fils away.
            $counterparts[$other] = (($counterparts[$other] ?? BigDecimal::zero()))
                ->plus(BigDecimal::of((string) $reconciliation->amount));
        }

        $lines = AccountingEntryLine::query()
            ->where('odoo_connection_id', $connectionId)
            ->whereIn('odoo_id', array_keys($counterparts))
            ->get()
            ->keyBy('odoo_id');

        $invoices = Invoice::query()
            ->whereIn('id', $lines->pluck('invoice_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $allocations = [];

        foreach ($counterparts as $lineId => $total) {
            $amount = (string) $total;
            $line = $lines->get($lineId);

            if ($line === null) {
                // The reconciliation names a journal item the mirror does not hold. Say so
                // rather than dropping the amount, which would make the parts stop adding up.
                $allocations[] = [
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

            $invoice = $line->invoice_id === null ? null : $invoices->get($line->invoice_id);

            $allocations[] = [
                'invoice_id' => $invoice?->id,
                'number' => $invoice?->name ?? $line->move_name,
                'move_type' => $invoice?->move_type ?? $line->move_type,
                'invoice_date' => $invoice?->invoice_date?->toDateString() ?? $line->date?->toDateString(),
                'due_date' => $invoice?->invoice_date_due?->toDateString(),
                'state' => $invoice === null ? 'ledger_only' : 'ok',
                // The reconciliation's amount is Odoo's, in the company's currency. A payment
                // of 500 OMR against a 500 OMR invoice allocates 4,775 AED here, and calling
                // the key `allocated` without saying so would invite the wrong total.
                'allocated_company' => $amount,
                'company_currency' => $line->company_currency_code,
            ];
        }

        return ['state' => 'ok', 'reason' => null, 'reason_ar' => null, 'allocations' => $allocations];
    }

    /**
     * @return array{state: string, reason: string, reason_ar: string, allocations: list<array<string, mixed>>}
     */
    private static function unavailable(string $reason, string $reasonAr): array
    {
        return ['state' => 'unavailable', 'reason' => $reason, 'reason_ar' => $reasonAr, 'allocations' => []];
    }
}
