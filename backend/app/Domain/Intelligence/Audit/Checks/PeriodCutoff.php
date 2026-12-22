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
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;

/**
 * Documents booked in a month other than the one they are dated in.
 *
 * The two sides are asked different questions on purpose. A supplier's bill arrives late, and
 * booking it in the next open month is the usual way to record it, so only a bill booked before its
 * own date is reported. The company writes its own invoices, and one booked in another month moves a
 * sale, and the tax on it, from one return to another.
 */
final class PeriodCutoff extends CompanyCheck
{
    public function key(): string
    {
        return 'period_cutoff';
    }

    public function title(): array
    {
        return self::said('Documents booked in the month they are dated', 'قيد المستندات في شهر تاريخها');
    }

    public function method(): array
    {
        return self::said(
            'The accounting month of every posted document in the period is compared with the month of its own date. An invoice or credit note issued by the company is reported when the two differ. A supplier\'s document is reported only when it is booked in a month before its own date.',
            'يُقارَن الشهر المحاسبي لكل مستند مُرحَّل في المدة بشهر تاريخه. وتُذكَر الفاتورة أو الإشعار الدائن الصادر عن الشركة متى اختلف الشهران. ولا يُذكَر مستند المورّد إلا إذا قُيِّد في شهر يسبق تاريخه.',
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
            'Compare the two dates with the delivery or the service itself in Odoo. If the document belongs to the earlier month and that month is still open, correct the accounting date there. If it is closed, note which tax return the document was reported in.',
            'قارن التاريخين في أودو بتاريخ التسليم أو الخدمة نفسها. فإن كان المستند يخص الشهر الأسبق وكان ذلك الشهر مفتوحاً فصحّح التاريخ المحاسبي هناك. وإن كان مقفلاً فدوِّن الإقرار الضريبي الذي ظهر فيه المستند.',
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
                'Invoices have never been synchronised, so their dates cannot be compared.',
                'لم تُزامَن الفواتير قط، فلا يمكن مقارنة تواريخها.',
            );
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereNotNull('i.date');
        $examined = (clone $documents)->count();

        if ($examined === 0) {
            return self::nothing('No document was posted in this period.', 'لم يُرحَّل أي مستند في هذه الفترة.');
        }

        return (new Suspects($books))
            ->add('sale_booked_in_another_month', 'invoice', self::said(
                'This document is dated in one month and booked in another.',
                'هذا المستند مؤرَّخ في شهر ومقيَّد في شهر آخر.',
            ), self::rows((clone $documents)
                ->whereIn('i.move_type', Invoice::CUSTOMER_TYPES)
                ->whereRaw("date_trunc('month', i.date) <> date_trunc('month', i.invoice_date)")), self::describe())
            ->add('bill_booked_before_its_date', 'invoice', self::said(
                'This supplier document is booked in a month before the date it carries.',
                'مستند المورّد هذا مقيَّد في شهر يسبق التاريخ الذي يحمله.',
            ), self::rows((clone $documents)
                ->whereIn('i.move_type', Invoice::SUPPLIER_TYPES)
                ->whereRaw("date_trunc('month', i.date) < date_trunc('month', i.invoice_date)")), self::describe())
            ->result($examined, ['documents_examined' => $examined]);
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
            ->selectRaw('i.amount_total as amount, i.currency_code as currency, i.date as booked_on');
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => [
                Fact::date('Dated', 'تاريخ المستند', $row->on_date),
                Fact::date('Booked on', 'تاريخ القيد', $row->booked_on),
            ],
            'link' => Link::invoice($row->record_id),
        ];
    }
}
