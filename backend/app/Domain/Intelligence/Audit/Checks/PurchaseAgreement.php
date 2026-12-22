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
use Illuminate\Database\Query\Builder;

/**
 * What was ordered from a supplier, what arrived and what was billed.
 *
 * Billed beyond the order is reported for every line. Billed before anything arrived is asked only
 * of goods: a service is never received in Odoo unless somebody types a quantity, so the question
 * would report every service the business ever bought.
 *
 * The bill's price is not compared with the order's. Odoo links a bill line to its order line and
 * that link is not copied, and matching the two by product and amount would be a guess.
 */
final class PurchaseAgreement extends CompanyCheck
{
    public function key(): string
    {
        return 'purchase_agreement';
    }

    public function title(): array
    {
        return self::said('Purchases ordered, received and billed agree', 'اتفاق المطلوب والمستلَم والمفوتر في المشتريات');
    }

    public function method(): array
    {
        return self::said(
            'On every purchase order confirmed in the period, the quantity billed is compared line by line with the quantity ordered and, for goods, with the quantity received. The difference is valued at the order\'s own price before tax. Prices are not compared, because the link between a bill line and its order line is not copied from Odoo.',
            'تُقارَن في كل طلب شراء مؤكَّد خلال المدة الكميةُ المفوترة سطراً سطراً بالكمية المطلوبة، وفي البضائع بالكمية المستلَمة أيضاً. ويُقيَّم الفرق بسعر الطلب نفسه قبل الضريبة. ولا تُقارَن الأسعار لأن الربط بين سطر الفاتورة وسطر طلبها غير منسوخ من أودو.',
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
            'Compare the order, the receipt and the bill in Odoo. Ask the supplier for a credit note where they billed for more than was agreed, and hold the payment of a bill whose goods have not arrived until they do.',
            'قارن الطلب والاستلام والفاتورة في أودو. واطلب من المورّد إشعاراً دائناً حيث فوتر أكثر مما اتُّفق عليه، وأرجئ سداد فاتورة لم تصل بضاعتها حتى تصل.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::PURCHASES_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('purchase_orders', 'purchase_order_lines')) {
            return self::unread(
                'Purchase orders and their lines have never been synchronised, so what was billed cannot be compared with what was ordered.',
                'لم تُزامَن طلبات الشراء وسطورها قط، فلا يمكن مقارنة المفوتر بالمطلوب.',
            );
        }

        $orders = OrderBook::purchases($books);
        $examined = $orders->confirmed()->count();

        if ($examined === 0) {
            return self::nothing('No purchase order was confirmed in this period.', 'لم يُؤكَّد أي طلب شراء في هذه الفترة.');
        }

        $goods = $orders->lines()
            ->join('products as p', static fn ($join) => $join
                ->on('p.odoo_id', '=', 'l.product_odoo_id')
                ->on('p.odoo_connection_id', '=', 'l.odoo_connection_id'))
            ->whereRaw("coalesce(p.product_type, 'service') <> 'service'");

        return (new Suspects($books))
            ->add('billed_beyond_ordered', 'purchase_order', self::said(
                'The supplier has billed more on this order than was ordered.',
                'فوتر المورّد على هذا الطلب أكثر مما طُلب.',
            ), $this->rows($orders, $orders->linesWhere('x.invoiced - x.ordered', 'x.ordered > 0 and x.invoiced > x.ordered')),
                self::describe('Lines billed beyond what was ordered', 'سطور فُوتِرت بأكثر من المطلوب', 'Quantity beyond the order', 'الكمية الزائدة على الطلب'))
            ->add('billed_before_received', 'purchase_order', self::said(
                'The supplier has billed goods on this order that have not been received.',
                'فوتر المورّد على هذا الطلب بضاعة لم تُستلَم.',
            ), $this->rows($orders, $orders->linesWhere(
                'x.invoiced - x.moved', 'x.ordered > 0 and x.invoiced > x.moved and x.invoiced <= x.ordered', $goods,
            )), self::describe('Lines billed and not received', 'سطور فُوتِرت ولم تُستلَم', 'Quantity not received', 'الكمية غير المستلَمة'))
            ->result($examined, ['orders_examined' => $examined]);
    }

    private function rows(OrderBook $orders, Builder $lines): Builder
    {
        return $orders->confirmed()
            ->joinSub($lines, 'found', 'found.order_id', '=', 'o.id')
            ->selectRaw('o.id as record_id, o.odoo_id, o.name as reference, o.partner_odoo_id as party_odoo_id, '.OrderBook::dated())
            ->selectRaw('found.worth as amount, o.currency_code as currency, found.lines, found.quantity');
    }

    private static function describe(string $lines, string $linesAr, string $quantity, string $quantityAr): \Closure
    {
        return static fn (object $row): array => [
            'values' => Fact::held([
                Fact::count($lines, $linesAr, $row->lines),
                Fact::quantity($quantity, $quantityAr, $row->quantity),
                Fact::money('At the order\'s price', 'بسعر الطلب', $row->amount, (string) $row->currency),
            ]),
            'link' => Link::purchaseOrder($row->record_id),
        ];
    }
}
