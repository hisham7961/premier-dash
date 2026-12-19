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
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics', 'subscriptions'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['product', 'product_type', 'brand', 'category', 'customer', 'warehouse', 'stock_location', 'expiry_window', 'transfer_status', 'delivery_status', 'country', 'city', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'qty_delivered', 'collections'],
                agents: ['executive', 'sales', 'inventory', 'purchasing', 'product', 'cfo'],
            ),
            new BusinessActivity(
                key: self::RETAIL,
                label: 'Retail',
                labelAr: 'البيع بالتجزئة',
                description: 'Selling to end customers, where the basket and the branch matter more than the account.',
                descriptionAr: 'البيع للمستهلك النهائي، حيث تهم السلة والفرع أكثر من الحساب.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'finance', 'tax', 'purchasing', 'logistics'],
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
            ),
            new BusinessActivity(
                key: self::WHOLESALE,
                label: 'Wholesale',
                labelAr: 'البيع بالجملة',
                description: 'Selling in bulk to trade customers on account, where terms and collection matter.',
                descriptionAr: 'البيع بالجملة لعملاء تجاريين بالحساب، حيث تهم الشروط والتحصيل.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'customers', 'finance', 'tax', 'purchasing', 'logistics'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'purchase-orders', 'suppliers', 'invoices', 'payments',
                    'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'brand', 'category', 'warehouse', 'expiry_window', 'supplier', 'salesperson', 'payment_status', 'country', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'gross_profit', 'outstanding_balance', 'collections'],
                agents: ['executive', 'cfo', 'sales', 'customer', 'inventory', 'purchasing'],
            ),
            new BusinessActivity(
                key: self::ECOMMERCE,
                label: 'E-commerce',
                labelAr: 'التجارة الإلكترونية',
                description: 'Selling online, where the channel and the delivery are part of the sale.',
                descriptionAr: 'البيع عبر الإنترنت، حيث تُعد القناة والتسليم جزءًا من البيع.',
                metricGroups: ['sales', 'quantity', 'profit', 'inventory', 'products', 'customers', 'finance', 'tax', 'purchasing', 'logistics'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'inventory', 'orders', 'customers',
                    'invoices', 'payments', 'products', 'stock', 'deliveries', 'reports', 'targets',
                ],
                dimensions: ['sales_channel', 'product', 'brand', 'category', 'customer', 'country', 'city', 'delivery_status', 'transfer_status', 'payment_status', 'payment_journal', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'order_count', 'average_order_value', 'qty_delivered'],
                agents: ['executive', 'sales', 'customer', 'product', 'inventory', 'forecasting'],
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
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product_type', 'salesperson', 'sales_team', 'invoice_status', 'payment_status', 'country', 'city', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections', 'outstanding_balance'],
                agents: ['executive', 'cfo', 'customer', 'sales', 'accounting'],
                terminology: ['order' => 'Engagement', 'orders' => 'Engagements', 'product' => 'Service', 'products' => 'Services'],
                terminologyAr: ['order' => 'ارتباط', 'orders' => 'الارتباطات', 'product' => 'خدمة', 'products' => 'الخدمات'],
            ),
            new BusinessActivity(
                key: self::SAAS,
                label: 'SaaS and subscriptions',
                labelAr: 'البرمجيات كخدمة والاشتراكات',
                description: 'Recurring revenue, where what matters is renewal and retention rather than a delivered quantity.',
                descriptionAr: 'إيراد متكرر، حيث يهم التجديد والاحتفاظ لا الكمية المسلَّمة.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'country', 'currency', 'invoice_status', 'payment_status', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections', 'customer_count'],
                agents: ['executive', 'cfo', 'customer', 'forecasting', 'accounting'],
                terminology: ['order' => 'Subscription', 'orders' => 'Subscriptions', 'customer' => 'Subscriber'],
                terminologyAr: ['order' => 'اشتراك', 'orders' => 'الاشتراكات', 'customer' => 'المشترك'],
            ),
            new BusinessActivity(
                key: self::SOFTWARE,
                label: 'Software and applications',
                labelAr: 'البرمجيات والتطبيقات',
                description: 'Selling licences and bespoke development, invoiced against milestones rather than shipped.',
                descriptionAr: 'بيع التراخيص والتطوير المخصص، يُفوتر وفق مراحل لا يُشحن.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'subscriptions'],
                sections: [
                    'dashboard', 'statistics', 'explorer', 'outlook', 'insights',
                    'sales', 'finance', 'orders', 'customers', 'invoices', 'payments', 'reports', 'targets',
                ],
                dimensions: ['customer', 'product', 'product_type', 'salesperson', 'invoice_status', 'payment_status', 'currency', 'account', 'expense_category'],
                forecastMetrics: ['revenue', 'invoiced_revenue', 'collections'],
                agents: ['executive', 'cfo', 'sales', 'customer', 'accounting'],
                terminology: ['order' => 'Contract', 'orders' => 'Contracts'],
                terminologyAr: ['order' => 'عقد', 'orders' => 'العقود'],
            ),
            new BusinessActivity(
                key: self::PROJECTS,
                label: 'Projects and contracts',
                labelAr: 'المشاريع والعقود',
                description: 'Delivering against contracts, where the figure that matters is invoiced against committed.',
                descriptionAr: 'التنفيذ وفق عقود، حيث الرقم المهم هو المفوتر مقابل الملتزم به.',
                metricGroups: ['sales', 'customers', 'finance', 'tax', 'profit', 'quantity', 'purchasing', 'logistics'],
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
            ),
        ];

        $keyed = [];

        foreach ($activities as $activity) {
            $keyed[$activity->key] = $activity;
        }

        return $keyed;
    }
}
