<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * The complete permission catalogue.
 *
 * Permissions are declared here (not in the database) so that code can reference them as
 * constants and so that a review of what the platform can expose is a single file read.
 * The seeder mirrors this list into the `permissions` table.
 *
 * `sensitive` marks figures the owner may not want every viewer to see: unit costs, margin,
 * profit, bank and cash balances, supplier pricing, and the audit trail.
 */
final class Permissions
{
    // Dashboard
    public const DASHBOARD_VIEW = 'dashboard.view';

    // Sales
    public const SALES_VIEW = 'sales.view';

    public const SALES_VIEW_ORDER_DETAIL = 'sales.view_order_detail';

    public const SALES_VIEW_CUSTOMERS = 'sales.view_customers';

    // Finance
    public const FINANCE_VIEW = 'finance.view';

    public const FINANCE_VIEW_PROFIT = 'finance.view_profit';

    public const FINANCE_VIEW_EXPENSES = 'finance.view_expenses';

    /**
     * Payroll-related expenses, separately from the rest of the expense group.
     *
     * V3 §27 lists "View payroll-related expenses" as an independent permission and §26 qualifies
     * payroll with "where authorized". Salaries are the one expense a business routinely withholds
     * from the people who may otherwise see its whole cost base, and until this grant existed
     * `finance.view_expenses` opened them along with the rent.
     *
     * It narrows rather than widens: a reader holding `finance.view_expenses` and not this one now
     * sees less than before. What counts as payroll comes from the local account mapping, because
     * Odoo has no account type for it — so on an unmapped chart this withholds nothing, which is a
     * data-quality finding rather than a protection.
     */
    public const FINANCE_VIEW_PAYROLL_EXPENSES = 'finance.view_payroll_expenses';

    public const FINANCE_VIEW_RECEIVABLES = 'finance.view_receivables';

    public const FINANCE_VIEW_PAYABLES = 'finance.view_payables';

    public const FINANCE_VIEW_BANK_BALANCES = 'finance.view_bank_balances';

    /**
     * Enter and decide on a planning assumption in the cash flow forecast.
     *
     * V3 §35 asks for *local approved* planning assumptions, which makes approval an authority of
     * its own. Reading a cash statement and putting a figure into one are different acts: the first
     * reports what the records say, the second adds money to the forecast on nobody's evidence but
     * a person's word. A reader holding `finance.view` sees the plans and the statement; it takes
     * this grant to add one, approve one, reject one or withdraw one, and the row keeps the name of
     * whoever did.
     *
     * Deliberately on no system role but the owner's, exactly as `inventory.decide_reorder` is.
     * Granting it to Accountant or Manager on the morning this ships would hand every existing
     * holder of those roles a say over the cash forecast that nobody asked for. The owner grants it
     * per person, which is §27's "deny unless authorized" read as written.
     *
     * It is not marked sensitive: the grant creates figures rather than revealing any, and what a
     * plan is worth is already withheld behind the statement's own permissions.
     */
    public const FINANCE_PLAN_CASH = 'finance.plan_cash';

    // Inventory
    public const INVENTORY_VIEW = 'inventory.view';

    public const INVENTORY_VIEW_VALUATION = 'inventory.view_valuation';

    public const INVENTORY_MANAGE_THRESHOLDS = 'inventory.manage_thresholds';

    /**
     * Approving, rejecting and annotating a reorder recommendation (V3 §34).
     *
     * Separate from managing thresholds, which is the authority to say *when to warn me*. This is
     * the authority to say *buy this* — a purchasing judgement with the owner's money behind it, and
     * §27's rule is to deny unless authorised rather than to read one permission as implying
     * another. Nothing under it writes to Odoo or raises an order anywhere; it records what a named
     * person decided, which is what §34 means by an explicit local status.
     *
     * Deliberately on no system role but the owner's. Granting it to Manager or Inventory viewer
     * along with the thresholds they already manage would hand every existing holder of those roles
     * a new authority over spending that nobody asked for, on the morning this ships. The owner
     * grants it, per person, which is §27's "deny unless authorized" read as written.
     */
    public const INVENTORY_DECIDE_REORDER = 'inventory.decide_reorder';

    // Products and brands (brands are a local-only concept)
    public const PRODUCTS_VIEW = 'products.view';

    public const PRODUCTS_VIEW_COST = 'products.view_cost';

    public const PRODUCTS_MANAGE_BRANDS = 'products.manage_brands';

    // Purchases
    public const PURCHASES_VIEW = 'purchases.view';

    public const PURCHASES_VIEW_SUPPLIER_PRICING = 'purchases.view_supplier_pricing';

    // Reports
    public const REPORTS_VIEW = 'reports.view';

    public const REPORTS_EXPORT = 'reports.export';

    public const REPORTS_VIEW_COMBINED = 'reports.view_combined';

    // Targets
    public const TARGETS_VIEW = 'targets.view';

    public const TARGETS_MANAGE = 'targets.manage';

    // Notifications
    public const NOTIFICATIONS_MANAGE_RULES = 'notifications.manage_rules';

    // Administration
    public const ADMIN_VIEW = 'admin.view';

    public const ADMIN_MANAGE_USERS = 'admin.manage_users';

    public const ADMIN_MANAGE_ROLES = 'admin.manage_roles';

    public const ADMIN_MANAGE_COMPANIES = 'admin.manage_companies';

    public const ADMIN_MANAGE_ODOO = 'admin.manage_odoo';

    public const ADMIN_RUN_SYNC = 'admin.run_sync';

    public const ADMIN_VIEW_SYNC_HEALTH = 'admin.view_sync_health';

    public const ADMIN_VIEW_AUDIT_LOG = 'admin.view_audit_log';

    public const ADMIN_MANAGE_SETTINGS = 'admin.manage_settings';

    /** Ask the AI questions. Separate from configuring it, which is an owner's decision. */
    public const AI_USE = 'ai.use';

    /**
     * Configure the AI Core: the gateway, which providers exist, what each is approved to
     * receive, and what may be spent. Sensitive — approving a provider decides what leaves the
     * building.
     */
    public const AI_MANAGE = 'ai.manage';

    /**
     * key => [group, name, name_ar, sensitive, description, description_ar]
     *
     * Both descriptions are here rather than only in the `permissions` table, because §28 asks
     * for "understandable permission descriptions" on a screen that is read in Arabic by
     * default, and a column seeded in English is not that.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: string, 5: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::DASHBOARD_VIEW => ['dashboard', 'View dashboard', 'عرض لوحة التحكم', false, 'Open the executive dashboard and its summary cards.', 'فتح اللوحة الرئيسية وبطاقاتها الموجزة.'],

            self::SALES_VIEW => ['sales', 'View sales', 'عرض المبيعات', false, 'Sales totals, trends and order counts.', 'إجمالي المبيعات واتجاهها وعدد الطلبات.'],
            self::SALES_VIEW_ORDER_DETAIL => ['sales', 'View order detail', 'عرض تفاصيل الطلب', false, 'Individual order lines and amounts.', 'بنود كل طلب ومبالغها.'],
            self::SALES_VIEW_CUSTOMERS => ['sales', 'View customers', 'عرض العملاء', false, 'Customer names, ranking and purchase history.', 'أسماء العملاء وترتيبهم وسجل شرائهم.'],

            self::FINANCE_VIEW => ['finance', 'View finance', 'عرض المالية', false, 'Invoiced sales, collections and financial summaries.', 'المبيعات المفوترة والتحصيلات والملخّصات المالية.'],
            self::FINANCE_VIEW_PROFIT => ['finance', 'View profit and margin', 'عرض الأرباح والهوامش', true, 'Gross profit, net profit and margin percentages.', 'الربح الإجمالي وصافي الربح ونسب الهامش.'],
            self::FINANCE_VIEW_EXPENSES => ['finance', 'View expenses', 'عرض المصروفات', true, 'Operating expense totals and breakdown.', 'إجمالي المصروفات التشغيلية وتفصيلها.'],
            self::FINANCE_VIEW_PAYROLL_EXPENSES => ['finance', 'View payroll expenses', 'عرض مصروفات الرواتب', true, 'Salaries and other employment costs, within the expense breakdown.', 'الرواتب وتكاليف التوظيف الأخرى ضمن تفصيل المصروفات.'],
            self::FINANCE_VIEW_RECEIVABLES => ['finance', 'View receivables', 'عرض الذمم المدينة', false, 'Outstanding customer balances and ageing.', 'أرصدة العملاء المستحقة وأعمارها.'],
            self::FINANCE_VIEW_PAYABLES => ['finance', 'View payables', 'عرض الذمم الدائنة', true, 'Outstanding supplier balances and ageing.', 'أرصدة الموردين المستحقة وأعمارها.'],
            self::FINANCE_VIEW_BANK_BALANCES => ['finance', 'View bank and cash balances', 'عرض أرصدة البنوك والنقد', true, 'Balances recorded in Odoo for bank and cash accounts.', 'الأرصدة المسجّلة في أودو لحسابات البنوك والنقد.'],
            self::FINANCE_PLAN_CASH => ['finance', 'Plan cash flow assumptions', 'إدارة افتراضات التدفق النقدي', false, 'Enter, approve, reject or withdraw a planning assumption in the cash flow forecast. Local only: nothing is written to Odoo and no accounting record is created.', 'إدخال افتراض تخطيطي في توقّع التدفق النقدي أو اعتماده أو رفضه أو سحبه. محلي فقط: لا يُكتب شيء إلى أودو ولا يُنشأ قيد محاسبي.'],

            self::INVENTORY_VIEW => ['inventory', 'View inventory', 'عرض المخزون', false, 'Stock on hand, movements and low-stock alerts.', 'الكميات المتوفرة وحركات المخزون وتنبيهات النقص.'],
            self::INVENTORY_VIEW_VALUATION => ['inventory', 'View inventory valuation', 'عرض تقييم المخزون', true, 'Stock value based on cost.', 'قيمة المخزون محسوبةً على التكلفة.'],
            self::INVENTORY_MANAGE_THRESHOLDS => ['inventory', 'Manage stock thresholds', 'إدارة حدود المخزون', false, 'Set the local low-stock thresholds and the replenishment policy: service level, coverage, lead times, packaging and purchase budgets.', 'ضبط حدود النقص المحلية وسياسة التجديد: مستوى الخدمة والتغطية ومُدد التوريد والتعبئة وميزانيات الشراء.'],
            self::INVENTORY_DECIDE_REORDER => ['inventory', 'Decide on reorder recommendations', 'البتّ في توصيات إعادة الطلب', false, 'Approve, reject or annotate a reorder recommendation. Local only: nothing is written to Odoo and no purchase order is raised.', 'اعتماد توصية إعادة طلب أو رفضها أو التعليق عليها. محلي فقط: لا يُكتب شيء إلى أودو ولا يُنشأ أمر شراء.'],

            self::PRODUCTS_VIEW => ['products', 'View products', 'عرض المنتجات', false, 'Product catalogue and sales performance.', 'كتالوج المنتجات وأداء مبيعاتها.'],
            self::PRODUCTS_VIEW_COST => ['products', 'View product cost', 'عرض تكلفة المنتج', true, 'Unit cost and purchase price.', 'تكلفة الوحدة وسعر الشراء.'],
            self::PRODUCTS_MANAGE_BRANDS => ['products', 'Manage brands', 'إدارة العلامات التجارية', false, 'Create brands and assign products to them.', 'إنشاء العلامات التجارية وربط المنتجات بها.'],

            self::PURCHASES_VIEW => ['purchases', 'View purchases', 'عرض المشتريات', false, 'Purchase orders and supplier activity.', 'أوامر الشراء ونشاط الموردين.'],
            self::PURCHASES_VIEW_SUPPLIER_PRICING => ['purchases', 'View supplier pricing', 'عرض أسعار الموردين', true, 'Unit prices agreed with suppliers.', 'أسعار الوحدة المتفق عليها مع الموردين.'],

            self::REPORTS_VIEW => ['reports', 'View reports', 'عرض التقارير', false, 'Open the reporting module.', 'فتح وحدة التقارير.'],
            self::REPORTS_EXPORT => ['reports', 'Export reports', 'تصدير التقارير', false, 'Download reports as PDF or Excel.', 'تنزيل التقارير بصيغة PDF أو Excel.'],
            self::REPORTS_VIEW_COMBINED => ['reports', 'View combined reports', 'عرض التقارير المجمعة', false, 'Aggregated management figures across companies.', 'أرقام إدارية مجمّعة عبر أكثر من شركة.'],

            self::TARGETS_VIEW => ['targets', 'View targets', 'عرض الأهداف', false, 'Sales targets and progress.', 'أهداف المبيعات ونسب تحقّقها.'],
            self::TARGETS_MANAGE => ['targets', 'Manage targets', 'إدارة الأهداف', false, 'Create and edit sales targets.', 'إنشاء أهداف المبيعات وتعديلها.'],

            self::NOTIFICATIONS_MANAGE_RULES => ['notifications', 'Manage alert rules', 'إدارة قواعد التنبيهات', false, 'Create and edit the conditions that raise alerts.', 'إنشاء الشروط التي ترفع التنبيهات وتعديلها.'],

            self::ADMIN_VIEW => ['admin', 'Open admin panel', 'فتح لوحة الإدارة', false, 'Access the administration area.', 'الدخول إلى منطقة الإدارة.'],
            self::ADMIN_MANAGE_USERS => ['admin', 'Manage users', 'إدارة المستخدمين', false, 'Invite, edit, suspend and remove users.', 'دعوة المستخدمين وتعديلهم وإيقافهم وحذفهم.'],
            self::ADMIN_MANAGE_ROLES => ['admin', 'Manage roles', 'إدارة الأدوار', false, 'Create roles and change their permissions.', 'إنشاء الأدوار وتغيير صلاحياتها.'],
            self::ADMIN_MANAGE_COMPANIES => ['admin', 'Manage companies', 'إدارة الشركات', false, 'Enable companies and set display names and colours.', 'تفعيل الشركات وضبط أسماء العرض والألوان.'],
            self::ADMIN_MANAGE_ODOO => ['admin', 'Manage Odoo connection', 'إدارة اتصال أودو', true, 'Install API keys and change connection settings.', 'تركيب مفاتيح واجهة البرمجة وتغيير إعدادات الاتصال.'],
            self::ADMIN_RUN_SYNC => ['admin', 'Run synchronisation', 'تشغيل المزامنة', false, 'Trigger a manual sync.', 'تشغيل مزامنة يدوية.'],
            self::ADMIN_VIEW_SYNC_HEALTH => ['admin', 'View sync health', 'عرض حالة المزامنة', false, 'Sync history, freshness and errors.', 'سجل المزامنة وحداثة البيانات وأخطاؤها.'],
            self::ADMIN_VIEW_AUDIT_LOG => ['admin', 'View audit log', 'عرض سجل التدقيق', true, 'Who did what, and when.', 'من فعل ماذا، ومتى.'],
            self::ADMIN_MANAGE_SETTINGS => ['admin', 'Manage settings', 'إدارة الإعدادات', false, 'Application settings and defaults.', 'إعدادات التطبيق وقيمه الافتراضية.'],

            self::AI_USE => ['ai', 'Ask the AI', 'سؤال الذكاء الاصطناعي', false, 'Ask business questions in the AI assistant.', 'طرح أسئلة عن العمل على المساعد الذكي.'],
            self::AI_MANAGE => ['ai', 'Configure the AI', 'ضبط الذكاء الاصطناعي', true, 'The gateway, the providers, what each may receive, and what may be spent.', 'البوابة والمزوّدون، وما يجوز أن يصل كلّاً منهم، وما يجوز إنفاقه.'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    /** @return list<string> */
    public static function sensitive(): array
    {
        return array_keys(array_filter(self::catalogue(), fn (array $p) => $p[3] === true));
    }

    /**
     * The modules the catalogue is grouped into, in the order it lists them.
     *
     * §28 asks the permission matrix to let an administrator "enable or disable modules" — so
     * the grouping has to be something the screen can act on, not a label it invents. It is the
     * first field of each catalogue entry, and this is that field read in order so that the two
     * cannot fall out of step.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        $seen = [];

        foreach (self::catalogue() as [$group]) {
            $seen[$group] = true;
        }

        return array_keys($seen);
    }
}
