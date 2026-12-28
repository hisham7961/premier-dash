<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What advertising costs and what the platforms claim it brought. A claim is a signal beside the sales and never one of them. */
final class OfAdvertising implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_MARKETING;

    private const GROUP = 'advertising';

    private const RECORDS = 'told_facts';

    /** What advertising and orders are both told by. A campaign is told by the platform alone. */
    private const BOTH_SIDES = ['dimensions' => ['business', 'country']];

    public static function all(): array
    {
        $days = ToldSources::AD_DAYS;
        $claims = ToldSources::AD_CLAIMS;
        $worse = ['higherIsBetter' => false];

        return [
            self::read('ad_spend', ['en' => 'Spent on advertising', 'ar' => 'الإنفاق على الإعلانات'], [
                'en' => 'What the platforms say was spent. What they bill is told by their bills, and tax on it is not in it unless the platform puts it there.',
                'ar' => 'ما تذكر المنصات أنه أُنفق. أما ما تفوتره فتذكره فواتيرها، ولا تدخل الضريبة عليه إلا إذا أدخلتها المنصة.',
            ], $days, ValueType::MONEY, 'sum(f.spend)', self::unlessUntold('spend', 'count(*) filter (where f.spend is null)', 'count(*)') + $worse),
            self::read('ad_impressions', ['en' => 'Times shown', 'ar' => 'مرات الظهور'], [
                'en' => 'How often advertisements were shown.', 'ar' => 'عدد مرات ظهور الإعلانات.',
            ], $days, ValueType::COUNT, 'sum(f.shown)', self::unlessUntold('shown', 'count(*) filter (where f.shown is null)', 'count(*)')),
            self::read('ad_clicks', ['en' => 'Clicks on advertisements', 'ar' => 'نقرات الإعلانات'], [
                'en' => 'Every click a platform counts, those on the picture or the profile among them.', 'ar' => 'كل نقرة تعدّها المنصة، بما فيها النقر على الصورة أو الحساب.',
            ], $days, ValueType::COUNT, 'sum(f.clicks)', self::unlessUntold('clicks', 'count(*) filter (where f.clicks is null)', 'count(*)')),
            self::read('ad_reached', ['en' => 'People reached, each day counted anew', 'ar' => 'من وصلهم الإعلان، كل يوم على حدة'], [
                'en' => 'How many people a platform says it reached, day by day. Whoever saw it on two days, in two advertisements or on two platforms is in it more than once, so it is no number of people.',
                'ar' => 'عدد من تذكر المنصة أن الإعلان وصلهم، يوماً بيوم. ومن رآه في يومين أو في إعلانين أو على منصتين يدخل أكثر من مرة، فهو ليس عدد أشخاص.',
            ], $days, ValueType::COUNT, 'sum(f.reached)', self::unlessUntold('reached', 'count(*) filter (where f.reached is null)', 'count(*)')),
            self::ratio('ad_frequency', ['en' => 'Times a person saw it in a day', 'ar' => 'مرات رؤية الشخص للإعلان في اليوم'], [
                'en' => 'Times shown for each person reached, within one day. Over a longer time a person sees it more often than this says, and nobody but the platform can tell how often.',
                'ar' => 'مرات الظهور لكل شخص وصله الإعلان خلال يوم واحد. ويراه الشخص في مدة أطول أكثر من ذلك، ولا يعرف العدد إلا المنصة نفسها.',
            ], $days, ValueType::DECIMAL, ['ad_impressions', 'ad_reached']),
            self::read('ad_days_shown', ['en' => 'Days it was shown', 'ar' => 'أيام الظهور'], [
                'en' => 'On how many days at least one advertisement was shown.', 'ar' => 'عدد الأيام التي ظهر فيها إعلان واحد على الأقل.',
            ], $days, ValueType::COUNT, 'count(distinct f.on_day) filter (where f.shown > 0)', ['aggregation' => Aggregation::NON_ADDITIVE]),
            self::ratio('ad_click_rate', ['en' => 'Clicks per hundred times shown', 'ar' => 'معدل النقر'], [
                'en' => 'Out of every hundred times shown, how often it was clicked.', 'ar' => 'كم نقرة من كل مئة ظهور.',
            ], $days, ValueType::PERCENT, ['ad_clicks', 'ad_impressions']),
            self::ratio('ad_cost_per_click', ['en' => 'Cost of a click', 'ar' => 'تكلفة النقرة'], [
                'en' => 'What was spent for each click.', 'ar' => 'ما أُنفق مقابل كل نقرة.',
            ], $days, ValueType::MONEY, ['ad_spend', 'ad_clicks'], $worse),
            self::ratio('ad_cost_per_thousand', ['en' => 'Cost of being shown a thousand times', 'ar' => 'تكلفة ألف ظهور'], [
                'en' => 'What was spent for each thousand times shown.', 'ar' => 'ما أُنفق مقابل كل ألف ظهور.',
            ], $days, ValueType::MONEY, ['ad_spend', 'ad_impressions', 1000], $worse),
            self::read('attributed_revenue', ['en' => 'Sales the platforms claim', 'ar' => 'مبيعات تنسبها المنصات إلى نفسها'], [
                'en' => 'What the platforms say their advertisements sold, each in the first window it names. Two platforms may claim one order, so this is neither a sale nor to be added to one.',
                'ar' => 'ما تذكر المنصات أن إعلاناتها باعته، كلٌّ في أول مدة يذكرها. وقد تنسب منصتان الطلب نفسه إلى نفسيهما، فهو ليس مبيعات ولا يُجمع إليها.',
            ], $claims, ValueType::MONEY, "sum(f.value) filter (where f.action = 'purchase')", self::unlessUntold('claim', "count(*) filter (where f.action = 'purchase' and f.value is null)", "count(*) filter (where f.action = 'purchase')")),
            self::read('attributed_orders', ['en' => 'Orders the platforms claim', 'ar' => 'طلبات تنسبها المنصات إلى نفسها'], [
                'en' => 'How many purchases the platforms say their advertisements brought. Some divide one purchase between advertisements, so it need not be a whole number.',
                'ar' => 'عدد عمليات الشراء التي تذكر المنصات أن إعلاناتها جلبتها. وبعضها يقسم العملية الواحدة بين إعلانات، فقد لا يكون عدداً صحيحاً.',
            ], $claims, ValueType::DECIMAL, "coalesce(sum(f.number) filter (where f.action = 'purchase'), 0)", self::unlessUntold('number', "count(*) filter (where f.action = 'purchase' and f.number is null)", "count(*) filter (where f.action = 'purchase')")),
            self::ratio('platform_roas', ['en' => 'Return the platforms claim', 'ar' => 'العائد الذي تذكره المنصات'], [
                'en' => 'What the platforms claim to have sold for each unit of money spent with them. It says nothing of what was left of it.',
                'ar' => 'ما تذكر المنصات أنها باعته مقابل كل وحدة نقد أُنفقت لديها. ولا يذكر شيئاً عما بقي منه.',
            ], $claims, ValueType::DECIMAL, ['attributed_revenue', 'ad_spend']),
            self::ratio('ad_cost_per_claimed_order', ['en' => 'Cost of an order the platforms claim', 'ar' => 'تكلفة الطلب المنسوب للمنصات'], [
                'en' => 'What was spent for each purchase the platforms claim.', 'ar' => 'ما أُنفق مقابل كل عملية شراء تنسبها المنصات إلى نفسها.',
            ], $days, ValueType::MONEY, ['ad_spend', 'attributed_orders'], $worse),
            self::ratio('ad_claims_per_click', ['en' => 'Claimed orders per hundred clicks', 'ar' => 'الطلبات المنسوبة لكل مئة نقرة'], [
                'en' => 'Out of every hundred clicks, how many purchases the platforms claim. Some of them claim one after a mere look, without a click.',
                'ar' => 'كم عملية شراء تنسبها المنصات إلى نفسها من كل مئة نقرة. وبعضها ينسب الشراء بعد المشاهدة وحدها دون نقر.',
            ], $claims, ValueType::PERCENT, ['attributed_orders', 'ad_clicks']),
            self::ratio('marketing_efficiency', ['en' => 'Ordered for each unit spent on advertising', 'ar' => 'المبيعات لكل وحدة إنفاق إعلاني'], [
                'en' => 'All that was ordered in the stores against all that was spent on advertising, whoever claims the order. It does not say that the one brought the other.',
                'ar' => 'كل ما طُلب في المتاجر مقابل كل ما أُنفق على الإعلانات، أياً كان من ينسب الطلب إلى نفسه. ولا يعني أن أحدهما جلب الآخر.',
            ], $days, ValueType::DECIMAL, ['store_sales', 'ad_spend'], self::BOTH_SIDES),
            self::ratio('ad_share_of_sales', ['en' => 'Advertising out of what was ordered', 'ar' => 'نسبة الإعلان من مبيعات المتاجر'], [
                'en' => 'What advertising costs of every hundred ordered in the stores.', 'ar' => 'ما يكلّفه الإعلان من كل مئة تُطلب في المتاجر.',
            ], $days, ValueType::PERCENT, ['ad_spend', 'store_sales'], self::BOTH_SIDES + $worse),
            self::ratio('ad_cost_per_new_customer', ['en' => 'Advertising for each new customer', 'ar' => 'الإنفاق الإعلاني لكل عميل جديد'], [
                'en' => 'Everything spent on advertising against the customers the stores call new. Those who came without an advertisement are among them.',
                'ar' => 'كل ما أُنفق على الإعلانات مقابل العملاء الذين تصفهم المتاجر بالجدد. ويدخل فيهم من أتى دون إعلان.',
            ], $days, ValueType::MONEY, ['ad_spend', 'store_new_customers'], self::BOTH_SIDES + $worse),
        ];
    }
}
