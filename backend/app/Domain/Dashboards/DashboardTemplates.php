<?php

declare(strict_types=1);

namespace App\Domain\Dashboards;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;

/**
 * Starter layouts — V3 §38's *"business-profile templates"* and *"role-specific dashboards"*.
 *
 * A blank canvas is a poor first screen for somebody who did not build the product, so a new
 * dashboard can start from one of these. They are starting points and nothing more: the moment
 * one is used it becomes an ordinary dashboard the owner can change, and `template` on the row
 * only records where it came from so "reset" knows what to put back.
 *
 * `activities` names the §15 business activities a template suits, so a company that sells no
 * subscriptions is not offered the subscription template. An empty list means every business.
 * Relevance only: §15 is explicit that an activity narrows what is offered and never grants
 * anything, so a template hidden here is still perfectly buildable by hand.
 */
final class DashboardTemplates
{
    public const EXECUTIVE = 'executive';

    public const SALES = 'sales';

    public const FINANCE = 'finance';

    public const INVENTORY = 'inventory';

    public const SUBSCRIPTIONS = 'subscriptions';

    /** Beginnings out of the pages of the connectivity center, one for each kind of business. */
    public const TOWER_GOODS = 'tower_goods';

    public const TOWER_SOFTWARE = 'tower_software';

    public const TOWER_SERVICES = 'tower_services';

    public const BLANK = 'blank';

    /** @return array<string, array<string, mixed>> */
    public static function catalogue(): array
    {
        return [
            self::EXECUTIVE => [
                'label' => 'The whole business',
                'label_ar' => 'العمل كلّه',
                'description' => 'Revenue, profit and cash, the findings that need you, and where it came from.',
                'description_ar' => 'الإيراد والربح والنقد، والملاحظات التي تستحق انتباهك، ومن أين جاء.',
                'activities' => [],
                'widgets' => [
                    self::figure('w1', 'revenue', ComparisonMode::LAST_YEAR),
                    self::figure('w2', 'gross_profit', ComparisonMode::LAST_YEAR),
                    self::figure('w3', 'collections', ComparisonMode::PREVIOUS),
                    self::figure('w4', 'outstanding_balance', ComparisonMode::PREVIOUS),
                    self::chart('w5', WidgetKind::LINE_CHART, ['revenue', 'gross_profit'], Grain::MONTH, 2, 2),
                    ['id' => 'w6', 'kind' => WidgetKind::INSIGHTS, 'width' => 2, 'height' => 1],
                    self::ranking('w7', 'revenue', 'customer', 2, 2),
                ],
            ],
            self::SALES => [
                'label' => 'Sales',
                'label_ar' => 'المبيعات',
                'description' => 'What sold, to whom, and how the period compares.',
                'description_ar' => 'ما بيع، ولمن، وكيف تقارن الفترة.',
                'activities' => [],
                'widgets' => [
                    self::figure('w1', 'revenue', ComparisonMode::PREVIOUS),
                    self::figure('w2', 'order_count', ComparisonMode::PREVIOUS),
                    self::figure('w3', 'average_order_value', ComparisonMode::PREVIOUS),
                    self::chart('w4', WidgetKind::BAR_CHART, ['revenue'], null, 2, 2, 'product'),
                    self::ranking('w5', 'revenue', 'customer', 2, 2),
                    self::chart('w6', WidgetKind::AREA_CHART, ['revenue'], Grain::WEEK, 2, 2),
                ],
            ],
            self::FINANCE => [
                'label' => 'Finance',
                'label_ar' => 'المالية',
                'description' => 'Invoiced sales, what is owed in each direction, and the cash it leaves.',
                'description_ar' => 'المبيعات المفوترة، وما هو مستحق في الاتجاهين، والنقد المتبقي.',
                'activities' => [],
                'widgets' => [
                    ['id' => 'w1', 'kind' => WidgetKind::FINANCIAL_SUMMARY, 'width' => 2, 'height' => 1],
                    self::figure('w2', 'outstanding_balance', ComparisonMode::PREVIOUS),
                    self::figure('w3', 'collection_rate', ComparisonMode::PREVIOUS),
                    ['id' => 'w4', 'kind' => WidgetKind::CASH_FLOW, 'width' => 3, 'height' => 1],
                    ['id' => 'w5', 'kind' => WidgetKind::EXPENSE_ANALYSIS, 'width' => 2, 'height' => 1],
                ],
            ],
            self::INVENTORY => [
                'label' => 'Inventory',
                'label_ar' => 'المخزون',
                'description' => 'What is on hand, what is running out, and what is sitting still.',
                'description_ar' => 'ما هو متوفر، وما يقترب من النفاد، وما هو راكد.',
                'activities' => [ActivityRegistry::TRADING, ActivityRegistry::RETAIL, ActivityRegistry::WHOLESALE, ActivityRegistry::ECOMMERCE],
                'widgets' => [
                    self::figure('w1', 'stock_quantity', ComparisonMode::NONE),
                    self::figure('w2', 'inventory_value', ComparisonMode::NONE),
                    self::figure('w3', 'inventory_turnover', ComparisonMode::PREVIOUS),
                    ['id' => 'w4', 'kind' => WidgetKind::REORDER, 'width' => 3, 'height' => 1],
                    ['id' => 'w5', 'kind' => WidgetKind::ABC, 'width' => 2, 'height' => 1],
                ],
            ],
            self::SUBSCRIPTIONS => [
                'label' => 'Subscriptions',
                'label_ar' => 'الاشتراكات',
                'description' => 'Recurring revenue, what moved it, and what renews next.',
                'description_ar' => 'الإيراد المتكرر، وما حرّكه، وما يُجدَّد تالياً.',
                'activities' => [ActivityRegistry::SAAS],
                'widgets' => [
                    self::figure('w1', 'recurring_revenue', ComparisonMode::PREVIOUS),
                    self::figure('w2', 'annual_recurring_revenue', ComparisonMode::PREVIOUS),
                    self::figure('w3', 'active_subscriptions', ComparisonMode::PREVIOUS),
                    ['id' => 'w4', 'kind' => WidgetKind::SUBSCRIPTION_METRICS, 'width' => 3, 'height' => 1],
                    self::figure('w5', 'revenue_per_subscribed_customer', ComparisonMode::PREVIOUS),
                ],
            ],
            self::TOWER_GOODS => [
                'label' => 'The day of a company that sells goods',
                'label_ar' => 'يوم شركة تبيع البضائع',
                'description' => 'What wants a hand today, orders, deliveries and money, out of the connectivity center.',
                'description_ar' => 'ما يحتاج إلى تدخّل اليوم، والطلبات والتوصيل والمال، من مركز التكاملات.',
                'permission' => Permissions::ENTERPRISE_VIEW,
                'activities' => [
                    ActivityRegistry::TRADING, ActivityRegistry::RETAIL, ActivityRegistry::WHOLESALE, ActivityRegistry::ECOMMERCE, ActivityRegistry::COSMETICS, ActivityRegistry::FOOD_SUPPLEMENTS, ActivityRegistry::IMPORT_EXPORT, ActivityRegistry::LOGISTICS,
                ],
                'widgets' => [
                    self::part('w1', 'tower.areas', 'areas', 4, 1), self::part('w2', 'tower.today', 'now', 2, 2), self::part('w3', 'tower.today', 'waits', 2, 2),
                    self::part('w4', 'commerce.orders', 'at_a_glance', 2, 1), self::part('w5', 'supply.delivery', 'glance', 2, 1), self::part('w6', 'tower.today', 'sources', 2, 1),
                ],
            ],
            self::TOWER_SOFTWARE => [
                'label' => 'The day of a software company',
                'label_ar' => 'يوم شركة برمجيات',
                'description' => 'What wants a hand today, the services, the subscriptions and the targets, out of the connectivity center.',
                'description_ar' => 'ما يحتاج إلى تدخّل اليوم، والخدمات والاشتراكات والأهداف، من مركز التكاملات.',
                'permission' => Permissions::ENTERPRISE_VIEW,
                'activities' => [ActivityRegistry::SAAS, ActivityRegistry::SOFTWARE, ActivityRegistry::HOSTING, ActivityRegistry::MOBILE_APPS, ActivityRegistry::DIGITAL_SERVICES],
                'widgets' => [
                    self::part('w1', 'tower.areas', 'areas', 4, 1), self::part('w2', 'tower.today', 'now', 2, 2), self::part('w3', 'technology.services', 'services', 2, 2),
                    self::part('w4', 'tower.targets', 'counts', 2, 1), self::part('w5', 'tower.today', 'waits', 2, 2), self::part('w6', 'tower.today', 'sources', 2, 1),
                ],
            ],
            self::TOWER_SERVICES => [
                'label' => 'The day of a company that serves',
                'label_ar' => 'يوم شركة خدمات',
                'description' => 'What wants a hand today, what waits for a decision, the targets and what holds work up.',
                'description_ar' => 'ما يحتاج إلى تدخّل اليوم، وما ينتظر قراراً، والأهداف، وما يعطّل العمل.',
                'permission' => Permissions::ENTERPRISE_VIEW,
                'activities' => [ActivityRegistry::SERVICES, ActivityRegistry::PROJECTS],
                'widgets' => [
                    self::part('w1', 'tower.areas', 'areas', 4, 1), self::part('w2', 'tower.today', 'now', 2, 2), self::part('w3', 'tower.today', 'waits', 2, 2),
                    self::part('w4', 'tower.targets', 'counts', 2, 1), self::part('w5', 'excellence.holdups', 'holdups', 2, 2), self::part('w6', 'tower.decisions', 'steps', 2, 1),
                ],
            ],
            self::BLANK => [
                'label' => 'Empty',
                'label_ar' => 'فارغة',
                'description' => 'Start with nothing and add what you want.',
                'description_ar' => 'ابدأ من لا شيء وأضف ما تريد.',
                'activities' => [],
                'widgets' => [],
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function has(string $key): bool
    {
        return isset(self::catalogue()[$key]);
    }

    /**
     * The widgets of a template, validated exactly as a hand-built layout is.
     *
     * Running them through `DashboardLayout` rather than trusting them is deliberate: a
     * template that named a metric the registry no longer carries would otherwise install a
     * dashboard that fails every time it is opened, and the failure would be reported against
     * the owner's dashboard rather than against the template that caused it.
     *
     * @return list<array<string, mixed>>
     */
    public static function widgets(string $key): array
    {
        return DashboardLayout::validate(self::catalogue()[$key]['widgets'] ?? []);
    }

    /** One block of a page of the connectivity center, by the days of the dashboard. */
    private static function part(string $id, string $view, string $block, int $width, int $height): array
    {
        return ['id' => $id, 'kind' => WidgetKind::ENTERPRISE_VIEW, 'view' => $view, 'block' => $block, 'width' => $width, 'height' => $height];
    }

    /** @return array<string, mixed> */
    private static function figure(string $id, string $metric, string $compare): array
    {
        return [
            'id' => $id,
            'kind' => WidgetKind::KPI,
            'metrics' => [$metric],
            'compare' => $compare,
            'width' => 1,
            'height' => 1,
        ];
    }

    /**
     * @param  list<string>  $metrics
     * @return array<string, mixed>
     */
    private static function chart(
        string $id,
        string $kind,
        array $metrics,
        ?string $grain,
        int $width,
        int $height,
        ?string $dimension = null,
    ): array {
        return [
            'id' => $id,
            'kind' => $kind,
            'metrics' => $metrics,
            'dimensions' => $dimension === null ? [] : [$dimension],
            'grain' => $grain,
            'width' => $width,
            'height' => $height,
        ];
    }

    /** @return array<string, mixed> */
    private static function ranking(string $id, string $metric, string $dimension, int $width, int $height): array
    {
        return [
            'id' => $id,
            'kind' => WidgetKind::RANKING,
            'metrics' => [$metric],
            'dimensions' => [$dimension],
            'sort' => $metric,
            'direction' => 'desc',
            'limit' => 8,
            'width' => $width,
            'height' => $height,
        ];
    }
}
