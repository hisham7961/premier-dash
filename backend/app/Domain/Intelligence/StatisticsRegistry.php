<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Models\User;

/**
 * The Statistics Centre, as configuration.
 *
 * Each panel is a question for the Business Intelligence engine, declared once here rather
 * than implemented once per screen. Adding a panel is adding an entry — no new controller,
 * no new query, no second definition of revenue. A panel that asks for a metric or a
 * dimension the reader may not see, or that the mirror cannot support, is simply not
 * offered, so the workspace never shows a card that will only answer "not permitted".
 *
 * The sections follow the eight statistical families the brief names. The home dashboard is
 * deliberately not reproduced here: this is the workspace for asking a question across the
 * whole history, not a second copy of the daily summary.
 */
final class StatisticsRegistry
{
    /**
     * @return array<string, array{id: string, label: string, label_ar: string, description: string, description_ar: string}>
     */
    public static function sections(): array
    {
        return [
            'company' => [
                'id' => 'company',
                'label' => 'Company performance',
                'label_ar' => 'أداء الشركة',
                'description' => 'The shape of the business over time, and how the companies compare.',
                'description_ar' => 'شكل النشاط عبر الزمن، ومقارنة الشركات ببعضها.',
            ],
            'sales' => [
                'id' => 'sales',
                'label' => 'Sales',
                'label_ar' => 'المبيعات',
                'description' => 'Orders, order size, discounts, returns and who sold what.',
                'description_ar' => 'الطلبات وحجمها والخصومات والمرتجعات ومن باع ماذا.',
            ],
            'product' => [
                'id' => 'product',
                'label' => 'Products',
                'label_ar' => 'المنتجات',
                'description' => 'What sells, what earns, what is slowing down.',
                'description_ar' => 'ما الذي يُباع، وما الذي يربح، وما الذي يتباطأ.',
            ],
            'assortment' => [
                'id' => 'assortment',
                'label' => 'Brands and categories',
                'label_ar' => 'العلامات والفئات',
                'description' => 'How the range is performing above the level of a single product.',
                'description_ar' => 'أداء التشكيلة على مستوى أعلى من المنتج الواحد.',
            ],
            'customer' => [
                'id' => 'customer',
                'label' => 'Customers',
                'label_ar' => 'العملاء',
                'description' => 'Who buys, how much, how often, and how concentrated the business is.',
                'description_ar' => 'من يشتري، وكم، وكم مرة، ومدى تركّز النشاط.',
            ],
            'financial' => [
                'id' => 'financial',
                'label' => 'Financial',
                'label_ar' => 'المالية',
                'description' => 'Invoicing, collection and what is still outstanding.',
                'description_ar' => 'الفوترة والتحصيل وما لا يزال مستحقاً.',
            ],
            'inventory' => [
                'id' => 'inventory',
                'label' => 'Inventory',
                'label_ar' => 'المخزون',
                'description' => 'What is on hand and what it is worth, by warehouse.',
                'description_ar' => 'ما هو متوفر وقيمته، حسب المستودع.',
            ],
            'geography' => [
                'id' => 'geography',
                'label' => 'Geography',
                'label_ar' => 'التوزيع الجغرافي',
                'description' => 'Where the business comes from, as far as the addresses recorded allow.',
                'description_ar' => 'من أين يأتي النشاط، بقدر ما تسمح به العناوين المسجّلة.',
            ],
        ];
    }

    /**
     * Every panel, keyed by identifier.
     *
     * @return array<string, StatisticsPanel>
     */
    public static function all(): array
    {
        static $panels = null;

        if ($panels !== null) {
            return $panels;
        }

        $panels = [];

        foreach (self::declare() as $panel) {
            $panels[$panel->id] = $panel;
        }

        return $panels;
    }

    public static function has(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function get(string $id): StatisticsPanel
    {
        $panels = self::all();

        if (! isset($panels[$id])) {
            throw new InvalidAnalyticsQuery('panel', "There is no statistics panel called '{$id}'.");
        }

        return $panels[$id];
    }

    /**
     * The panels this reader can actually be shown.
     *
     * A panel is dropped when the reader lacks the permission for any metric it asks for, or
     * when a dimension it groups by is not supported by the imported data. Both are checked
     * against the registries rather than hardcoded here.
     *
     * @return array<string, StatisticsPanel>
     */
    public static function permitted(User $user): array
    {
        $metrics = MetricRegistry::permitted($user);

        return array_filter(
            self::all(),
            static function (StatisticsPanel $panel) use ($metrics): bool {
                foreach ($panel->metrics as $metric) {
                    if (! isset($metrics[$metric])) {
                        return false;
                    }
                }

                foreach ($panel->dimensions as $dimension) {
                    if (! DimensionRegistry::has($dimension) || DimensionRegistry::get($dimension)->unavailable !== null) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /**
     * @return list<StatisticsPanel>
     */
    private static function declare(): array
    {
        return [
            // ── Company performance ──────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'company_trend',
                section: 'company',
                label: 'Revenue over time',
                labelAr: 'الإيرادات عبر الزمن',
                description: 'Net revenue of confirmed orders, bucketed at the grain that suits the period.',
                descriptionAr: 'صافي إيرادات الطلبات المؤكدة، مجمّعة بالتفصيل المناسب للفترة.',
                metrics: ['revenue', 'order_count'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),
            new StatisticsPanel(
                id: 'company_comparison',
                section: 'company',
                label: 'Company against company',
                labelAr: 'الشركات مقارنةً ببعضها',
                description: 'Each company in the reporting currency, converted before it is added.',
                descriptionAr: 'كل شركة بعملة التقارير، محوَّلة قبل الجمع.',
                metrics: ['revenue', 'gross_profit', 'margin_percent', 'order_count'],
                dimensions: ['company'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'company_quality',
                section: 'company',
                label: 'Order quality',
                labelAr: 'جودة الطلبات',
                description: 'Average order value, average basket size and the discount being given away.',
                descriptionAr: 'متوسط قيمة الطلب وحجم السلة ونسبة الخصم الممنوح.',
                metrics: ['average_order_value', 'average_order_quantity', 'discount_rate', 'delivery_rate'],
                dimensions: [],
                visualisation: 'table',
            ),

            // ── Sales ────────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'sales_by_salesperson',
                section: 'sales',
                label: 'Salespeople',
                labelAr: 'المندوبون',
                description: 'Revenue, profit and order count by the person recorded on the order.',
                descriptionAr: 'الإيرادات والأرباح وعدد الطلبات حسب المسؤول المسجّل على الطلب.',
                metrics: ['revenue', 'gross_profit', 'margin_percent', 'order_count', 'customer_count'],
                dimensions: ['salesperson'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'sales_by_team',
                section: 'sales',
                label: 'Sales teams',
                labelAr: 'فرق المبيعات',
                description: 'The same figures one level up, by the team the order was booked under.',
                descriptionAr: 'نفس الأرقام على مستوى الفريق الذي سُجّل الطلب تحته.',
                metrics: ['revenue', 'order_count', 'average_order_value'],
                dimensions: ['sales_team'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'sales_fulfilment',
                section: 'sales',
                label: 'Ordered against delivered',
                labelAr: 'المطلوب مقابل المسلَّم',
                description: 'How much of what was ordered has actually left the warehouse.',
                descriptionAr: 'كم من المطلوب غادر المستودع فعلاً.',
                metrics: ['qty_ordered', 'qty_delivered', 'qty_undelivered', 'delivery_rate'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'area',
            ),
            new StatisticsPanel(
                id: 'sales_discounting',
                section: 'sales',
                label: 'Discounting',
                labelAr: 'الخصومات',
                description: 'List value against what was actually charged, and the gap between them.',
                descriptionAr: 'قيمة السعر المعلن مقابل ما حُصّل فعلاً، والفارق بينهما.',
                metrics: ['gross_sales', 'revenue', 'discount_amount', 'discount_rate'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),
            new StatisticsPanel(
                id: 'sales_returns',
                section: 'sales',
                label: 'Returns',
                labelAr: 'المرتجعات',
                description: 'Credit notes as a share of what was invoiced, from the posted ledger.',
                descriptionAr: 'إشعارات الدائن كنسبة من المفوتر، من القيود المرحّلة.',
                metrics: ['returned_value', 'returned_qty', 'return_rate'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),

            // ── Products ─────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'product_ranking',
                section: 'product',
                label: 'Product ranking',
                labelAr: 'ترتيب المنتجات',
                description: 'Every product ranked across the whole filtered period, not just this page.',
                descriptionAr: 'كل المنتجات مرتّبة على كامل الفترة المحدّدة، لا على هذه الصفحة فقط.',
                metrics: ['revenue', 'qty_ordered', 'gross_profit', 'margin_percent', 'order_count'],
                dimensions: ['product'],
                visualisation: 'table',
                limit: 20,
            ),
            new StatisticsPanel(
                id: 'product_profitability',
                section: 'product',
                label: 'Profitability by product',
                labelAr: 'ربحية المنتجات',
                description: 'Margin per product, computed only over the lines that carry a recorded cost.',
                descriptionAr: 'هامش كل منتج، محسوباً على البنود التي تحمل تكلفة مسجّلة فقط.',
                metrics: ['gross_profit', 'margin_percent', 'revenue_with_cost', 'cost_of_sales'],
                dimensions: ['product'],
                sort: 'gross_profit',
                visualisation: 'table',
                limit: 20,
            ),
            new StatisticsPanel(
                id: 'product_price',
                section: 'product',
                label: 'Average selling price',
                labelAr: 'متوسط سعر البيع',
                description: 'What each product actually sold for, per unit, after discount.',
                descriptionAr: 'السعر الفعلي لكل وحدة من كل منتج بعد الخصم.',
                metrics: ['average_selling_price', 'qty_ordered', 'revenue'],
                dimensions: ['product'],
                sort: 'revenue',
                visualisation: 'table',
                limit: 20,
            ),

            // ── Brands and categories ────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'brand_ranking',
                section: 'assortment',
                label: 'Brands',
                labelAr: 'العلامات التجارية',
                description: 'Revenue and profit by brand, with the number of products behind each.',
                descriptionAr: 'الإيرادات والأرباح حسب العلامة، مع عدد المنتجات خلف كل منها.',
                metrics: ['revenue', 'gross_profit', 'margin_percent', 'product_count', 'order_count'],
                dimensions: ['brand'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'category_ranking',
                section: 'assortment',
                label: 'Categories',
                labelAr: 'الفئات',
                description: 'The same by the Odoo product category.',
                descriptionAr: 'نفس التحليل حسب فئة المنتج في أودو.',
                metrics: ['revenue', 'gross_profit', 'margin_percent', 'product_count'],
                dimensions: ['category'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'brand_trend',
                section: 'assortment',
                label: 'Brands over time',
                labelAr: 'العلامات عبر الزمن',
                description: 'How each brand has moved across the period.',
                descriptionAr: 'كيف تحرّكت كل علامة عبر الفترة.',
                metrics: ['revenue'],
                dimensions: ['brand'],
                grain: 'auto',
                visualisation: 'line',
                limit: 8,
            ),

            // ── Customers ────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'customer_ranking',
                section: 'customer',
                label: 'Customer ranking',
                labelAr: 'ترتيب العملاء',
                description: 'Ranked by revenue, keyed on the commercial partner so branches do not double count.',
                descriptionAr: 'مرتّبون حسب الإيرادات، بمفتاح الشريك التجاري حتى لا تتكرّر الفروع.',
                metrics: ['revenue', 'order_count', 'average_order_value', 'gross_profit'],
                dimensions: ['customer'],
                visualisation: 'table',
                limit: 20,
            ),
            new StatisticsPanel(
                id: 'customer_activity',
                section: 'customer',
                label: 'Active customers over time',
                labelAr: 'العملاء النشطون عبر الزمن',
                description: 'Distinct customers who ordered in each bucket, recounted rather than summed.',
                descriptionAr: 'عدد العملاء المختلفين في كل فترة، يُعاد عدّهم ولا يُجمعون.',
                metrics: ['customer_count', 'order_count'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),
            new StatisticsPanel(
                id: 'customer_value',
                section: 'customer',
                label: 'Revenue per customer',
                labelAr: 'الإيراد لكل عميل',
                description: 'Average revenue per distinct customer, recomputed at each level it is shown.',
                descriptionAr: 'متوسط الإيراد لكل عميل، يُعاد حسابه عند كل مستوى يُعرض فيه.',
                metrics: ['revenue_per_customer', 'customer_count', 'revenue'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),

            new StatisticsPanel(
                id: 'revenue_by_customer_kind',
                section: 'customer',
                label: 'Businesses and individuals',
                labelAr: 'المنشآت والأفراد',
                description: 'A customer marked as a company in Odoo is a business. A person with a country and no tax number is an individual. For the rest Odoo does not say, and they stand apart.',
                descriptionAr: 'العميل المسجّل شركةً في أودو منشأة، والشخص الذي له دولة وليس له رقم ضريبي فرد. وما عداهم لا يبيّن أودو صفتهم فيُعرضون على حدة.',
                metrics: ['revenue', 'order_count', 'customer_count'],
                dimensions: ['customer_kind'],
                visualisation: 'bar',
            ),

            // ── Financial ────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'invoicing_trend',
                section: 'financial',
                label: 'Invoicing',
                labelAr: 'الفوترة',
                description: 'Posted customer invoices net of credit notes, by invoice date.',
                descriptionAr: 'فواتير العملاء المرحّلة بعد خصم إشعارات الدائن، حسب تاريخ الفاتورة.',
                metrics: ['invoiced_total', 'invoice_count', 'invoice_tax'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),
            new StatisticsPanel(
                id: 'collection_trend',
                section: 'financial',
                label: 'Collections',
                labelAr: 'التحصيل',
                description: 'Settled incoming customer payments, with internal transfers excluded.',
                descriptionAr: 'المدفوعات الواردة المسوّاة من العملاء، باستثناء التحويلات الداخلية.',
                metrics: ['collections', 'payment_count', 'average_payment'],
                dimensions: [],
                grain: 'auto',
                visualisation: 'line',
            ),
            new StatisticsPanel(
                id: 'outstanding_position',
                section: 'financial',
                label: 'Outstanding',
                labelAr: 'المستحقّات',
                description: 'What is still owed. A balance, so it is never plotted as a sum over time.',
                descriptionAr: 'ما لا يزال مستحقاً. رصيد، لذلك لا يُرسم كمجموع عبر الزمن.',
                metrics: ['outstanding_balance', 'invoiced_total', 'settled_amount', 'collection_rate'],
                dimensions: [],
                visualisation: 'table',
            ),
            new StatisticsPanel(
                id: 'invoicing_by_document',
                section: 'financial',
                label: 'Invoices and credit notes',
                labelAr: 'الفواتير وإشعارات الدائن',
                description: 'The two document types side by side, so a refund month is visible as one.',
                descriptionAr: 'نوعا المستند جنباً إلى جنب، ليظهر شهر المرتجعات على حقيقته.',
                metrics: ['invoiced_total', 'invoice_count'],
                dimensions: ['document_type'],
                visualisation: 'bar',
            ),

            // ── Inventory ────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'stock_by_warehouse',
                section: 'inventory',
                label: 'Stock by warehouse',
                labelAr: 'المخزون حسب المستودع',
                description: 'On-hand quantity and value at internal locations, as at the snapshot date.',
                descriptionAr: 'الكمية والقيمة في المواقع الداخلية، بتاريخ اللقطة المخزنية.',
                metrics: ['stock_quantity', 'available_quantity', 'reserved_quantity', 'inventory_value'],
                dimensions: ['warehouse'],
                visualisation: 'table',
            ),
            new StatisticsPanel(
                id: 'stock_by_product',
                section: 'inventory',
                label: 'Stock by product',
                labelAr: 'المخزون حسب المنتج',
                description: 'Which products are holding the value.',
                descriptionAr: 'أي المنتجات تحتجز القيمة.',
                metrics: ['inventory_value', 'stock_quantity', 'available_quantity'],
                dimensions: ['product'],
                sort: 'inventory_value',
                visualisation: 'table',
                limit: 20,
            ),
            new StatisticsPanel(
                id: 'stock_by_brand',
                section: 'inventory',
                label: 'Stock by brand',
                labelAr: 'المخزون حسب العلامة',
                description: 'The same value one level up.',
                descriptionAr: 'نفس القيمة على مستوى أعلى.',
                metrics: ['inventory_value', 'stock_quantity'],
                dimensions: ['brand'],
                sort: 'inventory_value',
                visualisation: 'bar',
            ),

            // ── Geography ────────────────────────────────────────────────────────────
            new StatisticsPanel(
                id: 'revenue_by_country',
                section: 'geography',
                label: 'By country',
                labelAr: 'حسب الدولة',
                description: 'From the billing address recorded on the order. Orders without one are grouped as unrecorded.',
                descriptionAr: 'من عنوان الفوترة المسجّل على الطلب. الطلبات بلا عنوان تُجمع كغير مسجّلة.',
                metrics: ['revenue', 'order_count', 'customer_count'],
                dimensions: ['country'],
                visualisation: 'bar',
            ),
            new StatisticsPanel(
                id: 'revenue_by_state',
                section: 'geography',
                label: 'By state or governorate',
                labelAr: 'حسب الولاية أو المحافظة',
                description: 'From the address on the customer, in the names Odoo has for them. Customers without one are grouped as unrecorded.',
                descriptionAr: 'من عنوان العميل، بالأسماء التي يحملها أودو. العملاء بلا عنوان كهذا يُجمعون كغير مسجّلين.',
                metrics: ['revenue', 'order_count', 'customer_count'],
                dimensions: ['customer_state'],
                visualisation: 'table',
                limit: 20,
            ),
            new StatisticsPanel(
                id: 'revenue_by_city',
                section: 'geography',
                label: 'By city',
                labelAr: 'حسب المدينة',
                description: 'The same, one level finer, and only as complete as the addresses in Odoo.',
                descriptionAr: 'نفس التحليل بتفصيل أدق، وبنفس اكتمال العناوين في أودو.',
                metrics: ['revenue', 'order_count', 'customer_count'],
                dimensions: ['city'],
                visualisation: 'table',
                limit: 20,
            ),
        ];
    }
}
