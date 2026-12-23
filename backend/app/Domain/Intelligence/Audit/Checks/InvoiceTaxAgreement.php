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

/**
 * The tax on the document, against the tax lines it is made of.
 *
 * Two figures for one thing: `amount_tax`, which Odoo computes and stores on the invoice, and
 * the tax lines the invoice posted. The tax reports read the lines, because only the lines
 * carry the rate, the group and the base. The invoice list reads the document total. When
 * they disagree, a tax return and an invoice total disagree about the same sale, and whichever
 * of the two the owner happens to be looking at will be confidently wrong.
 *
 * The comparison is in document currency, and the per-row `sign` is deliberately not applied. The
 * mirror already turns every tax amount to face its own document, positive on a credit note as on
 * an invoice, and keeps the direction in `sign` beside it. `amount_tax` is positive on both too, so
 * applying the sign here would report every taxed credit note in the books as a disagreement.
 */
final class InvoiceTaxAgreement extends CompanyCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'invoice_tax_agreement';
    }

    public function title(): array
    {
        return self::said('Invoice tax matches its tax lines', 'مطابقة ضريبة الفاتورة لسطورها');
    }

    public function method(): array
    {
        return self::said(
            "Each posted document's stored tax total is compared, in the document's own "
                .'currency, with the sum of the tax lines Odoo posted for it. A difference above '
                .'0.0005, or a document carrying tax with no tax lines at all, is reported.',
            'يُقارَن إجمالي الضريبة المخزَّن على كل مستند مُرحَّل، بعملة المستند نفسه، '
                .'بمجموع السطور الضريبية التي رحّلها أودو له. ويُذكَر أي فرق يتجاوز 0.0005، '
                .'أو مستند عليه ضريبة بلا سطور ضريبية أصلاً.',
        );
    }

    public function severity(): string
    {
        return Insight::URGENT;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the document in Odoo and compare its tax with its tax lines. If they agree there, run a full synchronisation of the invoices and their taxes. If they do not, reset the document to draft in Odoo, recompute its taxes and post it again, as far as your closed periods allow.',
            'افتح المستند في أودو وقارن ضريبته بسطوره الضريبية. فإن اتفقتا هناك فشغّل مزامنة كاملة للفواتير وضرائبها. وإن اختلفتا فأعد المستند إلى مسوّدة في أودو وأعد حساب ضرائبه ثم رحّله من جديد، بقدر ما تسمح به فتراتك المقفلة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoice_taxes')) {
            return CheckResult::notChecked(self::said(
                'Tax lines have never been synchronised, so invoice tax cannot be checked against them.',
                'لم تُزامَن السطور الضريبية قط، فلا يمكن مطابقة ضريبة الفاتورة بها.',
            ), CheckResult::NEVER_SYNCHRONISED);
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')->where('i.state', 'posted');
        $examined = (clone $documents)->count();

        if ($examined === 0) {
            return CheckResult::nothingToExamine(self::said(
                'No invoice was posted in this period.',
                'لم تُرحَّل أي فاتورة في هذه الفترة.',
            ));
        }

        $lines = $books->table('invoice_taxes', 't')
            ->selectRaw('t.invoice_id, sum(t.tax_amount::numeric) as recorded')
            ->groupBy('t.invoice_id');

        $suspect = (clone $documents)
            ->leftJoinSub($lines, 'tax_lines', 'tax_lines.invoice_id', '=', 'i.id')
            ->whereRaw('abs(i.amount_tax::numeric - coalesce(tax_lines.recorded, 0)) > ?', [self::TOLERANCE]);

        $affected = (clone $suspect)->count();

        return (new Suspects($books))
            ->add('tax_differs_from_its_lines', 'invoice', self::said(
                'The tax on this document is not the sum of its tax lines.',
                'ضريبة هذا المستند ليست مجموع سطوره الضريبية.',
            ), $suspect
                ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
                ->selectRaw('i.amount_tax::numeric - coalesce(tax_lines.recorded, 0) as amount, i.currency_code as currency')
                ->selectRaw('i.amount_tax, coalesce(tax_lines.recorded, 0) as recorded'),
                static fn (object $row): array => [
                    'tax_on_document' => (string) $row->amount_tax,
                    'tax_on_lines' => (string) $row->recorded,
                    'values' => [
                        Fact::money('Tax on the document', 'الضريبة على المستند', $row->amount_tax, (string) $row->currency),
                        Fact::money('Tax on its lines', 'الضريبة على سطوره', $row->recorded, (string) $row->currency),
                    ],
                    'link' => Link::invoice($row->record_id),
                ])
            ->result($examined, ['disagreeing_invoices' => $affected, 'invoices_examined' => $examined]);
    }
}
