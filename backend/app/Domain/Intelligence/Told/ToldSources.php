<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\FabricAdClaim;

/**
 * Everything the sources of a company tell that a figure can be counted over.
 *
 * An order, a payment, a payout, a movement at the bank and the claim of a platform are five sets and never one: no
 * figure adds two of them, and a figure that sets one against another names both.
 */
final class ToldSources
{
    public const STORE_ORDERS = 'store_orders';

    public const STORE_LINES = 'store_lines';

    /** What an order came to and what it cost, worked out of everything that is tied to it. */
    public const STORE_LEFT = 'store_left';

    /** What each line of an order brought and what its goods cost, worked out the same way. */
    public const STORE_SOLD = 'store_sold';

    public const STORE_RETURNS = 'store_returns';

    public const CHARGES = 'charges';

    public const CHARGE_REFUNDS = 'charge_refunds';

    public const DISPUTES = 'disputes';

    public const PAYOUTS = 'payouts';

    public const PAYOUT_ITEMS = 'payout_items';

    public const MOVEMENTS = 'movements';

    public const PARCELS = 'parcels';

    /** The cash a carrier takes at the door, which is in a currency of its own. */
    public const PARCEL_CASH = 'parcel_cash';

    public const AD_DAYS = 'ad_days';

    public const AD_CLAIMS = 'ad_claims';

    public const COST_LINES = 'cost_lines';

    public const USAGE_DAYS = 'usage_days';

    public const SERVICE_CHECKS = 'service_checks';

    public const SUBSCRIPTIONS = 'subscriptions_elsewhere';

    public const STOCK = 'stock_elsewhere';

    /** An order that was sold: what was cancelled or failed before it was is none. */
    public const SOLD = "('cancelled','failed')";

    /** @var array<string, ToldSource>|null */
    private static ?array $all = null;

    /** @return array<string, ToldSource> */
    public static function all(): array
    {
        return self::$all ??= self::build();
    }

    public static function find(string $id): ?ToldSource
    {
        return self::all()[$id] ?? null;
    }

    /** What came back of a payment or an order that was only a test is no money either, although nothing in it says so. */
    private static function notOfATest(string $field, string $of): string
    {
        return "not exists (select 1 from fabric_{$of} as tried where tried.connect_source_id = f.connect_source_id and tried.key = f.{$field} and tried.is_test)";
    }

    /** @return array<string, ToldSource> */
    private static function build(): array
    {
        $sources = [
            new ToldSource(
                self::STORE_ORDERS, 'orders', 'order_amount',
                'Orders of the connected stores and marketplaces, measured on the day they were placed. A test order and one the store no longer has are not among them, and an order two sources tell of is counted once.',
                'طلبات المتاجر والأسواق المتصلة، مقيسة على يوم الطلب. لا تدخل فيها الطلبات التجريبية ولا ما لم يعد موجوداً في المتجر، والطلب الذي يذكره مصدران يُعدّ مرة واحدة.',
                dateBasis: 'order_date',
            ),
            new ToldSource(
                self::STORE_LINES, 'orders', 'order_amount',
                'Lines of the orders of connected stores that were neither cancelled nor failed, measured on the day of the order.',
                'بنود طلبات المتاجر المتصلة التي لم تُلغَ ولم تفشل، مقيسة على يوم الطلب.',
                day: 'h.on_day', currency: 'h.currency', where: ['h.state not in '.self::SOLD], part: 'fabric_order_lines', dateBasis: 'order_date',
            ),
            new ToldSource(
                self::STORE_LEFT, 'orders', 'order_amount',
                'What the orders of connected stores came to after what was given back, and what each of them cost, measured on the day of the order. A cost that is not told is counted as not known.',
                'ما بلغته طلبات المتاجر المتصلة بعد ما أُعيد منها، وما كلّفه كل طلب، مقيساً على يوم الطلب. والتكلفة التي لم يذكرها أحد تُعدّ غير معروفة.',
                day: 'h.on_day', where: ['h.state not in '.self::SOLD], dateBasis: 'order_date', isWorkedOut: true,
            ),
            new ToldSource(
                self::STORE_SOLD, 'orders', 'order_amount',
                'What each line of the orders of connected stores brought after returns and reductions, and what its goods cost, measured on the day of the order. A line without a cost is counted as not known.',
                'ما جاء به كل بند من طلبات المتاجر المتصلة بعد المرتجع والتخفيض، وما كلّفته بضاعته، مقيساً على يوم الطلب. والبند الذي لا تُعرف تكلفته يُعدّ غير معروف.',
                day: 'h.on_day', where: ['h.state not in '.self::SOLD], dateBasis: 'order_date', isWorkedOut: true,
            ),
            new ToldSource(
                self::STORE_RETURNS, 'returns', 'order_state',
                'Returns, refunds, cancellations and exchanges as the stores tell them, measured on the day each was made.',
                'المرتجعات والمبالغ المعادة والإلغاءات والاستبدالات كما تذكرها المتاجر، مقيسة على يوم كل منها.',
                where: [self::notOfATest('order_key', 'orders')],
            ),
            new ToldSource(
                self::CHARGES, 'charges', 'capture',
                'Payments as whoever took them tells them, measured on the day each was made. Test payments are not among them.',
                'المدفوعات كما يذكرها من استلمها، مقيسة على يوم كل منها. لا تدخل فيها المدفوعات التجريبية.',
                dateBasis: 'payment_date',
            ),
            new ToldSource(
                self::CHARGE_REFUNDS, 'refunds', 'capture',
                'Refunds of payments as whoever paid them back tells them, measured on the day of the refund.',
                'المبالغ المعادة من المدفوعات كما يذكرها من أعادها، مقيسة على يوم الإعادة.',
                where: [self::notOfATest('charge_key', 'charges'), self::notOfATest('order_key', 'orders')],
            ),
            new ToldSource(
                self::DISPUTES, 'disputes', 'capture',
                'Payments a customer disputed with their bank, measured on the day the dispute was opened.',
                'المدفوعات التي اعترض عليها العملاء لدى بنوكهم، مقيسة على يوم فتح الاعتراض.',
                where: [self::notOfATest('charge_key', 'charges'), self::notOfATest('order_key', 'orders')],
            ),
            new ToldSource(
                self::PAYOUTS, 'payouts', 'settlement',
                'What payment companies, marketplaces and carriers say they pay out to the company, measured on the day of the payout. That it arrived is known from the bank alone.',
                'ما تذكر شركات الدفع والأسواق وشركات التوصيل أنها حوّلته إلى الشركة، مقيساً على يوم التحويل. أما وصوله فلا يُعرف إلا من البنك.',
            ),
            new ToldSource(
                self::PAYOUT_ITEMS, 'payouts', 'processor_fee',
                'What each payout is made of: payments, refunds, fees, commissions, reserves and the rest, measured on the day of each item.',
                'ما يتكوّن منه كل تحويل: مدفوعات ومبالغ معادة ورسوم وعمولات ومبالغ محجوزة وغيرها، مقيساً على يوم كل بند.',
                day: 'coalesce(f.on_day, h.on_day)', currency: 'coalesce(f.currency, h.currency)', where: ["h.state not in ('failed','cancelled')"], part: 'fabric_payout_items',
            ),
            new ToldSource(
                self::MOVEMENTS, 'movements', 'bank_movement',
                'Booked movements of the connected bank accounts, measured on the day they were booked. What is pending is not among them, and a movement that was reversed is there with the one that reversed it or not at all.',
                'الحركات المقيّدة في الحسابات البنكية المتصلة، مقيسة على يوم قيدها. لا يدخل فيها ما هو معلّق، والحركة التي عُكست تظهر مع عكسها أو لا تظهر.',
                where: ["(f.state = 'booked' or (f.state = 'reversed' and exists (select 1 from fabric_movements as back where back.connect_source_id = f.connect_source_id and back.legal_entity_id = f.legal_entity_id and back.reverses_key = f.key and back.state = 'booked' and back.gone_at is null)))"],
            ),
            new ToldSource(
                self::PARCELS, 'parcels', 'delivery_state',
                'Parcels to customers as the carriers tell them, measured on the day each was made. Those on their way back are counted by what became of the parcel out.',
                'الطرود المرسلة إلى العملاء كما تذكرها شركات التوصيل، مقيسة على يوم إنشائها. وما يعود منها يُعرف من مصير الطرد المرسل.',
                where: ["f.direction is distinct from 'back'", "f.state <> 'cancelled'"],
            ),
            new ToldSource(
                self::PARCEL_CASH, 'parcels', 'delivery_state',
                'Parcels with cash to be taken at the door, measured on the day each was made, in the currency the cash is in.',
                'الطرود التي يُحصَّل ثمنها عند التسليم، مقيسة على يوم إنشائها، بالعملة التي يُحصَّل بها.',
                currency: 'f.cod_currency', where: ["f.direction is distinct from 'back'", "f.state <> 'cancelled'", 'f.cod_amount is not null'],
            ),
            new ToldSource(
                self::AD_DAYS, 'ad_days', 'ad_spend',
                'What advertising platforms tell of each day: spent, shown and clicked. A platform may still correct the last days.',
                'ما تذكره منصات الإعلان عن كل يوم: الإنفاق ومرات الظهور والنقرات. وقد تصحّح المنصة أيامها الأخيرة.',
            ),
            new ToldSource(
                self::AD_CLAIMS, 'ad_days', 'attributed_sales',
                'What advertising platforms claim to have brought. Two platforms may claim the same order, so this is a signal and no sale.',
                'ما تنسبه منصات الإعلان إلى نفسها. وقد تنسب منصتان الطلب نفسه إلى نفسيهما، فهو مؤشر وليس مبيعات.',
                day: 'h.on_day', currency: 'coalesce(f.currency, h.currency)', part: 'fabric_ad_claims',
                // The same purchases told in another window or by another model are the same again.
                where: [FabricAdClaim::counted('f')],
            ),
            new ToldSource(
                self::COST_LINES, 'cost_lines', 'service_cost',
                'What platforms and services charge, line by line, measured on the first day a line covers.',
                'ما تحمّله المنصات والخدمات، بنداً بنداً، مقيساً على أول يوم يغطيه البند.',
            ),
            new ToldSource(
                self::USAGE_DAYS, 'usage_days', 'service_cost',
                'What was used of a service on each day, each measure in its own unit.',
                'ما استُخدم من كل خدمة في كل يوم، وكل قياس بوحدته.',
                currency: null,
            ),
            new ToldSource(
                self::SERVICE_CHECKS, 'service_checks', 'service_cost',
                'How long each service was watched on each day, and how long it answered while it was. What was not watched is neither up nor down.',
                'مدة مراقبة كل خدمة في كل يوم، ومدة استجابتها أثناء المراقبة. وما لم يُراقَب لا يُعدّ عاملاً ولا متوقفاً.',
                currency: null,
            ),
            new ToldSource(
                self::SUBSCRIPTIONS, 'subscriptions', 'subscription_state',
                'Subscriptions as the connected billing services tell them now. The days asked about do not narrow it: this is how they stand.',
                'الاشتراكات كما تذكرها خدمات الفوترة المتصلة الآن. لا تضيّقها الأيام المطلوبة، فهي الوضع القائم.',
                day: BusinessTime::todaySql(), isStanding: true, dateBasis: 'as_of_last_told',
            ),
            new ToldSource(
                self::STOCK, 'stock', 'stock',
                'Stock on the last day each connected warehouse, carrier or marketplace told of whole, or a store where none of them does. What it no longer names on that day is not there any more. The days asked about do not narrow it.',
                'المخزون في آخر يوم ذكره كاملاً كل مستودع أو شركة توصيل أو سوق متصل، أو المتجر حيث لا يذكره أي منها. وما لم يعد يذكره في ذلك اليوم لم يعد موجوداً. لا تضيّقه الأيام المطلوبة.',
                where: ['f.on_day = (select coalesce(max(last.on_day) filter (where last.on_day <= '.ToldSource::READ_ON.'), max(last.on_day)) from fabric_stock as last where last.connect_source_id = f.connect_source_id and last.legal_entity_id = f.legal_entity_id and last.gone_at is null)'], isStanding: true, dateBasis: 'as_of_last_told',
            ),
        ];

        return array_combine(array_map(static fn (ToldSource $one): string => $one->id, $sources), $sources);
    }
}
