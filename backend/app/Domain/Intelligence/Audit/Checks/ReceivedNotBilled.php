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
 * Purchases that arrived and no supplier bill covers.
 *
 * The twin of the sales side, and the one that hides a debt: until the bill is entered, what the
 * business owes for these goods is in no payables figure.
 */
final class ReceivedNotBilled extends CompanyCheck
{
    public function key(): string
    {
        return 'received_not_billed';
    }

    public function title(): array
    {
        return self::said('Purchases received and not billed', 'مشتريات استُلِمت ولم تُسجَّل فاتورتها');
    }

    public function method(): array
    {
        return self::said(
            'Purchase orders confirmed in the period that Odoo still marks as waiting for a bill are reported when it also records a receipt against them beyond what was billed. The missing part is valued at the order\'s own price before tax.',
            'تُذكَر طلبات الشراء المؤكَّدة خلال المدة التي ما زال أودو يعدّها بانتظار فاتورة إذا كان قد سجّل عليها استلاماً يزيد على المفوتر. ويُقيَّم الجزء الناقص بسعر الطلب نفسه قبل الضريبة.',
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
            'Ask the supplier for the bill and enter it in Odoo against the order. Until then the amount is owed and no payables figure includes it, which matters most at the end of a period.',
            'اطلب الفاتورة من المورّد وأدخلها في أودو على الطلب. وإلى ذلك الحين يبقى المبلغ مستحقاً ولا يشمله أي رقم للذمم الدائنة، وأهم ما يكون ذلك في نهاية الفترة.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::PURCHASES_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('purchase_orders', 'purchase_order_lines', 'invoices')) {
            return self::unread(
                'Purchase orders, their lines and bills are all needed to find a missing bill, and one of them has never been synchronised.',
                'يحتاج اكتشاف فاتورة شراء ناقصة إلى طلبات الشراء وسطورها والفواتير معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $orders = OrderBook::purchases($books);
        $examined = $orders->confirmed()->count();

        if ($examined === 0) {
            return self::nothing('No purchase order was confirmed in this period.', 'لم يُؤكَّد أي طلب شراء في هذه الفترة.');
        }

        $waiting = $orders->confirmed()->where('o.invoice_status', 'to invoice');

        return (new Suspects($books))
            ->add('received_and_not_billed', 'purchase_order', self::said(
                'Goods or services were received on this order and no bill covers them.',
                'استُلِمت على هذا الطلب بضائع أو خدمات ولا تغطيها فاتورة.',
            ), (clone $waiting)
                ->joinSub($orders->linesWhere('x.moved - x.invoiced', 'x.moved > x.invoiced'), 'open', 'open.order_id', '=', 'o.id')
                ->selectRaw('o.id as record_id, o.odoo_id, o.name as reference, o.partner_odoo_id as party_odoo_id, '.OrderBook::dated())
                ->selectRaw('open.worth as amount, o.currency_code as currency, open.lines, open.quantity'),
                static fn (object $row): array => [
                    'values' => Fact::held([
                        Fact::count('Lines with something left to bill', 'سطور بقي فيها ما يُفوتَر', $row->lines),
                        Fact::quantity('Received and not billed', 'المستلَم غير المفوتر', $row->quantity),
                        Fact::money('At the order\'s price', 'بسعر الطلب', $row->amount, (string) $row->currency),
                    ]),
                    'link' => Link::purchaseOrder($row->record_id),
                ])
            ->result($examined, [
                'orders_examined' => $examined,
                'orders_waiting_for_a_bill' => $waiting->count(),
            ]);
    }
}
