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
use Illuminate\Support\Facades\DB;

/**
 * Goods that were invoiced and never seen to leave.
 *
 * An invoice counts as revenue on its own day, whether or not the goods have gone. Being paid before
 * sending is ordinary in many trades, so this puts the orders in front of somebody and says nothing
 * of whether the revenue was early.
 */
final class InvoicedNotDelivered extends CompanyCheck
{
    /** Longer than goods are usually on their way. */
    private const ON_THE_WAY_DAYS = 30;

    public function key(): string
    {
        return 'invoiced_not_delivered';
    }

    public function title(): array
    {
        return self::said('Sales invoiced and not delivered', 'مبيعات فُوتِرت ولم تُسلَّم');
    }

    public function method(): array
    {
        return self::said(
            'The goods Odoo records as invoiced on each sales order confirmed in the period are compared, line by line, with those it records as delivered. What was invoiced and not delivered is valued at the order\'s own price before tax. Services, recurring orders and anything invoiced beyond the order are left out, and orders of the last '.self::ON_THE_WAY_DAYS.' days are only counted.',
            'تُقارَن سطراً سطراً البضائع التي يسجّلها أودو مفوترةً على كل طلب بيع مؤكَّد خلال المدة بما يسجّله مسلَّماً منها. ويُقيَّم ما فُوتِر ولم يُسلَّم بسعر الطلب نفسه قبل الضريبة. وتُستبعد الخدمات والطلبات المتكررة وما فُوتِر زيادةً على الطلب، وتُعَدّ طلبات آخر '.self::ON_THE_WAY_DAYS.' يوماً ولا تُذكَر.',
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
            'See in Odoo what became of the goods. If they left, record the delivery. If they came back, issue the credit note. If they are still with you and the invoice is posted, its revenue was counted before they left: ask your accountant whether to defer it.',
            'تحقق في أودو مما صارت إليه البضاعة. فإن خرجت فسجّل التسليم. وإن عادت فأصدر الإشعار الدائن. وإن كانت ما زالت لديك والفاتورة مُرحَّلة فقد احتُسب إيرادها قبل خروجها: اسأل محاسبك هل يلزم تأجيله.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('sales_orders', 'sales_order_lines', 'products')) {
            return self::unread(
                'Sales orders, their lines and the list of products are all needed to tell which goods were delivered, and one of them has never been synchronised.',
                'تحتاج معرفة ما سُلِّم من البضائع إلى طلبات البيع وسطورها وقائمة الأصناف معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $orders = OrderBook::sales($books);
        $confirmed = $orders->confirmed()->whereRaw('o.is_subscription is not true');
        $examined = (clone $confirmed)->whereExists(self::has($orders->goods()))->count();

        if ($examined === 0) {
            return self::nothing(
                'No goods were sold in this period on an order other than a recurring one.',
                'لم تُبَع في هذه الفترة بضائع على طلب غير متكرر.',
            );
        }

        // A company that keeps no deliveries in Odoo would otherwise have every sale of its reported.
        if (DB::query()->fromSub($orders->goods(), 'x')->where('x.moved', '<>', 0)->doesntExist()) {
            return CheckResult::notChecked(self::said(
                'Not one delivery of goods is recorded on this company\'s orders, so nothing can be concluded from an order without one.',
                'لا يوجد على طلبات هذه الشركة تسليم مسجَّل لأي بضاعة، فلا يُستنتج شيء من طلب بلا تسليم.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        // What was invoiced beyond the order has a check of its own, and is not counted twice.
        $unsent = (clone $confirmed)->joinSub(
            $orders->linesWhere('least(x.invoiced, x.ordered) - x.moved', 'x.ordered > 0 and least(x.invoiced, x.ordered) > x.moved', $orders->goods()),
            'unsent', 'unsent.order_id', '=', 'o.id',
        );
        $new = OrderBook::day()." > '{$books->today()}'::date - ".self::ON_THE_WAY_DAYS;

        return (new Suspects($books))
            ->add('invoiced_and_not_delivered', 'order', self::said(
                'More goods were invoiced on this order than are recorded as delivered.',
                'فُوتِر على هذا الطلب من البضائع أكثر مما هو مسجَّل مسلَّماً.',
            ), (clone $unsent)->whereRaw("not ({$new})")
                ->selectRaw('o.id as record_id, o.odoo_id, o.name as reference, o.partner_odoo_id as party_odoo_id, '.OrderBook::dated())
                ->selectRaw('unsent.worth as amount, o.currency_code as currency, unsent.lines, unsent.quantity'),
                static fn (object $row): array => [
                    'values' => Fact::held([
                        Fact::count('Lines with goods still to deliver', 'سطور بقي فيها ما يُسلَّم', $row->lines),
                        Fact::quantity('Invoiced and not delivered', 'المفوتر غير المسلَّم', $row->quantity),
                        Fact::money('At the order\'s price', 'بسعر الطلب', $row->amount, (string) $row->currency),
                    ]),
                    'link' => Link::order($row->record_id),
                ])
            ->result($examined, ['orders_examined' => $examined], [
                self::unjudged(
                    (clone $unsent)->whereRaw($new)->count(),
                    'Orders of the last '.self::ON_THE_WAY_DAYS.' days whose goods may still be on their way.',
                    'طلبات من آخر '.self::ON_THE_WAY_DAYS.' يوماً قد تكون بضاعتها ما زالت في الطريق.',
                ),
                self::unjudged(
                    (clone $confirmed)->whereExists(self::has($orders->ofUnknownKind(), 'x.ordered > 0 and x.invoiced > x.moved'))->count(),
                    'Orders with a product that is not in the copied list, so it is not known whether goods or a service were invoiced.',
                    'طلبات فيها صنف غير موجود في القائمة المنسوخة، فلا يُعرَف أبضاعة فُوتِرت أم خدمة.',
                ),
            ]);
    }

    /** Has the order being read a line like this? */
    private static function has(Builder $lines, string $like = 'true'): Builder
    {
        return DB::query()->fromSub($lines, 'x')->selectRaw('1')->whereColumn('x.order_id', 'o.id')->whereRaw($like);
    }
}
