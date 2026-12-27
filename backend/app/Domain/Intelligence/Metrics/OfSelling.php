<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/**
 * What was ordered in the stores. Ordered is not invoiced, not paid and not received, and each of those has a name and
 * a figure of its own.
 */
final class OfSelling implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_COMMERCE;

    private const GROUP = 'stores';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $orders = ToldSources::STORE_ORDERS;
        $sold = 'f.state not in '.ToldSources::SOLD;
        $count = "count(*) filter (where {$sold})";
        $noTax = self::unlessUntold('tax', "count(*) filter (where {$sold} and f.tax is null)", $count);
        $gross = ['taxBasis' => 'gross'];
        // A store knows its own customers. Who ordered in another one of the company before is no new customer of it.
        $isNobodys = 'not exists (select 1 from fabric_orders as earlier where earlier.legal_entity_id = f.legal_entity_id and earlier.customer = f.customer and earlier.on_day < f.on_day and earlier.gone_at is null and earlier.is_test is not true and earlier.state not in '.ToldSources::SOLD.')';
        // Whether the tax is out of a line, or can be taken out of it.
        $isOut = 'coalesce(not h.is_tax_inside or f.tax = 0 or h.tax = 0 or (h.is_tax_inside and f.tax is not null), false)';

        return [
            self::read('store_sales', ['en' => 'Ordered in stores', 'ar' => 'مبيعات المتاجر المطلوبة'], [
                'en' => 'What customers owe for the orders placed in the connected stores: after reductions, with shipping and with tax. Cancelled and failed orders are out of it. Ordered, and neither invoiced nor paid by that.',
                'ar' => 'ما يستحق على العملاء عن الطلبات في المتاجر المتصلة: بعد التخفيض، شاملاً التوصيل والضريبة. لا تدخل فيه الطلبات الملغاة ولا الفاشلة. وهو مطلوب، ولا يعني ذلك أنه فُوتر أو دُفع.',
            ], $orders, ValueType::MONEY, "sum(f.total) filter (where {$sold})", $gross),
            self::read('store_sales_net', ['en' => 'Ordered in stores, before tax', 'ar' => 'مبيعات المتاجر المطلوبة قبل الضريبة'], [
                'en' => 'The same orders without the tax each of them names. An order that does not say its tax stands in it whole, and the figure is then an estimate that can only be too high.',
                'ar' => 'الطلبات نفسها دون الضريبة التي يذكرها كل طلب. والطلب الذي لا يذكر ضريبته يدخل كاملاً، فيكون الرقم تقديراً لا يخطئ إلا بالزيادة.',
            ], $orders, ValueType::MONEY, "sum(f.total - coalesce(f.tax, 0)) filter (where {$sold})", $noTax + ['taxBasis' => 'net']),
            self::read('store_tax', ['en' => 'Tax in store orders', 'ar' => 'ضريبة طلبات المتاجر'], [
                'en' => 'The tax the stores name in their orders. It is what was charged and no tax return.',
                'ar' => 'الضريبة التي تذكرها المتاجر في طلباتها. وهي ما حُمّل على العملاء وليست إقراراً ضريبياً.',
            ], $orders, ValueType::MONEY, "sum(f.tax) filter (where {$sold})", $noTax + ['taxBasis' => 'tax']),
            self::read('store_reductions', ['en' => 'Reductions in store orders', 'ar' => 'تخفيضات طلبات المتاجر'], [
                'en' => 'What the stores took off the price of the goods in their orders.',
                'ar' => 'ما خفّضته المتاجر من سعر البضاعة في طلباتها.',
            ], $orders, ValueType::MONEY, "sum(f.reduction) filter (where {$sold})", self::unlessUntold('reduction', "count(*) filter (where {$sold} and f.reduction is null)", $count) + ['higherIsBetter' => false]),
            self::read('store_shipping_charged', ['en' => 'Shipping charged to customers', 'ar' => 'التوصيل المحمّل على العملاء'], [
                'en' => 'What the orders charge for delivery. What the carrier takes is another figure.',
                'ar' => 'ما تحمّله الطلبات على العملاء مقابل التوصيل. أما ما تتقاضاه شركة التوصيل فرقم آخر.',
            ], $orders, ValueType::MONEY, "sum(f.shipping) filter (where {$sold})", self::unlessUntold('shipping', "count(*) filter (where {$sold} and f.shipping is null)", $count)),
            self::read('store_order_count', ['en' => 'Store orders', 'ar' => 'طلبات المتاجر'], [
                'en' => 'Orders placed in the connected stores that were neither cancelled nor failed.',
                'ar' => 'الطلبات في المتاجر المتصلة التي لم تُلغَ ولم تفشل.',
            ], $orders, ValueType::COUNT, $count),
            self::read('store_orders_placed', ['en' => 'Store orders placed', 'ar' => 'كل ما طُلب في المتاجر'], [
                'en' => 'Every order placed in the connected stores, those that were cancelled later among them.',
                'ar' => 'كل طلب في المتاجر المتصلة، بما فيها ما أُلغي بعد ذلك.',
            ], $orders, ValueType::COUNT, "count(*) filter (where f.state <> 'failed')"),
            self::read('store_orders_cancelled', ['en' => 'Store orders cancelled', 'ar' => 'طلبات المتاجر الملغاة'], [
                'en' => 'Orders placed in these days that were cancelled, whenever that was.',
                'ar' => 'الطلبات التي قُدّمت في هذه الأيام ثم أُلغيت، متى كان ذلك.',
            ], $orders, ValueType::COUNT, "count(*) filter (where f.state = 'cancelled')", ['higherIsBetter' => false]),
            self::ratio('store_cancel_rate', ['en' => 'Share of store orders cancelled', 'ar' => 'نسبة إلغاء طلبات المتاجر'], [
                'en' => 'Cancelled orders out of every hundred placed in the same days.',
                'ar' => 'الطلبات الملغاة من كل مئة طلب قُدّم في الأيام نفسها.',
            ], $orders, ValueType::PERCENT, ['store_orders_cancelled', 'store_orders_placed'], ['higherIsBetter' => false]),
            self::ratio('average_store_order', ['en' => 'Average store order', 'ar' => 'متوسط طلب المتجر'], [
                'en' => 'What an order in the stores comes to, with tax and shipping.',
                'ar' => 'ما يبلغه الطلب الواحد في المتاجر، شاملاً الضريبة والتوصيل.',
            ], $orders, ValueType::MONEY, ['store_sales', 'store_order_count'], $gross),
            self::read('store_orders_unpaid', ['en' => 'Store orders not paid', 'ar' => 'طلبات المتاجر غير المدفوعة'], [
                'en' => 'Orders the store calls unpaid, and no more than authorised or failed payments. One to be paid at the door is among them until the cash is told of.',
                'ar' => 'الطلبات التي يذكر المتجر أنها غير مدفوعة أو لم يتجاوز دفعها الحجز أو فشل. ويدخل فيها ما يُدفع عند التسليم إلى أن يُذكر تحصيله.',
            ], $orders, ValueType::COUNT, "count(*) filter (where {$sold} and f.payment_state in ('unpaid','authorised','failed'))", self::unlessUntold('payment', "count(*) filter (where {$sold} and (f.payment_state is null or f.payment_state = 'unknown'))", $count) + ['higherIsBetter' => false]),
            self::read('store_sales_unpaid', ['en' => 'Ordered in stores and not paid', 'ar' => 'قيمة طلبات المتاجر غير المدفوعة'], [
                'en' => 'What the orders that are not paid come to.',
                'ar' => 'ما تبلغه الطلبات غير المدفوعة.',
            ], $orders, ValueType::MONEY, "sum(f.total) filter (where {$sold} and f.payment_state in ('unpaid','authorised','failed'))", self::unlessUntold('payment', "count(*) filter (where {$sold} and (f.payment_state is null or f.payment_state = 'unknown'))", $count) + $gross + ['higherIsBetter' => false]),
            self::read('store_customers', ['en' => 'Customers of the stores', 'ar' => 'عملاء المتاجر'], [
                'en' => 'Different customers who ordered. Each company counts its own: nobody is recognised from one company in another. An order that does not say whose it is, is not counted.',
                'ar' => 'عدد العملاء المختلفين الذين طلبوا. تعدّ كل شركة عملاءها، ولا يُتعرّف على عميل شركة في شركة أخرى. والطلب الذي لا يذكر صاحبه لا يُعدّ.',
            ], $orders, ValueType::COUNT, "count(distinct f.legal_entity_id || ':' || f.customer) filter (where {$sold})", self::unlessUntold('customer', "count(*) filter (where {$sold} and f.customer is null)", $count) + ['aggregation' => Aggregation::NON_ADDITIVE]),
            self::read('store_new_customers', ['en' => 'New customers of the stores', 'ar' => 'عملاء المتاجر الجدد'], [
                'en' => 'Customers whose order the store itself calls their first, and who had not ordered in another store of the same company before.',
                'ar' => 'العملاء الذين يذكر المتجر نفسه أن طلبهم هو الأول، ولم يطلبوا قبله من متجر آخر للشركة نفسها.',
            ], $orders, ValueType::COUNT, "count(distinct f.legal_entity_id || ':' || coalesce(f.customer, 'order ' || f.connect_source_id || ' ' || f.key)) filter (where {$sold} and f.is_first_order and {$isNobodys})", self::unlessUntold('first', "count(*) filter (where {$sold} and f.is_first_order is null)", $count) + ['aggregation' => Aggregation::NON_ADDITIVE]),
            self::read('store_items_sold', ['en' => 'Pieces sold in stores', 'ar' => 'القطع المباعة في المتاجر'], [
                'en' => 'Pieces on the lines of store orders, as the store counts them, gifts among them.',
                'ar' => 'القطع في بنود طلبات المتاجر كما يعدّها المتجر، بما فيها الهدايا.',
            ], ToldSources::STORE_LINES, ValueType::QUANTITY, 'sum(f.quantity)'),
            self::read('store_line_sales', ['en' => 'Sold by line in stores', 'ar' => 'قيمة بنود طلبات المتاجر'], [
                'en' => 'What the lines of the orders come to. Shipping, other charges and a reduction on a whole order stand on the order and not on a line, so this is not the total of the orders. The tax is taken out wherever the store says how much of it is inside.',
                'ar' => 'ما تبلغه بنود الطلبات. أما التوصيل والرسوم الأخرى والتخفيض على الطلب كله فتُذكر على الطلب لا على البند، فهذا ليس مجموع الطلبات.',
            ], ToldSources::STORE_LINES, ValueType::MONEY, 'sum(f.total - case when h.is_tax_inside then coalesce(f.tax, 0) else 0 end)', self::unlessTaxIsInside(
                self::unlessUntold('line', 'count(*) filter (where f.total is null)', 'count(*)'),
                "count(*) filter (where not {$isOut})", 'count(*)',
            ) + ['taxBasis' => 'net']),
            self::read('store_cost_of_goods', ['en' => 'Cost of the goods sold in stores', 'ar' => 'تكلفة البضاعة المباعة في المتاجر'], [
                'en' => 'The cost of a piece as the store holds it, times the pieces sold. It is what the shop was told and no cost out of the books.',
                'ar' => 'تكلفة القطعة كما هي مسجلة في المتجر، مضروبة في عدد القطع المباعة. وهي ما أُدخل في المتجر وليست تكلفة من الدفاتر.',
            ], ToldSources::STORE_LINES, ValueType::MONEY, 'sum(f.cost * f.quantity)', self::unlessUntold('cost', 'count(*) filter (where f.cost is null)', 'count(*)') + ['alsoNeeds' => [Permissions::FINANCE_VIEW_PROFIT], 'higherIsBetter' => false]),
            self::read('store_returns', ['en' => 'Returns in stores', 'ar' => 'مرتجعات المتاجر'], [
                'en' => 'Returns the stores tell of, whichever day the order was placed. Those that were refused are not among them.',
                'ar' => 'المرتجعات التي تذكرها المتاجر، أياً كان يوم الطلب. ولا يدخل فيها ما رُفض.',
            ], ToldSources::STORE_RETURNS, ValueType::COUNT, "count(*) filter (where f.kind = 'return' and f.stage is distinct from 'refused')", ['higherIsBetter' => false]),
            self::ratio('store_return_rate', ['en' => 'Returns per hundred store orders', 'ar' => 'المرتجعات لكل مئة طلب'], [
                'en' => 'Returns made in these days against orders placed in these days. A return is mostly of an earlier order, so over a short time the two are of different orders.',
                'ar' => 'مرتجعات هذه الأيام مقابل طلبات هذه الأيام. والمرتجع غالباً من طلب سابق، فالمدة القصيرة تجمع طلبات مختلفة.',
            ], ToldSources::STORE_RETURNS, ValueType::PERCENT, ['store_returns', 'store_order_count'], ['higherIsBetter' => false]),
            self::read('store_refunded', ['en' => 'Given back by the stores', 'ar' => 'ما أعادته المتاجر للعملاء'], [
                'en' => 'What the stores say they gave back for returns, refunds and cancellations. What really left is told by whoever took the payment.',
                'ar' => 'ما تذكر المتاجر أنها أعادته مقابل المرتجعات والمبالغ المعادة والإلغاءات. أما ما خرج فعلاً فيذكره من استلم الدفعة.',
            ], ToldSources::STORE_RETURNS, ValueType::MONEY, "sum(f.amount) filter (where f.stage = 'refunded')", self::unlessUntold('amount', "count(*) filter (where f.stage = 'refunded' and f.amount is null)", "count(*) filter (where f.stage = 'refunded')") + $gross + ['higherIsBetter' => false]),
        ];
    }
}
