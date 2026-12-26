<?php

declare(strict_types=1);

namespace App\Domain\Dashboards;

use App\Domain\Access\Permissions;

/**
 * What a dashboard widget can be — V3 §38's Widget Registry.
 *
 * §38 lists eighteen kinds and then says the thing that decides how they are built:
 * *"Use structured validated configuration. No executable custom JavaScript or SQL.
 * Revalidate authorization for every widget execution."*
 *
 * So a widget is never a query. It is a `kind` from this registry plus options drawn from
 * enumerations this registry declares, and the two paths a widget can take to its data are
 * both ones that re-check the reader:
 *
 *  - A **query widget** (`SHAPE_QUERY`) names metrics and dimensions from the analytics
 *    registries. `DashboardRenderer` hands them to the same `QueryEngine` the Explorer uses,
 *    which resolves every metric against the reader running it and refuses the ones their
 *    permissions do not cover. The stored widget carries no SQL and no company grant.
 *  - A **panel widget** (`SHAPE_PANEL`) shows an engine's own answer — the cash flow
 *    statement, the ABC classes, the reorder list. Its data comes from that engine's own
 *    endpoint, named HERE and never in the stored configuration, so a shared dashboard cannot
 *    point a widget at a path somebody chose. That endpoint enforces its own permission and
 *    its own company scope, which is the authorisation §38 asks to be revalidated.
 *
 * `permission` is the gate the renderer checks before a widget is executed at all. It is the
 * coarse one — the figure-level gates still apply inside the engine — and it exists so that a
 * dashboard shared by someone who may see profit does not even attempt the query for a reader
 * who may not.
 */
final class WidgetKind
{
    public const SHAPE_QUERY = 'query';

    public const SHAPE_PANEL = 'panel';

    /* The eight kinds that draw an answer from the analytics registries. */
    public const KPI = 'kpi';

    public const LINE_CHART = 'line_chart';

    public const BAR_CHART = 'bar_chart';

    public const AREA_CHART = 'area_chart';

    public const DONUT_CHART = 'donut_chart';

    public const RANKING = 'ranking';

    public const DATA_TABLE = 'data_table';

    public const SCORECARD = 'scorecard';

    /* The ones that show an engine's own answer. */
    public const FINANCIAL_SUMMARY = 'financial_summary';

    public const SUBSCRIPTION_METRICS = 'subscription_metrics';

    public const FORECAST = 'forecast';

    public const CASH_FLOW = 'cash_flow_forecast';

    public const ABC = 'abc_analysis';

    public const REORDER = 'smart_reorder';

    public const DATA_QUALITY = 'data_quality';

    public const INSIGHTS = 'insights';

    public const EXPENSE_ANALYSIS = 'expense_analysis';

    public const TARGETS = 'target_achievement';

    public const LEGAL_STANDING = 'legal_standing';

    public const STRATEGY_TOWER = 'strategy_tower';

    /** One part of a page of the connectivity center: which page and which part stand in the layout. */
    public const ENTERPRISE_VIEW = 'enterprise_view';

    /**
     * key => definition.
     *
     * `metrics` is [minimum, maximum] — how many figures the kind draws. `dimensions` likewise:
     * a KPI takes none, a ranking takes exactly one, a table takes up to three. `grain` says
     * whether the kind is drawn over time, which decides whether a grain may be set at all.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogue(): array
    {
        return [
            self::KPI => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Figure',
                'label_ar' => 'رقم',
                'description' => 'One figure for the period, with its movement against a comparison period.',
                'description_ar' => 'رقم واحد عن الفترة، مع حركته مقابل فترة للمقارنة.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 1],
                'dimensions' => [0, 0],
                'grain' => false,
                'size' => ['w' => 1, 'h' => 1],
            ],
            self::SCORECARD => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Scorecard',
                'label_ar' => 'بطاقة أرقام',
                'description' => 'Several figures side by side for the same period.',
                'description_ar' => 'عدة أرقام جنباً إلى جنب عن الفترة نفسها.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [2, 6],
                'dimensions' => [0, 0],
                'grain' => false,
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::LINE_CHART => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Line chart',
                'label_ar' => 'رسم خطي',
                'description' => 'How a figure moved over the period.',
                'description_ar' => 'كيف تحرّك الرقم خلال الفترة.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 3],
                'dimensions' => [0, 0],
                'grain' => true,
                'size' => ['w' => 2, 'h' => 2],
            ],
            self::AREA_CHART => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Area chart',
                'label_ar' => 'رسم مساحي',
                'description' => 'One figure over time, filled to the baseline.',
                'description_ar' => 'رقم واحد عبر الزمن، مملوء حتى خط الأساس.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 1],
                'dimensions' => [0, 0],
                'grain' => true,
                'size' => ['w' => 2, 'h' => 2],
            ],
            self::BAR_CHART => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Bar chart',
                'label_ar' => 'أعمدة',
                'description' => 'A figure compared across a grouping.',
                'description_ar' => 'رقم مقارَناً عبر تصنيف.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 1],
                'dimensions' => [1, 1],
                'grain' => false,
                'size' => ['w' => 2, 'h' => 2],
            ],
            self::DONUT_CHART => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Donut',
                'label_ar' => 'قطاعات',
                'description' => 'How a total divides between a few parts. Use it only where the parts genuinely sum.',
                'description_ar' => 'كيف ينقسم الإجمالي بين أجزاء قليلة. استخدمه فقط حين تُجمع الأجزاء فعلاً.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 1],
                'dimensions' => [1, 1],
                'grain' => false,
                'size' => ['w' => 1, 'h' => 2],
            ],
            self::RANKING => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Ranking',
                'label_ar' => 'ترتيب',
                'description' => 'The largest few of a grouping, in order, with their figures.',
                'description_ar' => 'الأكبر ضمن تصنيف، مرتّبين، مع أرقامهم.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 2],
                'dimensions' => [1, 1],
                'grain' => false,
                'size' => ['w' => 2, 'h' => 2],
            ],
            self::DATA_TABLE => [
                'shape' => self::SHAPE_QUERY,
                'label' => 'Table',
                'label_ar' => 'جدول',
                'description' => 'Rows and figures, grouped as you choose.',
                'description_ar' => 'صفوف وأرقام، مجمّعة كما تختار.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'metrics' => [1, 4],
                'dimensions' => [1, 3],
                'grain' => false,
                'size' => ['w' => 3, 'h' => 2],
            ],

            self::FINANCIAL_SUMMARY => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Financial summary',
                'label_ar' => 'الملخّص المالي',
                'description' => 'Revenue, profitability and working capital for the period.',
                'description_ar' => 'الإيراد والربحية ورأس المال العامل عن الفترة.',
                'permission' => Permissions::FINANCE_VIEW,
                'source' => 'finance',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::SUBSCRIPTION_METRICS => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Subscriptions',
                'label_ar' => 'الاشتراكات',
                'description' => 'Recurring revenue, what moved it, and what is renewing.',
                'description_ar' => 'الإيراد المتكرر، وما حرّكه، وما يُجدَّد قريباً.',
                // The same key the panel's own source requires. A widget gated on the coarser
                // grant is drawn with its label and its source name for a reader the endpoint
                // will then refuse — no figure escapes, but the screen offers something it
                // cannot deliver, and the two keys disagreeing is how that happens.
                'permission' => Permissions::SALES_VIEW_SUBSCRIPTIONS,
                'source' => 'subscriptions.movement',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::FORECAST => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Forecast',
                'label_ar' => 'التوقّع',
                'description' => 'Where a figure is heading, with the interval the method actually supports.',
                'description_ar' => 'إلى أين يتجه الرقم، مع المجال الذي تدعمه الطريقة فعلاً.',
                'permission' => Permissions::DASHBOARD_VIEW_FORECASTS,
                'source' => 'analytics.forecast',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::CASH_FLOW => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Cash flow',
                'label_ar' => 'التدفق النقدي',
                'description' => 'Expected receipts and payments, and the balance they leave.',
                'description_ar' => 'المقبوضات والمدفوعات المتوقعة، والرصيد الذي تتركه.',
                'permission' => Permissions::FINANCE_VIEW,
                'source' => 'cash-flow.statement',
                'size' => ['w' => 3, 'h' => 1],
            ],
            self::ABC => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'ABC analysis',
                'label_ar' => 'تحليل ABC',
                'description' => 'Which few account for most of it.',
                'description_ar' => 'أيّ القلّة تمثّل معظمه.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'source' => 'analytics.abc',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::REORDER => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Reorder',
                'label_ar' => 'إعادة الطلب',
                'description' => 'What is running out, and what the policy suggests ordering.',
                'description_ar' => 'ما يقترب من النفاد، وما تقترح السياسة طلبه.',
                'permission' => Permissions::INVENTORY_VIEW,
                'source' => 'analytics.reorder',
                'size' => ['w' => 3, 'h' => 1],
            ],
            self::DATA_QUALITY => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Data quality',
                'label_ar' => 'جودة البيانات',
                'description' => 'What in the mirror would make a figure wrong, and which figures.',
                'description_ar' => 'ما في المرآة قد يجعل رقماً خاطئاً، وأيّ الأرقام.',
                'permission' => Permissions::ADMIN_VIEW_SYNC_HEALTH,
                'source' => 'admin.data-quality',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::INSIGHTS => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'What needs you',
                'label_ar' => 'ما يستحق الانتباه',
                'description' => 'Findings worth a look, newest first.',
                'description_ar' => 'ملاحظات تستحق النظر، الأحدث أولاً.',
                'permission' => Permissions::DASHBOARD_VIEW,
                'source' => 'insights',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::EXPENSE_ANALYSIS => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Expenses',
                'label_ar' => 'المصروفات',
                'description' => 'Operating expenses by the category each account was classified into.',
                'description_ar' => 'المصروفات التشغيلية حسب التصنيف الذي أُعطي لكل حساب.',
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'source' => 'finance.expenses',
                'size' => ['w' => 2, 'h' => 1],
            ],
            self::TARGETS => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Targets',
                'label_ar' => 'الأهداف',
                'description' => 'Progress against the targets set for the period.',
                'description_ar' => 'التقدّم مقابل أهداف الفترة.',
                'permission' => Permissions::TARGETS_VIEW,
                'source' => 'targets',
                'size' => ['w' => 2, 'h' => 1],
            ],
            // What wants somebody, and the way to it. The work itself is done in the Legal Center.
            self::LEGAL_STANDING => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Legal and compliance',
                'label_ar' => 'الشؤون القانونية والامتثال',
                'description' => 'Confirmed breaches, what is late or waits for a decision, and the way to each.',
                'description_ar' => 'المخالفات المؤكدة، وما تأخر أو ينتظر قراراً، والطريق إلى كل منها.',
                'permission' => Permissions::LEGAL_VIEW,
                'source' => 'legal.control-tower',
                'size' => ['w' => 2, 'h' => 1],
            ],
            // What presses in the control tower of each company, and the way to it.
            self::STRATEGY_TOWER => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Strategic control tower',
                'label_ar' => 'برج التحكم الاستراتيجي',
                'description' => 'What needs somebody or wants watching at each company, inside it and outside, and the way to each.',
                'description_ar' => 'ما يحتاج إلى إجراء أو متابعة في كل شركة، داخلها وخارجها، والطريق إلى كل منها.',
                'permission' => Permissions::STRATEGY_VIEW,
                'source' => 'strategy.control-tower',
                'size' => ['w' => 2, 'h' => 2],
            ],
            self::ENTERPRISE_VIEW => [
                'shape' => self::SHAPE_PANEL,
                'label' => 'Part of a page of the connectivity center',
                'label_ar' => 'جزء من صفحة في مركز التكاملات',
                'description' => 'Figures, a course, bars or a table of any page of the center, with the days of this dashboard.',
                'description_ar' => 'أرقام أو خط زمني أو أعمدة أو جدول من أي صفحة في المركز، بأيام لوحة المعلومات هذه.',
                'permission' => Permissions::ENTERPRISE_VIEW,
                'source' => 'enterprise.view',
                'size' => ['w' => 2, 'h' => 2],
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    public static function has(string $kind): bool
    {
        return isset(self::catalogue()[$kind]);
    }

    /** @return array<string, mixed>|null */
    public static function get(string $kind): ?array
    {
        return self::catalogue()[$kind] ?? null;
    }

    public static function isQuery(string $kind): bool
    {
        return (self::get($kind)['shape'] ?? null) === self::SHAPE_QUERY;
    }

    public static function permissionFor(string $kind): ?string
    {
        return self::get($kind)['permission'] ?? null;
    }
}
