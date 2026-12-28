<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\WhatALineBrought as Line;
use App\Domain\Intelligence\Told\WhatAnOrderLeaves as Kind;
use App\Domain\Intelligence\ValueType;

/**
 * What orders of stores came to in the end, and what each kind of cost of them was. All of it belongs to the order: what
 * was given back three weeks later is taken off the day the order was placed. `Economics\Contribution` puts them together.
 */
final class OfWhatIsLeft implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_COMMERCE;

    private const GROUP = 'stores';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $left = ToldSources::STORE_LEFT;
        $sum = static fn (string $kind): string => "sum(f.amount) filter (where f.kind = '{$kind}')";
        $count = static fn (string $kind, string $more = ''): string => "count(*) filter (where f.kind = '{$kind}'{$more})";
        $sale = self::unlessUntold('line', $count(Kind::SALE, ' and f.amount is null'), $count(Kind::SALE), doubts: ['tax' => $count(Kind::SALE, ' and f.untaxed'), 'returned' => $count(Kind::SALE, ' and f.assumed')]);
        $cost = static fn (string $what, string $kind, array $doubts = []): array => self::unlessUntold($what, $count($kind, ' and f.amount is null'), $count($kind), doubts: $doubts)
            + ['taxBasis' => 'net', 'higherIsBetter' => false, 'alsoNeeds' => [Permissions::FINANCE_VIEW_PROFIT]];

        return [
            self::read('store_sales_kept', ['en' => 'Sold in stores after returns', 'ar' => 'مبيعات المتاجر بعد المرتجع'], [
                'en' => 'The orders placed in these days without tax and without what was given back of them, whenever that was. Cash at the door that was never paid, because the parcel came back, was never sold.',
                'ar' => 'طلبات هذه الأيام دون الضريبة ودون ما أُعيد منها، متى كانت الإعادة. وما كان سيُدفع عند التسليم ثم عاد طرده لم يُبع أصلاً.',
            ], $left, ValueType::MONEY, $sum(Kind::SALE), $sale + ['taxBasis' => 'net']),
            self::read('store_given_back_of_orders', ['en' => 'Given back of these orders', 'ar' => 'ما أُعيد من هذه الطلبات'], [
                'en' => 'What was given back of the orders placed in these days, without tax, whichever day it was given back. What was given back in these days, of whichever order, is another figure.',
                'ar' => 'ما أُعيد من طلبات هذه الأيام دون الضريبة، أياً كان يوم الإعادة. أما ما أُعيد في هذه الأيام من أي طلب فرقم آخر.',
            ], $left, ValueType::MONEY, $sum(Kind::GIVEN_BACK), ['taxBasis' => 'net', 'higherIsBetter' => false]),
            self::read('store_orders_with_cost', ['en' => 'Orders whose goods have a known cost', 'ar' => 'طلبات تُعرف تكلفة بضاعتها'], [
                'en' => 'Orders of which every line has a cost, told by the store or taken from the books.',
                'ar' => 'الطلبات التي لكل بند فيها تكلفة، يذكرها المتجر أو تؤخذ من الدفاتر.',
            ], $left, ValueType::COUNT, $count(Kind::SALE, ' and f.costed')),
            self::read('store_goods_cost', ['en' => 'Cost of the goods of these orders', 'ar' => 'تكلفة بضاعة هذه الطلبات'], [
                'en' => 'What the goods cost that were sold, but for those that came back into stock and were refunded: the cost the store tells with the line, and where it tells none the cost of the article in the books today. An order with one line without a cost is left out and counted as not known.',
                'ar' => 'تكلفة ما بيع إلا ما عاد إلى المخزون وأُعيد ثمنه: التكلفة التي يذكرها المتجر مع البند، وإلا فتكلفة الصنف في الدفاتر اليوم. والطلب الذي فيه بند بلا تكلفة يُترك خارج الرقم ويُعدّ غير معروف.',
            ], $left, ValueType::MONEY, $sum(Kind::GOODS), $cost('goods', Kind::GOODS, ['goods_assumed' => $count(Kind::GOODS, ' and f.assumed')])),
            self::read('store_payment_fees', ['en' => 'Cost of taking the payments', 'ar' => 'تكلفة استلام المدفوعات'], [
                'en' => 'What payment companies kept of the payments of these orders, or a carrier for taking the cash, once its settlement says it. Without the tax on it.',
                'ar' => 'ما احتجزته شركات الدفع من مدفوعات هذه الطلبات، أو شركة التوصيل مقابل التحصيل متى ذكره كشفها، دون الضريبة عليه.',
            ], $left, ValueType::MONEY, $sum(Kind::PAYMENT_FEE), $cost('payment_fee', Kind::PAYMENT_FEE)),
            self::read('store_marketplace_fees', ['en' => 'Kept by marketplaces', 'ar' => 'ما احتجزته الأسواق'], [
                'en' => 'Commission and other fees marketplaces took off these orders in their settlements. Of an order in no settlement yet it is not known.',
                'ar' => 'العمولة والرسوم الأخرى التي اقتطعتها الأسواق من هذه الطلبات في كشوفها. وما لم يدخل في كشف بعد فغير معروف.',
            ], $left, ValueType::MONEY, $sum(Kind::MARKETPLACE_FEE), $cost('marketplace_fee', Kind::MARKETPLACE_FEE)),
            self::read('store_delivery_cost', ['en' => 'Cost of sending the orders', 'ar' => 'تكلفة إرسال الطلبات'], [
                'en' => 'What carriers and marketplaces charge for sending these orders. What the customer paid for delivery is part of the sale.',
                'ar' => 'ما تتقاضاه شركات التوصيل والأسواق مقابل إرسال هذه الطلبات. أما ما دفعه العميل مقابل التوصيل فجزء من البيع.',
            ], $left, ValueType::MONEY, $sum(Kind::DELIVERY), $cost('delivery', Kind::DELIVERY)),
            self::read('store_way_back_cost', ['en' => 'Cost of what came back', 'ar' => 'تكلفة ما عاد'], [
                'en' => 'What carriers charge for bringing parcels of these orders back.',
                'ar' => 'ما تتقاضاه شركات التوصيل مقابل إعادة طرود هذه الطلبات.',
            ], $left, ValueType::MONEY, $sum(Kind::WAY_BACK), $cost('way_back', Kind::WAY_BACK)),
            self::read('store_lost_to_disputes', ['en' => 'Lost to disputes of these orders', 'ar' => 'خسائر الاعتراضات على هذه الطلبات'], [
                'en' => 'What the banks of customers took back for good of the payments of these orders, less what came back of it, and what the payment companies charged for the disputes. Of one that is not over it is not known. It is no return: the goods are gone, and the tax of the sale is still owed.',
                'ar' => 'ما استعادته بنوك العملاء نهائياً من مدفوعات هذه الطلبات بعد خصم ما عاد منه، مع ما تقاضته شركات الدفع عن الاعتراضات. والاعتراض الذي لم يُحسم بعد لا تُعرف خسارته. وليس هذا مرتجعاً، فالبضاعة لم تعد وضريبة البيع ما زالت مستحقة.',
            ], $left, ValueType::MONEY, $sum(Kind::DISPUTE), $cost('dispute', Kind::DISPUTE)),
            ...self::ofArticles(),
        ];
    }

    /** @return list<MetricDefinition> what the articles brought, by the lines of the orders */
    private static function ofArticles(): array
    {
        $sold = ToldSources::STORE_SOLD;
        $line = static fn (string $kind, string $more = ''): string => "count(*) filter (where f.kind = '{$kind}'{$more})";
        $taxes = ['tax' => $line(Line::SOLD, ' and f.untaxed'), 'tax_shared' => $line(Line::SOLD, ' and f.assumed')];
        $brought = self::unlessUntold('line', $line(Line::SOLD, ' and f.amount is null'), $line(Line::SOLD), doubts: $taxes) + ['taxBasis' => 'net'];
        $cost = self::unlessUntold('cost', $line(Line::COST, ' and f.amount is null'), $line(Line::COST), doubts: ['cost_of_books' => $line(Line::COST, ' and f.assumed')]);
        $gained = self::unlessUntold('cost', $line(Line::COST, ' and f.amount is null'), $line(Line::COST), doubts: ['cost_of_books' => $line(Line::COST, ' and f.assumed'), ...$taxes]);
        $profit = ['taxBasis' => 'net', 'alsoNeeds' => [Permissions::FINANCE_VIEW_PROFIT]];
        $ofProfit = "sum(case when f.kind = 'sold' then f.amount else -f.amount end) filter (where f.costed)";

        return [
            self::read('store_article_sales', ['en' => 'Sold of articles after returns', 'ar' => 'مبيعات الأصناف بعد المرتجع'], [
                'en' => 'What the lines of the orders of these days came to without tax, after their part of every reduction and without the pieces that came back and were refunded. Shipping is no part of it, and a refund that names no piece stays on its order.',
                'ar' => 'ما بلغته بنود طلبات هذه الأيام دون الضريبة، بعد نصيبها من كل تخفيض ودون القطع التي عادت وأُعيد ثمنها. ولا يدخل فيها التوصيل، وما أُعيد من مال دون ذكر القطعة يبقى على طلبه.',
            ], $sold, ValueType::MONEY, "sum(f.amount) filter (where f.kind = 'sold')", $brought),
            self::read('store_article_sales_with_cost', ['en' => 'Sold of articles with a known cost', 'ar' => 'مبيعات الأصناف المعروفة تكلفتها'], [
                'en' => 'The part of it whose lines have a cost, told by the store or taken from the books.', 'ar' => 'الجزء الذي لبنوده تكلفة، يذكرها المتجر أو تؤخذ من الدفاتر.',
            ], $sold, ValueType::MONEY, "sum(f.amount) filter (where f.kind = 'sold' and f.costed)", $brought),
            self::read('store_article_cost', ['en' => 'Cost of the articles sold', 'ar' => 'تكلفة الأصناف المباعة'], [
                'en' => 'The cost the store tells with a line, or of the article in the books today, for all pieces but those that came back fit for sale and were refunded.', 'ar' => 'التكلفة التي يذكرها المتجر مع البند، أو تكلفة الصنف في الدفاتر اليوم، لكل القطع إلا ما عاد صالحاً للبيع وأُعيد ثمنه.',
            ], $sold, ValueType::MONEY, "sum(f.amount) filter (where f.kind = 'cost')", $cost + $profit + ['higherIsBetter' => false]),
            self::read('store_article_profit', ['en' => 'Gross profit of the articles', 'ar' => 'مجمل ربح الأصناف'], [
                'en' => 'What lines with a known cost brought over the cost of their goods. Fees, delivery and advertising are not taken off: what is left after those is another figure.', 'ar' => 'ما زاد من قيمة البنود المعروفة تكلفتها على تكلفة بضاعتها. ولا تُخصم الرسوم والتوصيل والإعلان، فالمتبقي بعدها رقم آخر.',
            ], $sold, ValueType::MONEY, $ofProfit, $gained + $profit),
            self::ratio('store_article_margin', ['en' => 'Gross margin of the articles', 'ar' => 'هامش مجمل ربح الأصناف'], [
                'en' => 'Gross profit out of a hundred of what the same lines brought.', 'ar' => 'مجمل الربح من كل مئة مما جاءت به البنود نفسها.',
            ], $sold, ValueType::PERCENT, ['store_article_profit', 'store_article_sales_with_cost'], ['alsoNeeds' => [Permissions::FINANCE_VIEW_PROFIT]]),
            self::read('store_article_pieces', ['en' => 'Pieces sold of articles', 'ar' => 'القطع المباعة من الأصناف'], [
                'en' => 'Pieces in the orders of these days, before anything came back.', 'ar' => 'القطع في طلبات هذه الأيام قبل أي مرتجع.',
            ], $sold, ValueType::DECIMAL, 'coalesce(sum(f.pieces), 0)'),
            self::read('store_article_pieces_back', ['en' => 'Pieces of these orders that came back', 'ar' => 'القطع العائدة من هذه الطلبات'], [
                'en' => 'Of the pieces sold in these days, those that came back until today.', 'ar' => 'ما عاد حتى اليوم من القطع المباعة في هذه الأيام.',
            ], $sold, ValueType::DECIMAL, 'coalesce(sum(f.pieces_back), 0)', ['higherIsBetter' => false]),
            self::read('store_article_pieces_given_back', ['en' => 'Pieces of these orders whose money was given back', 'ar' => 'القطع التي أُعيد ثمنها من هذه الطلبات'], [
                'en' => 'Of the pieces sold in these days, those that came back and whose money was given back until today. One that was exchanged, or whose money is still waited for, is not among them.', 'ar' => 'ما عاد من القطع المباعة في هذه الأيام وأُعيد ثمنه حتى اليوم. ولا يدخل فيه ما استُبدل ولا ما لم يُعد ثمنه بعد.',
            ], $sold, ValueType::DECIMAL, 'coalesce(sum(f.pieces_out), 0)', ['higherIsBetter' => false]),
            self::ratio('store_article_back_rate', ['en' => 'Pieces that came back out of a hundred', 'ar' => 'القطع العائدة من كل مئة'], [
                'en' => 'Of a hundred pieces sold in these days, how many came back until today.', 'ar' => 'كم عاد حتى اليوم من كل مئة قطعة بيعت في هذه الأيام.',
            ], $sold, ValueType::PERCENT, ['store_article_pieces_back', 'store_article_pieces'], ['higherIsBetter' => false]),
        ];
    }
}
