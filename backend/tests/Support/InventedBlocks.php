<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Blocks;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Told;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One invented answer of every block and every state, built from the classes of the contract.
 *
 * The web and the phone are tested against what this writes to `tests/Fixtures/enterprise/blocks`, and
 * `EveryBlockIsWrittenDownTest` fails when the two part. Nothing in it is anybody's: no company, product, amount or
 * day of it exists.
 */
final class InventedBlocks
{
    /** @var array<string, array{en: string, ar: string}> */
    private static array $lines = [];

    /** @return array<string, Told> by the name of its file */
    public static function all(): array
    {
        self::$lines = [];
        $told = [];

        foreach (self::blocks() as $block) {
            $told[$block->kind()] = self::told(new Answer([$block], Answer::READY, [self::shop(Covered::COMPLETE)], asOf: self::now(), method: self::say('method', 'Orders as each shop told them, returns on the day they were sent back.', 'الطلبات كما أبلغ عنها كل متجر، والمرتجعات في يوم إعادتها.')));
        }

        return [...$told, ...self::states()];
    }

    /** @return array<string, Told> */
    private static function states(): array
    {
        $figures = self::blocks()[0];
        $bank = new Covered(3, 'bank_movements', 8, self::say('bank', 'Example Bank, account ending 0000', 'بنك المثال، الحساب المنتهي بـ 0000'), Covered::STALE, '2026-06-01', '2026-11-28', CarbonImmutable::parse('2026-11-28 05:10:00', 'UTC'), null, self::say('bank_why', 'The bank has sent nothing for 23 days.', 'لم يرسل البنك شيئاً منذ 23 يوماً.'));

        return [
            'state_partial' => self::told(new Answer([$figures], Answer::PARTIAL, [self::shop(Covered::PARTIAL), $bank, new Covered(3, 'ad_days', null, self::say('ads', 'Advertising', 'الإعلانات'), Covered::UNAVAILABLE, why: self::say('ads_why', 'No advertising account is connected.', 'لا يوجد حساب إعلاني مربوط.'))],
                [self::say('gap_pos', 'Sales at the counter are not in these figures: no source tells of them.', 'مبيعات نقاط البيع ليست ضمن هذه الأرقام، فلا مصدر يذكرها.')],
                ['margin' => self::say('kept_back', 'Margin by product', 'هامش الربح حسب المنتج')], self::now())),
            'state_withheld' => self::told(new Answer([], Answer::WITHHELD, [self::shop(Covered::COMPLETE)], withheld: ['margin' => self::say('kept_back', 'Margin by product', 'هامش الربح حسب المنتج')], asOf: self::now())),
            'state_stale' => self::told(new Answer([$figures], Answer::STALE, [$bank], asOf: CarbonImmutable::parse('2026-11-28 05:10:00', 'UTC'))),
            'state_empty' => self::told(new Answer([], Answer::EMPTY, [self::shop(Covered::COMPLETE)], asOf: self::now())),
            'state_unavailable' => self::told(new Answer([self::leads()], Answer::UNAVAILABLE, [new Covered(3, 'store_orders', null, self::say('orders', 'Orders of a shop', 'طلبات المتاجر'), Covered::UNAVAILABLE, why: self::say('orders_why', 'No shop is connected to this company yet.', 'لم يُربط أي متجر بهذه الشركة بعد.'))])),
        ];
    }

    /** @return list<Block> one of every kind, `figures` first */
    private static function blocks(): array
    {
        return [
            new Blocks\Figures('sales', self::say('figures', 'Sales of the shops', 'مبيعات المتاجر'), [
                new Tile('ordered', self::say('ordered', 'Ordered', 'قيمة الطلبات'), self::kwd('184250.750'), self::kwd('160100.000'), self::percent('15.09'), true, ['12100.5', '13900', null, '15120.25', '14800', '17400.125', '18230'], '/enterprise/commerce?view=commerce.orders'),
                new Tile('returned', self::say('returned', 'Sent back', 'المرتجعات'), self::kwd('9120.400'), self::kwd('7110.000'), self::percent('28.28'), false),
                new Tile('orders', self::say('order_count', 'Orders', 'عدد الطلبات'), Metric::ok(1482), Metric::ok(1391), self::percent('6.54'), true),
                new Tile('margin', self::say('margin', 'Contribution', 'هامش المساهمة'), Metric::missing(Unavailable::NO_COST_BASIS, '212 of the 1,482 orders hold a product without a cost.', 'في 212 من أصل 1482 طلباً منتج بلا تكلفة مسجلة.')),
                new Tile('return_rate', self::say('return_rate', 'Share sent back', 'نسبة المرتجعات'), self::percent('4.95'), self::percent('4.44'), Unit::on(Metric::ok(BigDecimal::of('0.51')), Unit::POINTS), false),
                new Tile('expected', self::say('expected', 'Expected this month', 'المتوقع هذا الشهر'), Metric::range(Money::of('171000', 'KWD'), Money::of('198000', 'KWD'), 'From the last 12 months.', basisAr: 'استناداً إلى آخر 12 شهراً.')),
            ], self::say('figures_says', 'More orders than in the 30 days before, and more of them came back.', 'الطلبات أكثر من الثلاثين يوماً السابقة، والمرتجع منها أكثر أيضاً.')),
            new Blocks\Course('by_week', self::say('course', 'Ordered and sent back by week', 'الطلبات والمرتجعات أسبوعياً'), 'week', ['2026-11-02', '2026-11-09', '2026-11-16', '2026-11-23', '2026-11-30', '2026-12-07'], [
                ['key' => 'ordered', 'title' => self::say('ordered', 'Ordered', 'قيمة الطلبات'), 'values' => [self::kwd('38200.500'), self::kwd('41150.000'), Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The shop was not read in this week.', 'لم يُقرأ المتجر في هذا الأسبوع.'), self::kwd('61020.250'), self::kwd('44010.000'), Metric::estimated(Money::of('45900', 'KWD'), 'The week is not over.', basisAr: 'الأسبوع لم ينتهِ بعد.')]],
                ['key' => 'returned', 'title' => self::say('returned', 'Sent back', 'المرتجعات'), 'values' => [self::kwd('1900.000'), self::kwd('2110.500'), self::kwd('1800.000'), self::kwd('2400.000'), self::kwd('3020.900'), self::kwd('1210.000')]],
            ], [['day' => '2026-11-27', 'said' => self::say('mark', 'Sale of the season', 'تخفيضات الموسم'), 'link' => null]], [
                ['low' => '35000', 'high' => '43000'], ['low' => '36000', 'high' => '44000'], ['low' => '37000', 'high' => '45000'], ['low' => '45000', 'high' => '58000'], ['low' => '38000', 'high' => '47000'], ['low' => null, 'high' => null],
            ], self::say('course_says', 'The week of the sale was above what was expected.', 'أسبوع التخفيضات تجاوز المتوقع.')),
            new Blocks\Bars('by_product', self::say('bars', 'Products by contribution', 'المنتجات حسب هامش المساهمة'), self::say('margin', 'Contribution', 'هامش المساهمة'), [
                ['key' => 'p1', 'title' => 'Example Serum 30 ml', 'value' => self::kwd('12840.250'), 'beside' => self::percent('41.2'), 'link' => '/enterprise/commerce?view=commerce.products&product=1'],
                ['key' => 'p2', 'title' => 'كريم المثال للترطيب العميق للبشرة الجافة والحساسة 200 مل', 'value' => self::kwd('8100.000'), 'beside' => self::percent('28.9'), 'link' => null],
                ['key' => 'p3', 'title' => 'Example Cleanser', 'value' => Metric::missing(Unavailable::NO_COST_BASIS, 'This product has no cost.', 'لا تكلفة مسجلة لهذا المنتج.'), 'beside' => null, 'link' => null],
                ['key' => 'p4', 'title' => 'Example Gift Set', 'value' => self::kwd('-1320.500'), 'beside' => self::percent('-9.4'), 'link' => null],
            ], self::say('margin_share', 'Of net sales', 'من صافي المبيعات'), self::say('bars_rest', '38 more products are not shown.', '38 منتجاً آخر غير معروض.')),
            new Blocks\Shares('by_payment', self::say('shares', 'How the orders were paid', 'كيف دُفعت الطلبات'), self::kwd('184250.750'), [
                ['key' => 'card', 'title' => self::say('card', 'Card', 'بطاقة'), 'value' => self::kwd('110550.450'), 'share' => '60.00', 'link' => null],
                ['key' => 'cod', 'title' => self::say('cod', 'On delivery', 'عند الاستلام'), 'value' => self::kwd('55275.225'), 'share' => '30.00', 'link' => null],
                ['key' => 'unknown', 'title' => self::say('not_known', 'Not known', 'غير معروف'), 'value' => self::kwd('18425.075'), 'share' => '10.00', 'link' => null],
            ]),
            new Blocks\Steps('to_margin', self::say('steps', 'From sales to contribution', 'من المبيعات إلى هامش المساهمة'), self::say('net_sales', 'Net sales', 'صافي المبيعات'), self::kwd('175130.350'), [
                ['key' => 'goods', 'title' => self::say('goods', 'Goods', 'تكلفة البضاعة'), 'value' => self::kwd('-92400.100'), 'share' => '-52.76', 'link' => null],
                ['key' => 'shipping', 'title' => self::say('shipping', 'Shipping', 'الشحن'), 'value' => self::kwd('-11800.000'), 'share' => '-6.74', 'link' => null],
                ['key' => 'fees', 'title' => self::say('fees', 'Payment fees', 'رسوم الدفع'), 'value' => self::kwd('-4210.250'), 'share' => '-2.40', 'link' => null],
                ['key' => 'rebate', 'title' => self::say('rebate', 'Rebates received', 'خصومات مستلمة'), 'value' => self::kwd('1500.000'), 'share' => '0.86', 'link' => null],
            ], self::say('margin', 'Contribution', 'هامش المساهمة'), self::kwd('68220.000')),
            new Blocks\Funnel('to_order', self::say('funnel', 'From a visit to an order', 'من الزيارة إلى الطلب'), [
                ['key' => 'visits', 'title' => self::say('visits', 'Visits', 'الزيارات'), 'value' => Metric::ok(48210), 'of_before' => null, 'link' => null],
                ['key' => 'basket', 'title' => self::say('basket', 'Put in the basket', 'أضيف إلى السلة'), 'value' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'This shop does not tell of baskets.', 'هذا المتجر لا يذكر السلال.'), 'of_before' => null, 'link' => null],
                ['key' => 'checkout', 'title' => self::say('checkout', 'Began to pay', 'بدأ الدفع'), 'value' => Metric::ok(2904), 'of_before' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The step before is not measured.', 'الخطوة السابقة غير مقيسة.'), 'link' => null],
                ['key' => 'order', 'title' => self::say('order_placed', 'Ordered', 'أتم الطلب'), 'value' => Metric::ok(1482), 'of_before' => self::percent('51.03'), 'link' => '/enterprise/commerce?view=commerce.orders'],
            ]),
            self::table(),
            new Blocks\Cohorts('came_back', self::say('cohorts', 'Who ordered again', 'من طلب مرة أخرى'), 'month', ['0', '1', '2', '3'], [
                ['began' => '2026-09-01', 'number' => 412, 'values' => [self::percent('100'), self::percent('24.5'), self::percent('18.2'), self::percent('15.0')]],
                ['began' => '2026-10-01', 'number' => 388, 'values' => [self::percent('100'), self::percent('27.1'), self::percent('19.9'), null]],
                ['began' => '2026-11-01', 'number' => 530, 'values' => [self::percent('100'), Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The shop was not read for part of this month.', 'لم يُقرأ المتجر في جزء من هذا الشهر.'), null, null]],
                ['began' => '2026-12-01', 'number' => 201, 'values' => [self::percent('100'), null, null, null]],
            ], self::say('cohorts_says', 'Out of everybody who ordered first in a month.', 'من مجموع الذين طلبوا لأول مرة في الشهر.')),
            new Blocks\Points('spend_return', self::say('points', 'What campaigns cost and what came of them', 'تكلفة الحملات وما نتج عنها'), self::say('spend', 'Spent', 'المصروف'), self::say('new_customers', 'New customers', 'العملاء الجدد'), [
                ['key' => 'c1', 'title' => 'Example Autumn', 'across' => self::kwd('1200.000'), 'up' => Metric::ok(84), 'size' => null, 'tone' => Block::GOOD, 'link' => '/enterprise/marketing?view=marketing.campaigns&campaign=1'],
                ['key' => 'c2', 'title' => 'حملة المثال للعودة إلى المدارس', 'across' => self::kwd('2650.500'), 'up' => Metric::ok(61), 'size' => null, 'tone' => Block::WATCH, 'link' => null],
                ['key' => 'c3', 'title' => 'Example Search', 'across' => self::kwd('310.000'), 'up' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'No order names this campaign.', 'لا طلب يذكر هذه الحملة.'), 'size' => null, 'tone' => null, 'link' => null],
            ]),
            new Blocks\Paths('order_ways', self::say('paths', 'The way of an order', 'مسار الطلب'), [
                ['key' => 'placed', 'title' => self::say('placed', 'Placed', 'سُجّل'), 'number' => 1482, 'takes' => null],
                ['key' => 'packed', 'title' => self::say('packed', 'Packed', 'جُهّز'), 'number' => 1420, 'takes' => Unit::on(Metric::ok(BigDecimal::of('3.5')), Unit::HOURS)],
                ['key' => 'called_off', 'title' => self::say('called_off', 'Called off', 'أُلغي'), 'number' => 62, 'takes' => null],
                ['key' => 'sent', 'title' => self::say('sent', 'Handed over', 'سُلّم للناقل'), 'number' => 1401, 'takes' => Unit::on(Metric::ok(BigDecimal::of('0.5')), Unit::HOURS)],
                ['key' => 'delivered', 'title' => self::say('delivered', 'Delivered', 'وصل'), 'number' => 1322, 'takes' => null],
            ], [
                ['from' => 'placed', 'to' => 'packed', 'number' => 1420, 'waits' => Unit::on(Metric::ok(BigDecimal::of('7')), Unit::HOURS), 'is_planned' => true],
                ['from' => 'placed', 'to' => 'called_off', 'number' => 62, 'waits' => Unit::on(Metric::ok(BigDecimal::of('5')), Unit::HOURS), 'is_planned' => false],
                ['from' => 'packed', 'to' => 'sent', 'number' => 1401, 'waits' => Unit::on(Metric::ok(BigDecimal::of('18')), Unit::HOURS), 'is_planned' => true],
                ['from' => 'sent', 'to' => 'delivered', 'number' => 1322, 'waits' => Unit::on(Metric::ok(BigDecimal::of('2')), Unit::DAYS), 'is_planned' => true],
                ['from' => 'sent', 'to' => 'packed', 'number' => 47, 'waits' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The carrier does not say when it handed the parcel back.', 'لا يذكر الناقل متى أعاد الطرد.'), 'is_planned' => false],
            ], self::say('paths_says', '47 parcels went back to be packed again.', 'عاد 47 طرداً ليُجهّز من جديد.')),
            new Blocks\Beside('two_carriers', self::say('beside', 'Two carriers beside each other', 'ناقلان جنباً إلى جنب'), [
                ['key' => 'a', 'title' => 'Example Express', 'link' => '/enterprise/supply?view=supply.carriers&carrier=1'],
                ['key' => 'b', 'title' => 'المثال للشحن', 'link' => null],
            ], [
                ['key' => 'takes', 'title' => self::say('takes', 'Time to deliver', 'مدة التوصيل'), 'values' => ['a' => Unit::on(Metric::ok(BigDecimal::of('1.8')), Unit::DAYS), 'b' => Unit::on(Metric::ok(BigDecimal::of('2.6')), Unit::DAYS)], 'better' => 'a'],
                ['key' => 'cost', 'title' => self::say('per_parcel', 'Cost of a parcel', 'تكلفة الطرد'), 'values' => ['a' => self::kwd('2.250'), 'b' => self::kwd('1.900')], 'better' => 'b'],
                ['key' => 'failed', 'title' => self::say('failed', 'Not delivered', 'لم يصل'), 'values' => ['a' => self::percent('3.1'), 'b' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'This carrier does not tell of attempts.', 'هذا الناقل لا يذكر المحاولات.')], 'better' => null],
            ]),
            new Blocks\Timeline('happened', self::say('timeline', 'What happened', 'ما الذي حدث'), [
                ['at' => '2026-12-21T06:40:00+00:00', 'title' => self::say('payout_short', 'A payout was 120.500 KWD short', 'دفعة ناقصة بمقدار 120.500 KWD'), 'says' => self::say('payout_says', 'A fee nobody expected.', 'رسم لم يكن متوقعاً.'), 'tone' => Block::ACT, 'source' => self::say('gateway', 'Example Pay', 'مدفوعات المثال'), 'link' => '/enterprise/treasury?view=treasury.payouts'],
                ['at' => '2026-12-21T04:00:00+00:00', 'title' => self::say('read', 'The shop was read', 'قُرئ المتجر'), 'says' => null, 'tone' => Block::GOOD, 'source' => null, 'link' => null],
                ['at' => '2026-12-20', 'title' => self::say('paper', 'The bank sent a paper', 'أرسل البنك ورقة'), 'says' => self::say('paper_says', 'Only its day is known.', 'لا يُعرف إلا يومها.'), 'tone' => null, 'source' => null, 'link' => null],
                ['at' => '2026-12-19T11:15:00+00:00', 'title' => self::say('rate_changed', 'The carrier changed its rate', 'غيّر الناقل تسعيرته'), 'says' => null, 'tone' => null, 'source' => null, 'link' => null],
            ]),
            new Blocks\Found('open', self::say('found', 'Open findings', 'ملاحظات مفتوحة'), [
                ['id' => 41, 'title' => self::say('found_payout', 'Three payouts are short', 'ثلاث دفعات ناقصة'), 'severity' => 'critical', 'state' => 'open', 'since' => '2026-12-18', 'value' => self::kwd('361.500'), 'link' => '/strategy/incidents/41'],
                ['id' => 39, 'title' => self::say('found_stock', 'A product will run out in 6 days', 'منتج سينفد خلال 6 أيام'), 'severity' => 'medium', 'state' => 'taken', 'since' => '2026-12-15', 'value' => null, 'link' => '/strategy/incidents/39'],
            ], 5),
            new Blocks\Sentences('to_know', self::say('sentences', 'To know', 'ما ينبغي معرفته'), [
                ['said' => self::say('know_tax', 'Amounts are without tax.', 'المبالغ من دون ضريبة.'), 'tone' => null, 'link' => null],
                ['said' => self::say('know_bank', 'The bank has sent nothing since 28 November 2026.', 'لم يرسل البنك شيئاً منذ 28 نوفمبر 2026.'), 'tone' => Block::ACT, 'link' => '/enterprise/integrations'],
                ['said' => self::say('know_cod', 'Money on delivery comes later than it did.', 'أموال الدفع عند الاستلام تتأخر أكثر من قبل.'), 'tone' => Block::WATCH, 'link' => null],
            ]),
            new Blocks\Trust('rests_on', self::say('trust', 'What this rests on', 'ما تستند إليه هذه الأرقام'), [
                self::shop(Covered::COMPLETE),
                new Covered(3, 'charges', 7, self::say('gateway', 'Example Pay', 'مدفوعات المثال'), Covered::PARTIAL, '2026-11-20', '2026-12-20', CarbonImmutable::parse('2026-12-21 03:00:00', 'UTC'), '96.40', self::say('gateway_why', 'Two days are missing.', 'يومان ناقصان.')),
                new Covered(3, 'parcels', null, self::say('parcels', 'Parcels', 'الشحنات'), Covered::UNAVAILABLE, why: self::say('parcels_why', 'No carrier is connected.', 'لا يوجد ناقل مربوط.')),
            ]),
            self::leads(),
        ];
    }

    private static function table(): Blocks\Table
    {
        $state = fn (string $key, string $en, string $ar, ?string $tone): array => Column::state(self::say($key, $en, $ar), $tone);

        return new Blocks\Table('orders', self::say('table', 'Orders', 'الطلبات'), [
            new Column('order', self::say('order', 'Order', 'الطلب'), Column::WORDS, true),
            new Column('placed_on', self::say('placed_on', 'Placed on', 'تاريخ الطلب'), Column::DAY, sort: 'placed_on'),
            new Column('state', self::say('state', 'State', 'الحالة'), Column::STATE, true),
            new Column('amount', self::say('amount', 'Amount', 'المبلغ'), Column::FIGURE, true, 'amount'),
            new Column('read_at', self::say('read_at', 'Read at', 'وقت القراءة'), Column::MOMENT),
        ], [
            ['key' => 'o1', 'cells' => ['order' => '1001', 'placed_on' => '2026-12-20', 'state' => $state('paid', 'Paid', 'مدفوع', Block::GOOD), 'amount' => self::kwd('42.500'), 'read_at' => '2026-12-21T03:00:00+00:00'], 'link' => '/enterprise/commerce?view=commerce.orders&search=1001', 'tone' => null],
            ['key' => 'o2', 'cells' => ['order' => '1002', 'placed_on' => '2026-12-20', 'state' => $state('waits', 'Waits for payment', 'بانتظار الدفع', Block::WATCH), 'amount' => self::kwd('1048576.125'), 'read_at' => '2026-12-21T03:00:00+00:00'], 'link' => null, 'tone' => Block::WATCH],
            ['key' => 'o3', 'cells' => ['order' => '1003', 'placed_on' => null, 'state' => $state('not_known', 'Not known', 'غير معروف', Block::UNKNOWN), 'amount' => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The currency of this order is not known.', 'عملة هذا الطلب غير معروفة.'), 'read_at' => null], 'link' => null, 'tone' => null],
        ], 1, 3, 53, ['amount' => self::kwd('1048618.625')]);
    }

    private static function leads(): Blocks\Leads
    {
        return new Blocks\Leads('next', self::say('leads', 'From here', 'من هنا'), [
            ['key' => 'connect', 'title' => self::say('connect', 'Connect a shop', 'اربط متجراً'), 'says' => self::say('connect_says', 'Reading only. Nothing is changed there.', 'للقراءة فقط، ولا يتغير فيه شيء.'), 'link' => '/enterprise/integrations'],
            ['key' => 'reports', 'title' => self::say('reports', 'See planned reports', 'اعرض التقارير المجدولة'), 'says' => null, 'link' => '/reports'],
        ]);
    }

    private static function told(Answer $answer): Told
    {
        return new Told(new ViewDefinition('example.sales', 'example', self::say('view', 'Sales of the shops', 'مبيعات المتاجر'), self::say('view_about', 'How do the shops do, and what became of what they sold?', 'كيف أداء المتاجر، وما مصير ما باعته؟'), [], [], ['store_orders'], ['source', 'channel', 'search'], sorts: [
            ['key' => 'placed_on', 'title' => self::say('placed_on', 'Placed on', 'تاريخ الطلب')], ['key' => 'amount', 'title' => self::say('amount', 'Amount', 'المبلغ')],
        ]), [
            'companies' => [['id' => 3, 'name' => 'Example Trading Co.', 'name_ar' => 'شركة المثال للتجارة']],
            'left_out' => [['id' => 4, 'name' => 'Example Retail', 'name_ar' => 'المثال للتجزئة', 'why' => 'off', 'says' => ['en' => 'The center is off for this company.', 'ar' => 'المركز متوقف لهذه الشركة.']]],
            'days' => ['preset' => 'last_30_days', 'start' => '2026-11-22', 'end' => '2026-12-21', 'days' => 30], 'against' => ['preset' => 'custom', 'start' => '2026-10-23', 'end' => '2026-11-21', 'days' => 30], 'against_is' => 'previous',
            'currency' => null, 'tax_basis' => 'excluding_tax', 'only' => ['source' => 5], 'page' => 1, 'size' => 25, 'sort' => null,
        ], ['source' => [['value' => 5, 'title' => 'Example Shop'], ['value' => 6, 'title' => 'متجر المثال الثاني']], 'channel' => [['value' => 'web', 'title' => self::say('web', 'Website', 'الموقع')]], 'currency' => [['value' => 'KWD', 'title' => 'KWD'], ['value' => 'USD', 'title' => 'USD']]], $answer);
    }

    private static function shop(string $state): Covered
    {
        return new Covered(3, 'store_orders', 5, self::say('shop', 'Example Shop', 'متجر المثال'), $state, '2026-01-01', '2026-12-21', self::now(), null, $state === Covered::PARTIAL ? self::say('shop_why', 'The week from 16 November 2026 was not read.', 'لم يُقرأ الأسبوع الذي يبدأ في 16 نوفمبر 2026.') : null);
    }

    private static function now(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-21 08:30:00', 'UTC');
    }

    private static function kwd(string $amount): Metric
    {
        return Metric::ok(Money::of($amount, 'KWD'));
    }

    private static function percent(string $share): Metric
    {
        return Unit::on(Metric::ok(BigDecimal::of($share)), Unit::PERCENT);
    }

    /** The words are lent to the translator for as long as a test runs. The product has none of them. */
    private static function say(string $key, string $en, string $ar): Said
    {
        if (! isset(self::$lines[$key])) {
            app('translator')->addLines(["enterprise_example.{$key}" => $en], 'en');
            app('translator')->addLines(["enterprise_example.{$key}" => $ar], 'ar');
        }

        self::$lines[$key] ??= ['en' => $en, 'ar' => $ar];
        assert(self::$lines[$key] === ['en' => $en, 'ar' => $ar], "Two sentences are called '{$key}'.");

        return Said::of("enterprise_example.{$key}");
    }
}
