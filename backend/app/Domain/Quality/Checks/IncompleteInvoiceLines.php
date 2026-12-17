<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

/**
 * Posted invoices whose lines do not add up to the invoice.
 *
 * Only posted invoices are compared. A draft invoice is a document somebody is still writing, and
 * its lines are allowed to disagree with its total; reporting those would fill this page with the
 * owner's own unfinished work.
 */
final class IncompleteInvoiceLines extends IncompleteLines
{
    public function key(): string
    {
        return 'incomplete_invoice_lines';
    }

    public function dataset(): string
    {
        return 'invoice lines';
    }

    public function affectedMetrics(): array
    {
        return ['invoiced_revenue_by_product', 'gross_margin', 'invoiced_quantity'];
    }

    protected function label(): string
    {
        return 'Incomplete invoice lines';
    }

    protected function labelAr(): string
    {
        return 'سطور فواتير ناقصة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Re-run the invoice lines step. If the gap persists, the invoice is older than '
                .'the imported line history: extend the backfill to the invoice date shown. Nothing '
                .'needs correcting in Odoo — the source is right and the mirror is short.',
            'ar' => 'أعد تشغيل خطوة سطور الفواتير. وإن بقي الفرق، فالفاتورة أقدم من تاريخ السطور '
                .'المستورد: مدِّد الاستيراد الرجعي إلى تاريخ الفاتورة المعروض. ولا شيء يحتاج تصحيحاً '
                .'في أودو — فالمصدر صحيح والمرآة ناقصة.',
        ];
    }

    protected function documentTable(): string
    {
        return 'invoices';
    }

    protected function lineTable(): string
    {
        return 'invoice_items';
    }

    protected function lineKey(): string
    {
        return 'invoice_id';
    }

    protected function totalColumn(): string
    {
        return 'amount_untaxed';
    }

    protected function noun(): string
    {
        return 'invoice';
    }

    protected function nounAr(): string
    {
        return 'فاتورة';
    }

    protected function states(): array
    {
        return ['posted'];
    }

    protected function stateColumn(): string
    {
        return 'state';
    }

    protected function dateColumn(): string
    {
        return 'invoice_date';
    }
}
