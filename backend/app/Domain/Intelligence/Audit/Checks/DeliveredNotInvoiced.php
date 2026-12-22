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
 * Sales that left the business and have no invoice for them.
 *
 * Odoo's own record is read, not re-derived: the order says it is still to invoice, and its lines
 * say how much was delivered and how much was invoiced. An order still to invoice with nothing
 * delivered is ordinary business and is counted, not reported. A recurring order is billed on its
 * own calendar and has a check of its own.
 */
final class DeliveredNotInvoiced extends CompanyCheck
{
    public function key(): string
    {
        return 'delivered_not_invoiced';
    }

    public function title(): array
    {
        return self::said('Sales delivered and not invoiced', 'مبيعات سُلِّمت ولم تُفوتَر');
    }

    public function method(): array
    {
        return self::said(
            'Sales orders confirmed in the period that Odoo still marks as to invoice are reported when it also records a delivery against them beyond what was invoiced. The missing part is valued at the order\'s own price before tax. Recurring orders are left out.',
            'تُذكَر طلبات البيع المؤكَّدة خلال المدة التي ما زال أودو يعدّها بانتظار الفوترة إذا كان قد سجّل عليها تسليماً يزيد على المفوتر. ويُقيَّم الجزء الناقص بسعر الطلب نفسه قبل الضريبة. وتُستبعد الطلبات المتكررة.',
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
            'Create the invoice from the order in Odoo, or record the return if the goods came back. Where the customer is invoiced once a month, check that the next invoice will include this order.',
            'أنشئ الفاتورة من الطلب في أودو، أو سجّل الإرجاع إن عادت البضاعة. وإذا كان العميل يُفوتَر مرة في الشهر فتحقق من أن الفاتورة القادمة ستشمل هذا الطلب.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('sales_orders', 'sales_order_lines', 'invoices')) {
            return self::unread(
                'Sales orders, their lines and invoices are all needed to find a missing invoice, and one of them has never been synchronised.',
                'يحتاج اكتشاف فاتورة ناقصة إلى طلبات البيع وسطورها والفواتير معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $orders = OrderBook::sales($books);
        $confirmed = $orders->confirmed()->whereRaw('o.is_subscription is not true');
        $examined = (clone $confirmed)->count();

        if ($examined === 0) {
            return self::nothing(
                'No sales order other than recurring ones was confirmed in this period.',
                'لم يُؤكَّد في هذه الفترة أي طلب بيع غير متكرر.',
            );
        }

        $waiting = (clone $confirmed)->where('o.invoice_status', 'to invoice');
        $delivered = (clone $waiting)
            ->joinSub($orders->linesWhere('x.moved - x.invoiced', 'x.moved > x.invoiced'), 'open', 'open.order_id', '=', 'o.id');
        $found = (clone $delivered)->count();

        return (new Suspects($books))
            ->add('delivered_and_not_invoiced', 'order', self::said(
                'Goods or services were delivered on this order and have not been invoiced.',
                'سُلِّمت على هذا الطلب بضائع أو خدمات ولم تُفوتَر.',
            ), $delivered
                ->selectRaw('o.id as record_id, o.odoo_id, o.name as reference, o.partner_odoo_id as party_odoo_id, '.OrderBook::dated())
                ->selectRaw('open.worth as amount, o.currency_code as currency, open.lines, open.quantity'),
                static fn (object $row): array => [
                    'values' => Fact::held([
                        Fact::count('Lines with something left to invoice', 'سطور بقي فيها ما يُفوتَر', $row->lines),
                        Fact::quantity('Delivered and not invoiced', 'المسلَّم غير المفوتر', $row->quantity),
                        Fact::money('At the order\'s price', 'بسعر الطلب', $row->amount, (string) $row->currency),
                    ]),
                    'link' => Link::order($row->record_id),
                ])
            ->result($examined, [
                'orders_examined' => $examined,
                'orders_to_invoice' => (clone $waiting)->count(),
            ], [self::unjudged(
                (clone $waiting)->count() - $found,
                'Orders still to invoice on which nothing has been delivered beyond what was invoiced. They are not missing an invoice.',
                'طلبات بانتظار الفوترة لم يُسلَّم عليها ما يزيد على المفوتر، فلا تنقصها فاتورة.',
            )]);
    }
}
