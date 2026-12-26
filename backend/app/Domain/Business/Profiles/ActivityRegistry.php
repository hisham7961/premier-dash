<?php

declare(strict_types=1);

namespace App\Domain\Business\Profiles;

/**
 * The kinds of business a company can be told it does — V3 §15's nine.
 *
 * Eight activity modules and one preset. §15 lists nine "supported initial profiles", the ninth
 * being "mixed business activities", which is not a ninth kind of business: it is the state of
 * having several of the other eight enabled. Treating it as a module would mean a company could
 * be "mixed" and nothing else, which describes nothing. So it is a preset that turns several on,
 * and `BusinessProfile::describe()` calls a company with more than one activity mixed whether or
 * not the preset was used.
 *
 * Every id named here is real and checked: `ActivityRegistryTest` resolves each metric group
 * against `MetricRegistry`, each dimension against `DimensionRegistry`, each agent against
 * `AgentRegistry` and each forecast metric against the registry's own ids, so this file cannot
 * drift into naming figures and specialists that do not exist.
 */
final class ActivityRegistry
{
    /**
     * Figures over what a company connected. They are of use to whoever has such a source, whatever the business is, and
     * nobody sees them who has none.
     */
    private const array OF_CONNECTED_SOURCES = ['stores', 'gateways', 'bank', 'advertising', 'parcels', 'services', 'subscribers'];

    /** @var array<string, BusinessActivity>|null */
    private static ?array $cache = null;

    public const TRADING = 'trading';

    public const RETAIL = 'retail';

    public const WHOLESALE = 'wholesale';

    public const ECOMMERCE = 'ecommerce';

    public const SERVICES = 'services';

    public const SAAS = 'saas';

    public const SOFTWARE = 'software';

    public const PROJECTS = 'projects';

    /*
     * The seven V4 §15 adds.
     *
     * §15 names thirteen activities and this registry held six of them (plus `projects`, which
     * §15 does not name and V3 does). Each of these is a real kind of business in the markets
     * this platform targets, and each brings a topic of law the first eight do not: a cosmetics
     * importer meets product registration, a hosting company meets data residency, a logistics
     * company meets customs on somebody else's goods.
     *
     * They extend THIS registry rather than a second table, which is what §15 and
     * `docs/v4/ARCHITECTURE_AND_REUSE.md` both require: "V4 extends BusinessActivity rather than
     * adding a second activity table".
     */
    public const COSMETICS = 'cosmetics';

    public const FOOD_SUPPLEMENTS = 'food_supplements';

    public const IMPORT_EXPORT = 'import_export';

    public const HOSTING = 'hosting';

    public const MOBILE_APPS = 'mobile_apps';

    public const LOGISTICS = 'logistics';

    public const DIGITAL_SERVICES = 'digital_services';

    /**
     * §15's ninth profile. Not a module: a preset that enables several.
     *
     * @var string
     */
    public const MIXED_PRESET = 'mixed';

    /**
     * What the `mixed` preset turns on.
     *
     * Trading, services and projects — the three that between them cover a company selling
     * goods, selling time, and delivering against contracts, which is what an owner choosing
     * "mixed" is usually describing. They can each be turned off afterwards: §15 says a company
     * is not permanently bound to one preset, so a preset is a starting point and nothing more.
     *
     * @var list<string>
     */
    public const MIXED_ENABLES = [self::TRADING, self::SERVICES, self::PROJECTS];

    /** @return array<string, BusinessActivity> */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function get(string $key): ?BusinessActivity
    {
        return self::all()[$key] ?? null;
    }

    /**
     * The activity keys a preset enables.
     *
     * Every activity is its own preset; `mixed` is the only one that enables more than itself.
     *
     * @return list<string>
     */
    public static function preset(string $key): array
    {
        if ($key === self::MIXED_PRESET) {
            return self::MIXED_ENABLES;
        }

        return self::has($key) ? [$key] : [];
    }

    /** @return list<string> */
    public static function presets(): array
    {
        return [...self::keys(), self::MIXED_PRESET];
    }

    /** @return array<string, BusinessActivity> */
    private static function build(): array
    {
        $activities = [
            new BusinessActivity(
                key: self::TRADING,
                label: 'Product trading and distribution',
                labelAr: 'تجارة وتوزيع المنتجات',
                description: 'Buying and selling physical goods, held in stock and delivered.',
                descriptionAr: 'شراء وبيع سلع مادية تُحفظ في المخزون وتُسلَّم.',
                // Everything: this is the business Premier was built for, and the activity whose
                // relevance filter removes nothing is the honest default.
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['product', 'product_type', 'brand', 'category', 'customer', 'warehouse', 'stock_location', 'expiry_window', 'transfer_status', 'delivery_status', 'country', 'city', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'qty_delivered', 'collections'],
                agents: ['executive', 'sales', 'inventory', 'purchasing', 'product', 'cfo'],
                // §15's legal dimension. Topics worth RESEARCHING for a business that buys and
                // sells physical goods — never a claim that any of them applies. Customs because
                // goods cross borders, licensing because trading is a licensed activity nearly
                // everywhere this platform targets.
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'customs_and_trade', 'licensing', 'company_formation', 'accounting_and_audit', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::RETAIL,
                label: 'Retail',
                labelAr: 'البيع بالتجزئة',
                description: 'Selling to end customers, where the basket and the branch matter more than the account.',
                descriptionAr: 'البيع للمستهلك النهائي، حيث تهم السلة والفرع أكثر من الحساب.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'invoices', 'payments',
                    'products', 'stock', 'reports', 'targets',
                ],
                // No `customer` dimension by default: a retail counter sale is usually booked to
                // one walk-in partner, so cutting revenue by customer produces one enormous bar
                // and says nothing. It is still available to anyone who asks for it.
                dimensions: ['product', 'brand', 'category', 'warehouse', 'expiry_window', 'city', 'payment_status', 'payment_journal', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'order_count'],
                agents: ['executive', 'sales', 'inventory', 'product', 'cfo'],
                terminology: ['order' => 'Sale', 'orders' => 'Sales', 'customer' => 'Shopper'],
                terminologyAr: ['order' => 'عملية بيع', 'orders' => 'عمليات البيع', 'customer' => 'المتسوّق'],
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'licensing', 'employment', 'payroll_and_social', 'company_formation', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products'],
            ),
            new BusinessActivity(
                key: self::WHOLESALE,
                label: 'Wholesale',
                labelAr: 'البيع بالجملة',
                description: 'Selling in bulk to trade customers on account, where terms and collection matter.',
                descriptionAr: 'البيع بالجملة لعملاء تجاريين بالحساب، حيث تهم الشروط والتحصيل.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'customers', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'brand', 'category', 'warehouse', 'expiry_window', 'supplier', 'salesperson', 'payment_status', 'country', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'outstanding_balance', 'collections'],
                agents: ['executive', 'cfo', 'sales', 'customer', 'inventory', 'purchasing'],
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'customs_and_trade', 'licensing', 'company_formation', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::ECOMMERCE,
                label: 'E-commerce',
                labelAr: 'التجارة الإلكترونية',
                description: 'Selling online, where the channel and the delivery are part of the sale.',
                descriptionAr: 'البيع عبر الإنترنت، حيث تُعد القناة والتسليم جزءاً من البيع.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'invoices', 'payments', 'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['sales_channel', 'product', 'brand', 'category', 'customer', 'country', 'city', 'delivery_status', 'transfer_status', 'payment_status', 'payment_journal', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'order_count', 'average_order_value', 'qty_delivered'],
                agents: ['executive', 'sales', 'customer', 'product', 'inventory', 'forecasting'],
                // Data and privacy because an online shop holds customer records by construction,
                // and the cross-border VAT question is the one an e-commerce owner is most often
                // surprised by.
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'data_and_privacy', 'licensing', 'customs_and_trade', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::SERVICES,
                label: 'Services',
                labelAr: 'الخدمات',
                description: 'Selling work rather than goods: nothing is held in stock and nothing is delivered from a warehouse.',
                descriptionAr: 'بيع العمل لا السلع: لا شيء يُحفظ في المخزون ولا يُسلَّم من مستودع.',
                // No inventory, no products, no quantity: a services company has no stock to
                // value and no units to deliver, and showing it an inventory page that reads zero
                // is worse than not showing it one. The figures still exist and still answer.
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product_type', 'salesperson', 'sales_team', 'invoice_status', 'payment_status', 'country', 'city', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections', 'outstanding_balance'],
                agents: ['executive', 'cfo', 'customer', 'sales', 'accounting'],
                terminology: ['order' => 'Engagement', 'orders' => 'Engagements', 'product' => 'Service', 'products' => 'Services'],
                terminologyAr: ['order' => 'ارتباط', 'orders' => 'الارتباطات', 'product' => 'خدمة', 'products' => 'الخدمات'],
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'withholding_tax', 'employment', 'payroll_and_social', 'licensing', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::SAAS,
                label: 'SaaS and subscriptions',
                labelAr: 'البرمجيات كخدمة والاشتراكات',
                description: 'Recurring revenue, where what matters is renewal and retention rather than a delivered quantity.',
                descriptionAr: 'إيراد متكرر، حيث يهم التجديد والاحتفاظ لا الكمية المسلَّمة.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'country', 'currency', 'invoice_status', 'payment_status', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections', 'customer_count'],
                agents: ['executive', 'cfo', 'customer', 'forecasting', 'accounting'],
                terminology: ['order' => 'Subscription', 'orders' => 'Subscriptions', 'customer' => 'Subscriber'],
                terminologyAr: ['order' => 'اشتراك', 'orders' => 'الاشتراكات', 'customer' => 'المشترك'],
                // The digital-services VAT question and the data one are the two a subscription
                // business most often meets first, and both are jurisdiction-by-jurisdiction.
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'data_and_privacy', 'withholding_tax', 'licensing', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::SOFTWARE,
                label: 'Software and applications',
                labelAr: 'البرمجيات والتطبيقات',
                description: 'Selling licences and bespoke development, invoiced against milestones rather than shipped.',
                descriptionAr: 'بيع التراخيص والتطوير المخصص، يُفوتر وفق مراحل لا يُشحن.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'salesperson', 'invoice_status', 'payment_status', 'currency', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections'],
                agents: ['executive', 'cfo', 'sales', 'customer', 'accounting'],
                terminology: ['order' => 'Contract', 'orders' => 'Contracts'],
                terminologyAr: ['order' => 'عقد', 'orders' => 'العقود'],
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'withholding_tax', 'data_and_privacy', 'employment', 'licensing', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::PROJECTS,
                label: 'Projects and contracts',
                labelAr: 'المشاريع والعقود',
                description: 'Delivering against contracts, where the figure that matters is invoiced against committed.',
                descriptionAr: 'التنفيذ وفق عقود، حيث الرقم المهم هو المفوتر مقابل الملتزم به.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'quantity', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'purchase-orders', 'suppliers',
                    'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product_type', 'salesperson', 'order_status', 'invoice_status', 'payment_status', 'country', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'qty_undelivered', 'collections'],
                agents: ['executive', 'cfo', 'sales', 'customer', 'accounting', 'purchasing'],
                terminology: ['order' => 'Contract', 'orders' => 'Contracts', 'qty_undelivered' => 'Uninvoiced commitment'],
                terminologyAr: ['order' => 'عقد', 'orders' => 'العقود', 'qty_undelivered' => 'التزام غير مفوتر'],
                obligationFamilies: ['corporate_tax', 'value_added_tax', 'withholding_tax', 'employment', 'payroll_and_social', 'licensing', 'accounting_and_audit', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),

            /*
             * V4 §15's seven. Each one's figures are modelled on the nearest of the eight above,
             * because an activity that declared metric groups nothing serves would narrow the
             * product to an empty screen — the one thing a relevance filter must never do. What
             * is genuinely new about each is the families of obligation it brings into play.
             */
            new BusinessActivity(
                key: self::COSMETICS,
                label: 'Cosmetics and personal care',
                labelAr: 'مستحضرات التجميل والعناية الشخصية',
                description: 'Products a regulator registers by name before they may be sold, with batches and shelf lives.',
                descriptionAr: 'منتجات تُسجّلها الجهة بالاسم قبل بيعها، بدفعات وصلاحيات.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['product', 'brand', 'category', 'customer', 'warehouse', 'expiry_window', 'country', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'qty_delivered'],
                agents: ['executive', 'sales', 'inventory', 'product', 'cfo'],
                // `sector_specific` is the one that matters: product registration, ingredient
                // restrictions and labelling are not corporate tax and not customs, and a
                // cosmetics business whose compliance screen showed only the general topics would
                // be missing the whole of what makes it a cosmetics business.
                obligationFamilies: ['sector_specific', 'licensing', 'customs_and_trade', 'value_added_tax', 'corporate_tax', 'company_formation', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::FOOD_SUPPLEMENTS,
                label: 'Food supplements',
                labelAr: 'المكمّلات الغذائية',
                description: 'Products a health authority registers and whose claims it polices, with batches and expiry dates.',
                descriptionAr: 'منتجات تُسجّلها جهة صحية وتراقب ادعاءاتها، بدفعات وتواريخ انتهاء.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['product', 'brand', 'category', 'customer', 'warehouse', 'expiry_window', 'country', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'qty_delivered'],
                agents: ['executive', 'sales', 'inventory', 'product', 'cfo'],
                obligationFamilies: ['sector_specific', 'licensing', 'customs_and_trade', 'value_added_tax', 'corporate_tax', 'company_formation', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::IMPORT_EXPORT,
                label: 'Import and export',
                labelAr: 'الاستيراد والتصدير',
                description: 'Moving goods across borders, where the declaration and the tariff matter as much as the sale.',
                descriptionAr: 'نقل البضائع عبر الحدود، حيث يهم البيان الجمركي والتعرفة بقدر البيع.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['product', 'category', 'customer', 'warehouse', 'country', 'currency', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'qty_delivered'],
                agents: ['executive', 'sales', 'purchasing', 'inventory', 'cfo'],
                obligationFamilies: ['customs_and_trade', 'licensing', 'value_added_tax', 'corporate_tax', 'sector_specific', 'company_formation', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'products', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::HOSTING,
                label: 'Hosting and data centres',
                labelAr: 'الاستضافة ومراكز البيانات',
                description: 'Selling capacity and uptime, where what is held is somebody else\'s data.',
                descriptionAr: 'بيع السعة والجاهزية، وما يُحفظ هو بيانات غيرك.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'country', 'currency', 'invoice_status', 'payment_status', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections', 'customer_count'],
                agents: ['executive', 'cfo', 'customer', 'forecasting', 'accounting'],
                // Data residency and breach notification are the obligations that make this a
                // different business from SaaS, and they are the ones a hosting company is held to
                // whoever the data belongs to.
                obligationFamilies: ['data_and_privacy', 'licensing', 'sector_specific', 'corporate_tax', 'value_added_tax', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
                terminology: ['order' => 'Subscription', 'orders' => 'Subscriptions', 'customer' => 'Subscriber'],
                terminologyAr: ['order' => 'اشتراك', 'orders' => 'الاشتراكات', 'customer' => 'المشترك'],
            ),
            new BusinessActivity(
                key: self::MOBILE_APPS,
                label: 'Mobile applications',
                labelAr: 'تطبيقات الهاتف',
                description: 'Publishing through a store, where the store is between the business and its customer.',
                descriptionAr: 'النشر عبر متجر، والمتجر يقف بين العمل وعميله.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'country', 'currency', 'invoice_status', 'payment_status', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections'],
                agents: ['executive', 'cfo', 'customer', 'sales', 'accounting'],
                obligationFamilies: ['data_and_privacy', 'value_added_tax', 'corporate_tax', 'licensing', 'withholding_tax', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),
            new BusinessActivity(
                key: self::LOGISTICS,
                label: 'Logistics and delivery',
                labelAr: 'الخدمات اللوجستية والتوصيل',
                description: 'Moving and holding other people\'s goods, where the licence is to carry rather than to sell.',
                descriptionAr: 'نقل بضائع الآخرين وحفظها، والترخيص للنقل لا للبيع.',
                metricGroups: ['sales', 'quantity', 'customers', 'finance', 'tax', 'profit', 'logistics', 'purchasing', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'deliveries',
                    'purchase-orders', 'suppliers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product_type', 'warehouse', 'delivery_status', 'country', 'city', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections'],
                agents: ['executive', 'cfo', 'customer', 'purchasing', 'accounting'],
                obligationFamilies: ['licensing', 'customs_and_trade', 'employment', 'payroll_and_social', 'sector_specific', 'corporate_tax', 'value_added_tax', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
                terminology: ['order' => 'Consignment', 'orders' => 'Consignments'],
                terminologyAr: ['order' => 'شحنة', 'orders' => 'الشحنات'],
            ),
            new BusinessActivity(
                key: self::DIGITAL_SERVICES,
                label: 'Digital services',
                labelAr: 'الخدمات الرقمية',
                description: 'Services delivered electronically across borders, where the customer\'s country decides the tax.',
                descriptionAr: 'خدمات تُقدَّم إلكترونياً عبر الحدود، وبلد العميل هو ما يحدّد الضريبة.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions', ...self::OF_CONNECTED_SOURCES],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'country', 'currency', 'invoice_status', 'payment_status', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections'],
                agents: ['executive', 'cfo', 'customer', 'accounting'],
                // The place-of-supply question is the whole of what makes this its own activity:
                // where the customer is, not where the seller is, decides the VAT.
                obligationFamilies: ['value_added_tax', 'data_and_privacy', 'corporate_tax', 'withholding_tax', 'licensing', 'governance_and_filings'],
                legalSections: ['overview', 'approvals', 'taxPosition', 'thresholds', 'governance', 'industries', 'crossBorder'],
            ),
        ];

        $keyed = [];

        foreach ($activities as $activity) {
            $keyed[$activity->key] = $activity;
        }

        return $keyed;
    }
}
