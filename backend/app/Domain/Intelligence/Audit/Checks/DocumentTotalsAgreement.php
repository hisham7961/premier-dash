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
use App\Models\AccountingEntryLine;
use App\Models\InvoiceItem;

/**
 * A document's total, against its own parts and its own lines.
 *
 * This is arithmetic about one document, so a down payment and its deduction are both counted: they
 * are lines of the document whatever they are to a sales report.
 *
 * Only the lines that name a product are copied from Odoo, so a document that also has a free-text
 * line cannot be added up here. Its ledger lines give it away, since every line of the document is
 * one of those: a line there that is no product, no tax and no customer or supplier balance is a
 * line this platform does not hold. Such a document is compared by its totals only, and counted.
 */
final class DocumentTotalsAgreement extends CompanyCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'document_totals_agreement';
    }

    public function title(): array
    {
        return self::said('Document totals match their lines', 'مطابقة إجمالي المستند لسطوره');
    }

    public function method(): array
    {
        return self::said(
            'Every posted sales and purchase document in the period is added up twice, in its own currency: its untaxed amount and its tax against its total, and the lines it is made of against its untaxed amount. The second allows one smallest currency unit for each line, because Odoo rounds line by line.',
            'يُجمَع كل مستند بيع وشراء مُرحَّل في المدة مرتين بعملته نفسها: مبلغه قبل الضريبة مع ضريبته في مقابل إجماليه، ثم السطور التي يتكون منها في مقابل مبلغه قبل الضريبة. ويُسمَح في الثانية بأصغر وحدة من العملة عن كل سطر لأن أودو يقرّب سطراً سطراً.',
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
            'Open the document in Odoo and compare its lines with its total. If they agree there, run a full synchronisation of the documents and their lines, because this copy is missing part of it. If they do not, the document needs correcting in Odoo.',
            'افتح المستند في أودو وقارن سطوره بإجماليه. فإن اتفقا هناك فشغّل مزامنة كاملة للمستندات وسطورها، لأن هذه النسخة ينقصها جزء منه. وإن اختلفا فالمستند يحتاج تصحيحاً في أودو.',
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
                'Invoices have never been synchronised, so their totals cannot be added up.',
                'لم تُزامَن الفواتير قط، فلا يمكن جمع إجمالياتها.',
            );
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')->where('i.state', 'posted');
        $examined = (clone $documents)->count();

        if ($examined === 0) {
            return self::nothing('No document was posted in this period.', 'لم يُرحَّل أي مستند في هذه الفترة.');
        }

        $header = (clone $documents)
            ->whereRaw('abs(i.amount_untaxed::numeric + i.amount_tax::numeric - i.amount_total::numeric) > ?', [self::TOLERANCE])
            ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
            ->selectRaw('i.amount_untaxed::numeric + i.amount_tax::numeric - i.amount_total::numeric as amount, i.currency_code as currency')
            ->selectRaw('i.amount_untaxed::numeric + i.amount_tax::numeric as parts, i.amount_total as stated');

        $suspects = (new Suspects($books))->add('total_differs_from_its_parts', 'invoice', self::said(
            'The total of this document is not its untaxed amount plus its tax.',
            'إجمالي هذا المستند لا يساوي مبلغه قبل الضريبة مضافاً إليه ضريبته.',
        ), $header, self::describe('Untaxed amount plus tax', 'المبلغ قبل الضريبة مع الضريبة', 'Total on the document', 'الإجمالي على المستند'));

        $compared = 0;

        if ($books->hasRead('invoice_items', 'ledger_lines', 'invoice_taxes')) {
            // What the document holds that this platform copied no line for.
            $unknown = AccountingEntryLine::whereKindIsNot(
                $books->table('accounting_entry_lines', 'l'),
                [AccountingEntryLine::RECEIVABLE_TYPE, AccountingEntryLine::PAYABLE_TYPE],
                'l.account_type',
            )
                ->whereColumn('l.invoice_id', 'i.id')
                ->whereNull('l.product_odoo_id')
                ->whereNotExists($books->table('invoice_taxes', 't')
                    ->selectRaw('1')
                    ->whereColumn('t.invoice_id', 'i.id')
                    ->whereColumn('t.odoo_id', 'l.odoo_id'))
                ->selectRaw('1');

            $lines = InvoiceItem::commercialLineCondition($books->table('invoice_items', 'f'), 'f.display_type')
                ->selectRaw('f.invoice_id, sum(f.price_subtotal::numeric) as lines_total, count(*) as lines_held')
                ->groupBy('f.invoice_id');

            $added = (clone $documents)
                ->joinSub($lines, 'items', 'items.invoice_id', '=', 'i.id')
                ->whereExists($books->table('accounting_entry_lines', 'held')->selectRaw('1')->whereColumn('held.invoice_id', 'i.id'))
                ->whereNotExists($unknown);

            $compared = (clone $added)->count();

            $suspects->add('lines_differ_from_untaxed', 'invoice', self::said(
                'The lines of this document do not add up to its untaxed amount.',
                'سطور هذا المستند لا يساوي مجموعها مبلغه قبل الضريبة.',
            ), $added
                ->whereRaw('abs(items.lines_total - i.amount_untaxed::numeric) > items.lines_held * '
                    .'power(10::numeric, -coalesce((select min(c.decimal_places) from currencies c where c.code = i.currency_code), 3))')
                ->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
                ->selectRaw('items.lines_total - i.amount_untaxed::numeric as amount, i.currency_code as currency')
                ->selectRaw('items.lines_total as parts, i.amount_untaxed as stated'),
                self::describe('Sum of its lines', 'مجموع سطوره', 'Untaxed amount on the document', 'المبلغ قبل الضريبة على المستند'));
        }

        return $suspects->result($examined, [
            'documents_examined' => $examined,
            'documents_added_up_line_by_line' => $compared,
        ], [self::unjudged(
            $examined - $compared,
            'Documents compared by their totals only. This platform copies the lines that name a product, and these have another kind of line or no copied line at all.',
            'مستندات قورنت بإجمالياتها فقط. تنسخ المنصة السطور التي تسمّي منتجاً، وفي هذه المستندات سطور من نوع آخر أو لا سطر منسوخاً لها.',
        )]);
    }

    private static function describe(string $parts, string $partsAr, string $stated, string $statedAr): \Closure
    {
        return static fn (object $row): array => [
            'values' => [
                Fact::money($parts, $partsAr, $row->parts, (string) $row->currency),
                Fact::money($stated, $statedAr, $row->stated, (string) $row->currency),
            ],
            'link' => Link::invoice($row->record_id),
        ];
    }
}
