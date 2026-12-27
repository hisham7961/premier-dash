<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** Who subscribes to a product of the company, as its billing service tells it. Subscriptions kept in Odoo are other figures. */
final class OfSubscribers implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_TECHNOLOGY;

    private const GROUP = 'subscribers';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $source = ToldSources::SUBSCRIPTIONS;
        $standing = ['aggregation' => Aggregation::SEMI_ADDITIVE];
        $paying = "f.state in ('active','overdue','ending')";
        $count = "count(*) filter (where {$paying})";
        // What one period costs with all its seats, spread over its months. A reduction that has run out is none, and one above the price makes it free.
        $price = '(f.price - least(f.price, case when f.reduction_ends_at is null or f.reduction_ends_at > now() then coalesce(f.reduction, 0) else 0 end))';
        $month = BillingPeriod::DAYS_PER_MONTH;
        $months = "case f.every when 'month' then 1.0 when 'year' then 12.0 when 'week' then 7 / {$month} when 'day' then 1 / {$month} end * coalesce(f.every_count, 1)";
        $age = 'greatest(0, '.BusinessTime::todaySql()." - (f.started_at at time zone '".BusinessTime::zone()."')::date)";

        return [
            self::read('subscribers', ['en' => 'Subscribers', 'ar' => 'المشتركون'], [
                'en' => 'Running subscriptions that are paid for: active, overdue and ending ones. Trials and paused ones are not among them.', 'ar' => 'الاشتراكات الجارية المدفوعة: النشطة والمتأخرة السداد والتي توشك أن تنتهي. ولا تدخل فيها التجريبية ولا الموقوفة.',
            ], $source, ValueType::COUNT, $count, $standing),
            self::read('subscribers_on_trial', ['en' => 'On trial', 'ar' => 'في الفترة التجريبية'], [
                'en' => 'Subscriptions that are still being tried.', 'ar' => 'الاشتراكات التي ما زالت في فترة التجربة.',
            ], $source, ValueType::COUNT, "count(*) filter (where f.state = 'trial')", $standing),
            self::read('subscribers_overdue', ['en' => 'Subscribers who are overdue', 'ar' => 'مشتركون متأخرون عن السداد'], [
                'en' => 'Subscriptions whose last bill was not paid in time.', 'ar' => 'الاشتراكات التي لم تُسدّد آخر فاتورة لها في موعدها.',
            ], $source, ValueType::COUNT, "count(*) filter (where f.state = 'overdue')", $standing + ['higherIsBetter' => false]),
            self::read('subscribers_leaving', ['en' => 'Subscribers who are leaving', 'ar' => 'مشتركون في طريق المغادرة'], [
                'en' => 'Running subscriptions that will not be renewed.', 'ar' => 'الاشتراكات الجارية التي لن تُجدّد.',
            ], $source, ValueType::COUNT, "count(*) filter (where f.state = 'ending')", $standing + ['higherIsBetter' => false]),
            self::read('subscriber_revenue_monthly', ['en' => 'Subscribed by month', 'ar' => 'قيمة الاشتراكات الشهرية'], [
                'en' => 'What the running subscriptions are priced at by the month: a yearly price is divided by twelve and a weekly one is counted by the weeks an average month has. It is agreed, and neither billed nor recognised.',
                'ar' => 'ما تبلغه الاشتراكات الجارية في الشهر: يُقسم السعر السنوي على اثني عشر، ويُحسب الأسبوعي بعدد أسابيع الشهر المتوسط. وهو متفق عليه، لا مفوتر ولا معترف به إيراداً.',
            ], $source, ValueType::MONEY, "round(sum({$price} / nullif({$months}, 0)) filter (where {$paying}), 6)", self::unlessTaxIsInside(
                self::unlessUntold('price', "count(*) filter (where {$paying} and (f.price is null or f.every is null))", $count),
                "count(*) filter (where {$paying} and f.is_tax_inside is distinct from false)", $count,
            ) + $standing + ['taxBasis' => 'as_told']),
            self::ratio('average_subscriber_revenue', ['en' => 'Month of a subscriber', 'ar' => 'قيمة شهر المشترك'], [
                'en' => 'What one running subscription is priced at by the month.', 'ar' => 'ما يبلغه الاشتراك الجاري الواحد في الشهر.',
            ], $source, ValueType::MONEY, ['subscriber_revenue_monthly', 'subscribers'], ['taxBasis' => 'as_told']),
            self::read('subscriber_months', ['en' => 'Subscriber months', 'ar' => 'مجموع أشهر المشتركين'], [
                'en' => 'The months since each running subscription began, taken together.', 'ar' => 'الأشهر منذ بدء كل اشتراك جارٍ، مجموعة.',
            ], $source, ValueType::DECIMAL, "coalesce(round((sum({$age}) filter (where {$paying} and f.started_at is not null)) * 12.0 / 365, 4), 0)", $standing),
            self::ratio('average_subscriber_months', ['en' => 'Months a subscriber has stayed', 'ar' => 'متوسط أشهر بقاء المشترك'], [
                'en' => 'How long the subscribers of today have been with the product. Those who left are not in it.', 'ar' => 'المدة التي قضاها مشتركو اليوم مع المنتج. ولا يدخل فيها من غادر.',
            ], $source, ValueType::DECIMAL, ['subscriber_months', 'subscribers']),
        ];
    }
}
