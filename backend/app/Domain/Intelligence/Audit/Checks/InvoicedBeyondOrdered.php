<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\OrderBook;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;

/**
 * Orders on which the customer was invoiced for more than was ordered.
 *
 * Odoo keeps the invoiced quantity on the order line itself, net of credit notes, so nothing is
 * matched here by guesswork. A down payment is an order line of nought units that is invoiced once;
 * lines of nought are therefore left out, or every deposit in the business would be reported.
 */
final class InvoicedBeyondOrdered extends CompanyCheck
{
    public function key(): string
    {
        return 'invoiced_beyond_ordered';
    }

    public function title(): array
    {
        return self::said('Sales invoiced beyond the order', 'مبيعات فُوتِرت بأكثر من الطلب');
    }

    public function method(): array
    {
        return self::said(
            'On every sales order confirmed in the period, the quantity Odoo records as invoiced is compared with the quantity ordered, line by line. The excess is valued at the order\'s own price before tax. Lines ordered at nought, such as down payments, are left out.',
            'تُقارَن في كل طلب بيع مؤكَّد خلال المدة الكميةُ التي يسجّلها أودو مفوترةً بالكمية المطلوبة سطراً سطراً. وتُقيَّم الزيادة بسعر الطلب نفسه قبل الضريبة. وتُستبعد السطور المطلوبة بكمية صفر كالدفعات المقدمة.',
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
            'Compare the order with its invoices in Odoo. If the customer agreed to more, change the ordered quantity so that the order says so. If they were charged for more than they agreed to, issue a credit note in Odoo.',
            'قارن الطلب بفواتيره في أودو. فإن كان العميل قد وافق على الزيادة فعدّل الكمية المطلوبة ليقولها الطلب. وإن فُوتِر بأكثر مما وافق عليه فأصدر إشعاراً دائناً في أودو.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('sales_orders', 'sales_order_lines')) {
            return self::unread(
                'Sales orders and their lines have never been synchronised, so what was invoiced cannot be compared with what was ordered.',
                'لم تُزامَن طلبات البيع وسطورها قط، فلا يمكن مقارنة المفوتر بالمطلوب.',
            );
        }

        $orders = OrderBook::sales($books);
        $examined = $orders->confirmed()->count();

        if ($examined === 0) {
            return self::nothing('No sales order was confirmed in this period.', 'لم يُؤكَّد أي طلب بيع في هذه الفترة.');
        }

        return (new Suspects($books))
            ->add('invoiced_beyond_ordered', 'order', self::said(
                'More has been invoiced on this order than was ordered.',
                'فُوتِر على هذا الطلب أكثر مما طُلب.',
            ), $orders->confirmed()
                ->joinSub($orders->linesWhere('x.invoiced - x.ordered', 'x.ordered > 0 and x.invoiced > x.ordered'), 'excess', 'excess.order_id', '=', 'o.id')
                ->selectRaw('o.id as record_id, o.odoo_id, o.name as reference, o.partner_odoo_id as party_odoo_id, '.OrderBook::dated())
                ->selectRaw('excess.worth as amount, o.currency_code as currency, excess.lines, excess.quantity'),
                static fn (object $row): array => [
                    'values' => Fact::held([
                        Fact::count('Lines invoiced beyond what was ordered', 'سطور فُوتِرت بأكثر من المطلوب', $row->lines),
                        Fact::quantity('Quantity beyond the order', 'الكمية الزائدة على الطلب', $row->quantity),
                        Fact::money('At the order\'s price', 'بسعر الطلب', $row->amount, (string) $row->currency),
                    ]),
                    'link' => Link::order($row->record_id),
                ])
            ->result($examined, ['orders_examined' => $examined]);
    }
}
