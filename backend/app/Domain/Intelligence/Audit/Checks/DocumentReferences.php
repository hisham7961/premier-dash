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
use Illuminate\Database\Query\Builder;

/**
 * Whether a document says who it is with, and a supplier's bill says which bill it is.
 *
 * Without a party a receivable cannot be chased and a tax return cannot list it. Without the
 * supplier's own number a bill cannot be matched to the paper, and the same paper can be entered
 * twice with nothing to notice it.
 */
final class DocumentReferences extends CompanyCheck
{
    public function key(): string
    {
        return 'document_references';
    }

    public function title(): array
    {
        return self::said('Documents name their party and their source', 'ذكر الطرف والمرجع على المستندات');
    }

    public function method(): array
    {
        return self::said(
            'Every posted invoice, bill and credit note in the period is read for a customer or supplier, and every bill and credit note received from a supplier for that supplier\'s own reference.',
            'تُقرأ كل فاتورة بيع وشراء وكل إشعار دائن مُرحَّل في المدة للتأكد من ذكر العميل أو المورّد، ويُقرأ كل ما ورد من مورّد من فواتير وإشعارات للتأكد من ذكر مرجع المورّد نفسه.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::CONFIRMED;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the document in Odoo and add the party, or the number printed on the supplier\'s own bill in the reference field. If the paper cannot be found, that is what to settle first.',
            'افتح المستند في أودو وأضف الطرف، أو الرقم المطبوع على فاتورة المورّد في خانة المرجع. وإن تعذّر العثور على الورقة فذلك أول ما يلزم حسمه.',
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
                'Invoices have never been synchronised, so their parties and references cannot be read.',
                'لم تُزامَن الفواتير قط، فلا يمكن قراءة أطرافها ومراجعها.',
            );
        }

        $posted = $books->during($books->table('invoices', 'i'), 'i.invoice_date')->where('i.state', 'posted');
        $documents = (clone $posted)->whereIn('i.move_type', ['out_invoice', 'out_refund', 'in_invoice', 'in_refund']);
        $examined = (clone $documents)->count();
        $receipts = (clone $posted)->whereIn('i.move_type', ['out_receipt', 'in_receipt'])->count();

        if ($examined === 0) {
            return self::nothing(
                'No invoice, bill or credit note was posted in this period.',
                'لم تُرحَّل في هذه الفترة فاتورة بيع أو شراء ولا إشعار دائن.',
            );
        }

        return (new Suspects($books))
            ->add('no_party', 'invoice', self::said(
                'This document names neither a customer nor a supplier.',
                'لا يسمّي هذا المستند عميلاً ولا مورّداً.',
            ), self::rows((clone $documents)->whereNull('i.partner_odoo_id')), self::describe())
            ->add('no_supplier_reference', 'invoice', self::said(
                'This document came from a supplier and does not carry that supplier\'s own reference.',
                'ورد هذا المستند من مورّد ولا يحمل مرجع المورّد نفسه.',
            ), self::rows((clone $documents)
                ->whereIn('i.move_type', ['in_invoice', 'in_refund'])
                ->whereNotNull('i.partner_odoo_id')
                ->whereRaw("btrim(coalesce(i.ref, '')) = ''")), self::describe())
            ->result($examined, ['documents_examined' => $examined], [self::unjudged(
                $receipts,
                'Receipts, which Odoo allows without a party, so none is expected of them.',
                'إيصالات يسمح أودو بها بلا طرف، فلا يُتوقَّع منها ذلك.',
            )]);
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
            ->selectRaw('i.amount_total as amount, i.currency_code as currency');
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => ['link' => Link::invoice($row->record_id)];
    }
}
