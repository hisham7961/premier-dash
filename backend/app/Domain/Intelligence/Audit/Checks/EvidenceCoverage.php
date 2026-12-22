<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;

/**
 * How many posted documents have the paper behind them attached.
 *
 * Attachments are not copied from Odoo, so nobody here knows, and this says exactly that: how many
 * documents there are, that not one of them could be assessed, and why. It has no clean answer to
 * give and never will have until the list of attachments is read as well.
 */
final class EvidenceCoverage extends CompanyCheck
{
    public function key(): string
    {
        return 'evidence_coverage';
    }

    public function title(): array
    {
        return self::said('Documents have their evidence attached', 'إرفاق الأدلة بالمستندات');
    }

    public function method(): array
    {
        return self::said(
            'Posted documents are to be counted as with evidence, without it, or not assessable. The list of attachments is not copied from Odoo, so every one of them is not assessable for now and no coverage is stated.',
            'المقصود أن تُعَدّ المستندات المُرحَّلة: ما له دليل مرفق، وما ليس له، وما لا يمكن تقييمه. ولا تُنسَخ قائمة المرفقات من أودو، فكلها الآن مما لا يمكن تقييمه، ولا تُذكَر نسبة تغطية.',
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
            'Until this can be read here, use the attachment filter on the bills list in Odoo to find the ones without a document.',
            'إلى أن تصبح قراءته ممكنة هنا، استعمل مرشّح المرفقات في قائمة الفواتير في أودو لإيجاد ما ليس له مستند.',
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
                'Documents have never been synchronised, so there is no list to assess.',
                'لم تُزامَن المستندات قط، فلا توجد قائمة يمكن تقييمها.',
            );
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->count();

        if ($documents === 0) {
            return self::nothing('No document was posted in this period.', 'لم يُرحَّل أي مستند في هذه الفترة.');
        }

        return CheckResult::notChecked(self::said(
            'Documents posted in this period: '.number_format($documents).'. The list of attachments is not copied from Odoo, so it is not known which of them have their evidence.',
            'المستندات المُرحَّلة في هذه الفترة: '.number_format($documents).'. ولا تُنسَخ قائمة المرفقات من أودو، فلا يُعرَف أيها له دليل.',
        ), CheckResult::SOURCE_NOT_HELD, [
            'documents_examined' => $documents,
            'documents_with_evidence' => null,
            'documents_without_evidence' => null,
            'documents_not_assessable' => $documents,
        ]);
    }
}
