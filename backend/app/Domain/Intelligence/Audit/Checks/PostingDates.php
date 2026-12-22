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
 * Documents posted into a day that has not happened.
 *
 * A future accounting date is not an error in Odoo — a recurring entry or a deliberate
 * cut-off posts one on purpose — but it is a reason a figure moves without a sale. "This
 * month" includes it; "to date" does not; a forecast built from the series treats it as
 * history. Whichever of those the reader is looking at, knowing that a handful of documents
 * sit ahead of today is the difference between a figure they can explain and one they cannot.
 *
 * Reported, never corrected. Nothing here changes what the reports show.
 */
final class PostingDates extends CompanyCheck
{
    public function key(): string
    {
        return 'posting_dates';
    }

    public function title(): array
    {
        return self::said('Documents posted ahead of today', 'مستندات مُرحَّلة بتاريخ لاحق');
    }

    public function method(): array
    {
        return self::said(
            'Posted invoices in the period whose accounting date falls after today are '
                .'counted, with their totals in document currency. When the period runs to today, '
                .'so are the ones dated later still: a year typed wrong puts a document in no '
                .'period anybody would think of asking about.',
            'تُحصى الفواتير المُرحَّلة في المدة التي يقع تاريخها المحاسبي بعد اليوم، مع '
                .'إجماليها بعملة المستند. وإذا امتدت المدة إلى اليوم أُحصي معها ما يحمل تاريخاً '
                .'أبعد: فالسنة المكتوبة خطأً تضع المستند في فترة لن يخطر لأحد أن يسأل عنها.',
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
            'Check the accounting date of the document in Odoo. If it was posted ahead on purpose, nothing needs doing: the date is why a figure for this month is higher than the figure to date.',
            'راجع التاريخ المحاسبي للمستند في أودو. فإن كان قد رُحِّل مقدَّماً عن قصد فلا يلزم شيء: فالتاريخ هو سبب زيادة رقم هذا الشهر على الرقم حتى اليوم.',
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
                'Invoices have never been synchronised, so their dates cannot be checked.',
                'لم تُزامَن الفواتير قط، فلا يمكن فحص تواريخها.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $posted = $books->table('invoices', 'i')->where('i.state', 'posted');
        $documents = $books->to() < $books->today()
            ? $books->during($posted, 'i.invoice_date')
            : $posted->where('i.invoice_date', '>=', $books->from());
        $examined = (clone $documents)->count();

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No invoice was posted in this period.',
                'لم تُرحَّل أي فاتورة في هذه الفترة.',
            ));
        }

        // The business's own day. The server's clock runs in another zone, and for three hours
        // after midnight in Kuwait it still says yesterday.
        $ahead = (clone $documents)->where('i.date', '>', $books->today());
        $affected = (clone $ahead)->count();

        return (new Suspects($books))
            ->add('dated_after_today', 'invoice', self::said(
                'This document is posted with an accounting date that has not arrived.',
                'هذا المستند مُرحَّل بتاريخ محاسبي لم يحن بعد.',
            ), $ahead
                ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.date as on_date')
                ->selectRaw('i.amount_total as amount, i.currency_code as currency'),
                static fn (object $row): array => [
                    'total' => (string) $row->amount,
                    'link' => Link::invoice($row->record_id),
                ])
            ->result($examined, ['documents_after_today' => $affected, 'documents_examined' => $examined]);
    }
}
