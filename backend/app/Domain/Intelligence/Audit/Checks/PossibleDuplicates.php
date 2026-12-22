<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Payment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Two records that may be one event entered twice.
 *
 * A candidate, always. Two equal sales to one customer in one week are usually two sales, so both
 * references are shown and nothing is merged, hidden or corrected: merging two records that only
 * look alike is how a figure silently becomes somebody else's.
 *
 * The later of the two is the one reported, beside the nearest earlier record it resembles, so four
 * copies of one bill are three findings and not six. A pair the books already undid, by a credit
 * note against either half, is not reported again.
 */
final class PossibleDuplicates extends CompanyCheck
{
    /** Days apart two records may be dated and still look like one event. */
    public const WINDOW_DAYS = 3;

    public function key(): string
    {
        return 'possible_duplicates';
    }

    public function title(): array
    {
        return self::said('Records that may have been entered twice', 'سجلات ربما أُدخلت مرتين');
    }

    public function method(): array
    {
        return self::said(
            'Posted documents of one kind, and settled payments in one direction, are compared with each other. Reported are two supplier documents that carry the same reference from the same supplier, and two records with the same party, amount and currency dated within '.self::WINDOW_DAYS.' days, unless each names a different order or reference or one of them has been credited.',
            'تُقارَن المستندات المُرحَّلة من النوع نفسه، والدفعات المسدَّدة في الاتجاه نفسه، بعضها ببعض. ويُذكَر مستندان من مورّد واحد يحملان مرجعه نفسه، وسجلان لهما الطرف والمبلغ والعملة نفسها وبينهما '.self::WINDOW_DAYS.' أيام أو أقل، ما لم يسمِّ كل منهما طلباً أو مرجعاً مختلفاً أو يكن على أحدهما إشعار دائن.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open both records in Odoo and compare them with the paper behind each. If they are two events, nothing needs doing. If one was entered twice, reverse the later one in Odoo so that the correction is on record.',
            'افتح السجلين في أودو وقارنهما بالورق الذي يستند إليه كل منهما. فإن كانا حدثين فلا يلزم شيء. وإن أُدخل حدث واحد مرتين فاعكس اللاحق منهما في أودو حتى يبقى التصحيح مسجَّلاً.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        $readDocuments = $books->hasRead('invoices');
        $readPayments = $books->hasRead('payments');

        if (! $readDocuments && ! $readPayments) {
            return self::unread(
                'Neither invoices nor payments have ever been synchronised, so nothing can be compared.',
                'لم تُزامَن الفواتير ولا الدفعات قط، فلا يوجد ما يُقارَن.',
            );
        }

        $documents = $books->during($books->table('invoices', 'b'), 'b.invoice_date')->where('b.state', 'posted')
            ->whereRaw('b.amount_total::numeric > 0')->count();
        $payments = $books->during($books->table('payments', 'b'), 'b.date')
            ->whereIn('b.state', Payment::SETTLED_STATES)->count();

        if ($documents + $payments === 0) {
            return self::nothing(
                'No document or payment was posted in this period.',
                'لم يُرحَّل أي مستند ولم تُسجَّل أي دفعة في هذه الفترة.',
            );
        }

        $sameReference = self::said(
            'Another document from the same supplier carries this reference.',
            'يحمل مستند آخر من المورّد نفسه هذا المرجع.',
        );
        $alike = self::said(
            'Another document with the same party and amount is dated within '.self::WINDOW_DAYS.' days of this one.',
            'يوجد مستند آخر للطرف نفسه وبالمبلغ نفسه لا يبعد تاريخه عن هذا أكثر من '.self::WINDOW_DAYS.' أيام.',
        );
        $paidAlike = self::said(
            'Another payment with the same party and amount is dated within '.self::WINDOW_DAYS.' days of this one.',
            'توجد دفعة أخرى للطرف نفسه وبالمبلغ نفسه لا يبعد تاريخها عن هذه أكثر من '.self::WINDOW_DAYS.' أيام.',
        );

        return (new Suspects($books))
            ->add('same_supplier_reference', 'invoice', $sameReference, $this->sameReference($books), self::describe('invoice', Link::invoice(...)))
            ->add('same_party_and_amount', 'invoice', $alike, $this->alikeDocuments($books), self::describe('invoice', Link::invoice(...)))
            ->add('same_payment', 'payment', $paidAlike, $this->alikePayments($books), self::describe('payment', Link::payment(...)))
            ->result($documents + $payments, [
                'documents_examined' => $documents,
                'payments_examined' => $payments,
                'window_days' => self::WINDOW_DAYS,
            ], [
                self::unjudged($readDocuments ? 0 : 1, 'Documents were not compared, because they have never been synchronised.', 'لم تُقارَن المستندات لأنها لم تُزامَن قط.'),
                self::unjudged($readPayments ? 0 : 1, 'Payments were not compared, because they have never been synchronised.', 'لم تُقارَن الدفعات لأنها لم تُزامَن قط.'),
            ]);
    }

    /** Whatever the amounts say: a supplier numbers a bill once. */
    private function sameReference(CompanyBooks $books): Builder
    {
        return $this->documentPairs($books)
            ->whereIn('b.move_type', ['in_invoice', 'in_refund'])
            ->whereRaw(self::sameRef());
    }

    private function alikeDocuments(CompanyBooks $books): Builder
    {
        return $this->documentPairs($books)
            ->whereColumn('a.currency_code', 'b.currency_code')
            ->whereColumn('a.amount_total', 'b.amount_total')
            ->whereRaw('a.invoice_date >= b.invoice_date - '.self::WINDOW_DAYS)
            ->whereRaw('not (b.move_type in (\'in_invoice\', \'in_refund\') and '.self::sameRef().')')
            ->whereRaw(self::notToldApartBy('invoice_origin'))
            ->whereRaw(self::notToldApartBy('ref'));
    }

    private function documentPairs(CompanyBooks $books): Builder
    {
        return $books->during($books->table('invoices', 'b'), 'b.invoice_date')
            ->join('invoices as a', static fn ($join) => $join
                ->on('a.odoo_connection_id', '=', 'b.odoo_connection_id')
                ->on('a.company_id', '=', 'b.company_id')
                ->on('a.move_type', '=', 'b.move_type')
                ->on(DB::raw('coalesce(a.commercial_partner_odoo_id, a.partner_odoo_id)'), '=', DB::raw('coalesce(b.commercial_partner_odoo_id, b.partner_odoo_id)')))
            ->whereNull('a.removed_at')
            ->where('a.state', 'posted')
            ->where('b.state', 'posted')
            ->whereRaw('b.amount_total::numeric > 0')
            ->whereRaw('(a.invoice_date, a.odoo_id) < (b.invoice_date, b.odoo_id)')
            // Already undone: a credit note names one of the two.
            ->whereNotExists($books->table('invoices', 'n')->selectRaw('1')
                ->where('n.state', 'posted')
                ->whereRaw('n.reversed_entry_odoo_id in (a.odoo_id, b.odoo_id)'))
            ->selectRaw('distinct on (b.id) b.id as record_id, b.odoo_id, b.partner_odoo_id as party_odoo_id, b.name as reference, b.invoice_date as on_date')
            ->selectRaw('b.amount_total as amount, b.currency_code as currency')
            ->selectRaw('a.name as other_reference, a.invoice_date as other_date, a.odoo_id as other_odoo_id')
            ->selectRaw('a.amount_total as other_amount, a.currency_code as other_currency, a.id as other_id')
            ->orderBy('b.id')
            ->orderByDesc('a.invoice_date')
            ->orderByDesc('a.odoo_id');
    }

    private function alikePayments(CompanyBooks $books): Builder
    {
        return $books->during($books->table('payments', 'b'), 'b.date')
            ->join('payments as a', static fn ($join) => $join
                ->on('a.odoo_connection_id', '=', 'b.odoo_connection_id')
                ->on('a.company_id', '=', 'b.company_id')
                ->on('a.payment_type', '=', 'b.payment_type')
                ->on('a.partner_odoo_id', '=', 'b.partner_odoo_id')
                ->on('a.currency_code', '=', 'b.currency_code')
                ->on('a.amount', '=', 'b.amount'))
            ->whereNull('a.removed_at')
            ->whereIn('a.state', Payment::SETTLED_STATES)
            ->whereIn('b.state', Payment::SETTLED_STATES)
            ->whereRaw('b.amount::numeric > 0')
            // Money moved between a company's own accounts is recorded once on each side.
            ->whereRaw('coalesce(a.is_internal_transfer, false) = false and coalesce(b.is_internal_transfer, false) = false')
            ->whereRaw('(a.date, a.odoo_id) < (b.date, b.odoo_id)')
            ->whereRaw('a.date >= b.date - '.self::WINDOW_DAYS)
            ->whereRaw(self::notToldApartBy('memo'))
            ->selectRaw('distinct on (b.id) b.id as record_id, b.odoo_id, b.partner_odoo_id as party_odoo_id, b.name as reference, b.date as on_date')
            ->selectRaw('b.amount as amount, b.currency_code as currency')
            ->selectRaw('a.name as other_reference, a.date as other_date, a.odoo_id as other_odoo_id')
            ->selectRaw('a.amount as other_amount, a.currency_code as other_currency, a.id as other_id')
            ->orderBy('b.id')
            ->orderByDesc('a.date')
            ->orderByDesc('a.odoo_id');
    }

    private static function sameRef(): string
    {
        return "(btrim(coalesce(a.ref, '')) <> '' and upper(btrim(a.ref)) = upper(btrim(b.ref)))";
    }

    /** Two records that each name an order, or a reference, and not the same one, are two events. */
    private static function notToldApartBy(string $column): string
    {
        return "not (btrim(coalesce(a.{$column}, '')) <> '' and btrim(coalesce(b.{$column}, '')) <> '' "
            ."and upper(btrim(a.{$column})) <> upper(btrim(b.{$column})))";
    }

    /** @param  \Closure(mixed): ?array{type: string, id: int}  $link */
    private static function describe(string $kind, \Closure $link): \Closure
    {
        return static fn (object $row): array => [
            'other_reference' => (string) ($row->other_reference ?? ''),
            'values' => [
                Fact::text('The other record', 'السجل الآخر', $row->other_reference),
                Fact::date('Its date', 'تاريخه', $row->other_date),
                Fact::money('Its amount', 'مبلغه', $row->other_amount, (string) $row->other_currency),
            ],
            'link' => $link($row->record_id),
            'other_link' => $link($row->other_id),
            // The pair, not the later half alone: a third copy is another finding.
            'identity' => implode('|', ['pair', $kind, $row->other_odoo_id, $row->odoo_id]),
        ];
    }
}
