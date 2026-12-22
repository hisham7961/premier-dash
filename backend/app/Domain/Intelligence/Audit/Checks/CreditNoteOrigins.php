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
use Illuminate\Database\Query\Builder;

/**
 * What a credit note takes back, and whether there was that much to take.
 *
 * A credit note may stand alone in Odoo, so one that names no original is a question and not an
 * error. One that names an original can be held to it: the same party, and no more in total than
 * the original was for. An original this platform does not hold is left out and counted, because it
 * may simply be older than the copy.
 */
final class CreditNoteOrigins extends CompanyCheck
{
    private const TOLERANCE = '0.0005';

    private const TYPES = ['out_refund', 'in_refund'];

    public function key(): string
    {
        return 'credit_note_origins';
    }

    public function title(): array
    {
        return self::said('Credit notes answer to their originals', 'ارتباط الإشعارات الدائنة بأصولها');
    }

    public function method(): array
    {
        return self::said(
            'Every posted credit note in the period, given to a customer or received from a supplier, is read with the document it reverses. Reported are the ones that name no document, that name one since deleted in Odoo, or that belong to a different party, and every document credited for more than its own total.',
            'يُقرأ كل إشعار دائن مُرحَّل في المدة، سواء مُنح لعميل أو ورد من مورّد، مع المستند الذي يعكسه. ويُذكَر ما لا يسمّي مستنداً، وما يسمّي مستنداً حُذف لاحقاً من أودو، وما يخص طرفاً آخر، وكل مستند قُيِّد عليه أكثر من إجماليه.',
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
            'Open the credit note in Odoo and find the document it was meant to reverse. Where none was recorded, write the reason in its reference. Where more was credited than was invoiced, check whether one of the credit notes was entered twice.',
            'افتح الإشعار الدائن في أودو وابحث عن المستند الذي قُصد عكسه. وحيث لم يُسجَّل مستند فاكتب السبب في مرجع الإشعار. وحيث قُيِّد أكثر مما فُوتِر فتحقق هل أُدخل أحد الإشعارات مرتين.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices')) {
            return self::unread(
                'Invoices have never been synchronised, so credit notes cannot be read against them.',
                'لم تُزامَن الفواتير قط، فلا يمكن قراءة الإشعارات الدائنة في مقابلها.',
            );
        }

        $notes = $books->during($books->table('invoices', 'n'), 'n.invoice_date')
            ->where('n.state', 'posted')
            ->whereIn('n.move_type', self::TYPES);

        $examined = (clone $notes)->count();

        if ($examined === 0) {
            return self::nothing('No credit note was posted in this period.', 'لم يُرحَّل أي إشعار دائن في هذه الفترة.');
        }

        // The original as this platform ever held it, so a deleted one is told from an unknown one.
        $withOriginal = (clone $notes)->leftJoin('invoices as o', static fn ($join) => $join
            ->on('o.odoo_id', '=', 'n.reversed_entry_odoo_id')
            ->on('o.odoo_connection_id', '=', 'n.odoo_connection_id')
            ->on('o.company_id', '=', 'n.company_id'));

        $notHeld = (clone $withOriginal)->whereNotNull('n.reversed_entry_odoo_id')->whereNull('o.id')->count();
        $another = 'coalesce(n.commercial_partner_odoo_id, n.partner_odoo_id) <> coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id)';

        return (new Suspects($books))
            ->add('no_original_named', 'invoice', self::said(
                'This credit note names no document that it reverses.',
                'لا يسمّي هذا الإشعار الدائن مستنداً يعكسه.',
            ), self::rows((clone $withOriginal)->whereNull('n.reversed_entry_odoo_id')), self::describe())
            ->add('original_deleted', 'invoice', self::said(
                'The document this credit note reverses has since been deleted in Odoo.',
                'المستند الذي يعكسه هذا الإشعار الدائن حُذف لاحقاً من أودو.',
            ), self::rows((clone $withOriginal)->whereNotNull('o.removed_at')), self::describe())
            ->add('original_of_another_party', 'invoice', self::said(
                'This credit note and the document it reverses belong to two different parties.',
                'هذا الإشعار الدائن والمستند الذي يعكسه يخصان طرفين مختلفين.',
            ), self::rows((clone $withOriginal)->whereNull('o.removed_at')->whereRaw($another)), self::describe())
            ->add('credited_beyond_the_original', 'invoice', self::said(
                'More has been credited against this document than it was for.',
                'قُيِّد على هذا المستند أكثر من مبلغه.',
            ), $this->overCredited($books), static fn (object $row): array => [
                'values' => [
                    Fact::money('Total of the document', 'إجمالي المستند', $row->original_total, (string) $row->currency),
                    Fact::money('Credited against it', 'المقيَّد عليه', $row->credited, (string) $row->currency),
                    Fact::text('Credit notes', 'الإشعارات الدائنة', $row->notes),
                ],
                'link' => Link::invoice($row->record_id),
            ])
            ->result($examined, ['credit_notes_examined' => $examined], [self::unjudged(
                $notHeld,
                'Credit notes whose original is not in this copy of the books. It may be older than the copy, so nothing is concluded about them.',
                'إشعارات دائنة أصلها غير موجود في هذه النسخة من الدفاتر. وقد يكون أقدم منها، فلا يُستنتج عنها شيء.',
            )]);
    }

    /**
     * One row per original, over every credit note it ever had, where the last of them falls in the
     * period: the excess exists from that note onwards and belongs to no earlier month.
     */
    private function overCredited(CompanyBooks $books): Builder
    {
        return $books->table('invoices', 'o')
            ->join('invoices as n', static fn ($join) => $join
                ->on('n.reversed_entry_odoo_id', '=', 'o.odoo_id')
                ->on('n.odoo_connection_id', '=', 'o.odoo_connection_id')
                ->on('n.company_id', '=', 'o.company_id')
                ->on('n.currency_code', '=', 'o.currency_code'))
            ->whereNull('n.removed_at')
            ->where('n.state', 'posted')
            ->where('o.state', 'posted')
            ->whereIn('n.move_type', self::TYPES)
            ->groupBy('o.id', 'o.odoo_id', 'o.partner_odoo_id', 'o.name', 'o.amount_total', 'o.currency_code')
            ->havingRaw('sum(n.amount_total::numeric) - o.amount_total::numeric > ?', [self::TOLERANCE])
            ->havingRaw('max(n.invoice_date) between ? and ?', [$books->from(), $books->to()])
            ->selectRaw('o.id as record_id, o.odoo_id, o.partner_odoo_id as party_odoo_id, o.name as reference, max(n.invoice_date) as on_date')
            ->selectRaw('sum(n.amount_total::numeric) - o.amount_total::numeric as amount, o.currency_code as currency')
            ->selectRaw("o.amount_total as original_total, sum(n.amount_total::numeric) as credited, string_agg(n.name, ', ' order by n.invoice_date, n.odoo_id) as notes");
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('n.id as record_id, n.odoo_id, n.partner_odoo_id as party_odoo_id, n.name as reference, n.invoice_date as on_date')
            ->selectRaw('n.amount_total as amount, n.currency_code as currency, o.name as original');
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => $row->original === null ? [] : [Fact::text('Document it reverses', 'المستند الذي يعكسه', $row->original)],
            'link' => Link::invoice($row->record_id),
        ];
    }
}
