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
 * The payment status written on a document, against the balance written beside it.
 *
 * The list of invoices filters by the first and the receivables total adds up the second. Where the
 * two disagree, a bill is chased that was paid, or one is forgotten that was not.
 */
final class PaymentStatusAgreement extends CompanyCheck
{
    private const TOLERANCE = '0.0005';

    public function key(): string
    {
        return 'payment_status_agreement';
    }

    public function title(): array
    {
        return self::said('Payment status agrees with the amount due', 'اتساق حالة السداد مع المبلغ المستحق');
    }

    public function method(): array
    {
        return self::said(
            'Every posted document in the period with a total other than nought is read for two contradictions: marked paid, in payment or reversed while an amount is still due, and marked unpaid or part-paid while nothing is due.',
            'يُقرأ كل مستند مُرحَّل في المدة إجماليه غير الصفر بحثاً عن تناقضين: موسوم بأنه مدفوع أو قيد السداد أو معكوس ولا يزال عليه مبلغ مستحق، وموسوم بأنه غير مدفوع أو مدفوع جزئياً ولا شيء مستحق عليه.',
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
            'Open the document in Odoo and read its status and its amount due. If they agree there, run a full synchronisation of the documents. If they do not, undo the reconciliation of its payment in Odoo and make it again.',
            'افتح المستند في أودو واقرأ حالته والمبلغ المستحق عليه. فإن اتفقا هناك فشغّل مزامنة كاملة للمستندات. وإن اختلفا فألغِ تسوية دفعته في أودو ثم أعد إجراءها.',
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
                'Invoices have never been synchronised, so their payment status cannot be compared with what is due.',
                'لم تُزامَن الفواتير قط، فلا يمكن مقارنة حالة سدادها بالمستحق عليها.',
            );
        }

        $documents = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereRaw('i.amount_total::numeric <> 0');

        $total = (clone $documents)->count();
        $examined = (clone $documents)->whereNotNull('i.payment_state')->count();

        if ($examined === 0) {
            return self::nothing(
                'No posted document in this period states whether it was paid.',
                'لا يوجد في هذه الفترة مستند مُرحَّل يبيّن هل سُدِّد أم لا.',
            );
        }

        return (new Suspects($books))
            ->add('paid_with_an_amount_due', 'invoice', self::said(
                'This document is marked as settled and still has an amount due.',
                'هذا المستند موسوم بأنه مسدَّد ولا يزال عليه مبلغ مستحق.',
            ), self::rows((clone $documents)
                ->whereIn('i.payment_state', ['paid', 'in_payment', 'reversed'])
                ->whereRaw('abs(i.amount_residual::numeric) > ?', [self::TOLERANCE])), self::describe())
            ->add('nothing_due_and_not_marked_paid', 'invoice', self::said(
                'Nothing is due on this document and it is not marked as paid.',
                'لا شيء مستحقاً على هذا المستند وهو غير موسوم بالسداد.',
            ), self::rows((clone $documents)
                ->whereIn('i.payment_state', ['not_paid', 'partial'])
                ->whereRaw('abs(i.amount_residual::numeric) <= ?', [self::TOLERANCE])), self::describe())
            ->result($examined, ['documents_examined' => $examined], [self::unjudged(
                $total - $examined,
                'Documents on which Odoo recorded no payment status at all.',
                'مستندات لم يسجّل أودو عليها أي حالة سداد.',
            )]);
    }

    private static function rows(Builder $query): Builder
    {
        return $query->selectRaw('i.id as record_id, i.odoo_id, i.partner_odoo_id as party_odoo_id, i.name as reference, i.invoice_date as on_date')
            ->selectRaw('i.amount_total as amount, i.currency_code as currency, i.amount_residual as due');
    }

    private static function describe(): \Closure
    {
        return static fn (object $row): array => [
            'values' => [
                Fact::money('Total', 'الإجمالي', $row->amount, (string) $row->currency),
                Fact::money('Still due', 'المستحق', $row->due, (string) $row->currency),
            ],
            'link' => Link::invoice($row->record_id),
        ];
    }
}
