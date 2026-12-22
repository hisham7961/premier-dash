<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;

/**
 * What the period's figures leave out, named rather than implied.
 *
 * Every figure in this application reads posted documents only, which is correct: a draft
 * invoice is not revenue. But a reader comparing a month against the same month last year
 * has no way to tell a genuinely quiet month from one whose invoices are sitting in draft,
 * and the two call for opposite responses.
 *
 * So this is not a defect report. It is the size of what was excluded, stated in the same
 * breath as the verdict, so that "the books are clean" cannot be read as "and this is all of
 * them". It is informational for exactly that reason, and it reports nothing when there is
 * nothing in draft.
 */
final class UnpostedDocuments extends CompanyCheck
{
    public function key(): string
    {
        return 'unposted_documents';
    }

    public function title(): array
    {
        return self::said('Documents left in draft', 'مستندات ما زالت مسوّدة');
    }

    public function method(): array
    {
        return self::said(
            'Invoices dated in the period whose state is draft are counted with their '
                .'totals. They are excluded from every figure the application reports, which is '
                .'what this count is for.',
            'تُحصى الفواتير المؤرَّخة في المدة وحالتها مسوّدة مع إجماليها. وهي مستثناة من '
                .'كل رقم يعرضه التطبيق، وهذا هو سبب إحصائها.',
        );
    }

    public function severity(): string
    {
        return Insight::INFORMATIONAL;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Post the document in Odoo if it is ready, or cancel it there if it was abandoned. Until then it is in no figure this platform shows.',
            'رحّل المستند في أودو إن كان جاهزاً، أو ألغِه هناك إن كان متروكاً. وإلى ذلك الحين لا يدخل في أي رقم تعرضه المنصة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices')) {
            return CheckResult::notChecked(self::said(
                'Invoices have never been synchronised, so drafts cannot be counted.',
                'لم تُزامَن الفواتير قط، فلا يمكن إحصاء المسوّدات.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date');
        $examined = (clone $documents)->count();

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No invoice is dated in this period, in draft or posted.',
                'لا توجد فاتورة مؤرَّخة في هذه الفترة، لا مسوّدة ولا مُرحَّلة.',
            ));
        }

        $drafts = (clone $documents)->where('i.state', 'draft');
        $affected = (clone $drafts)->count();

        return (new Suspects($books))
            ->add('left_in_draft', 'invoice', self::said(
                'This document is still a draft, so no figure includes it.',
                'هذا المستند ما زال مسوّدة، فلا يشمله أي رقم.',
            ), $drafts
                ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
                ->selectRaw('i.amount_total as amount, i.currency_code as currency'),
                static fn (object $row): array => [
                    'total' => (string) $row->amount,
                    'link' => Link::invoice($row->record_id),
                ])
            ->result($examined, ['draft_documents' => $affected, 'documents_in_period' => $examined]);
    }
}
