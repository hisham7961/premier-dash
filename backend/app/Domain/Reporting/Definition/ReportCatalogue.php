<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FactSource;
use App\Models\User;

/**
 * Everything the Reports Centre can produce.
 *
 * One file, so that "what reports exist" has a single answer, and adding a report is an
 * entry here rather than a screen, a query and an export writer. Analysis reports carry no
 * arithmetic at all — they name figures from the metric registry, and the engine computes
 * them the same way it computes the dashboard's.
 *
 * The identifiers of the six reports that existed before the Centre are kept: they are
 * written into every past row of `report_exports`, and renaming them would make the export
 * history unreadable.
 */
final class ReportCatalogue
{
    /**
     * The sections of the Centre, in the order they are offered.
     *
     * @return array<string, array{label: string, label_ar: string}>
     */
    public static function categories(): array
    {
        return [
            'sales' => ['label' => 'Sales', 'label_ar' => 'المبيعات'],
            'finance' => ['label' => 'Finance', 'label_ar' => 'المالية'],
            'inventory' => ['label' => 'Inventory', 'label_ar' => 'المخزون'],
            'catalogue' => ['label' => 'Products and purchasing', 'label_ar' => 'المنتجات والمشتريات'],
        ];
    }

    /** @return array<string, ReportDefinition> */
    public static function all(): array
    {
        static $catalogue = null;

        return $catalogue ??= self::build();
    }

    public static function has(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function get(string $id): ReportDefinition
    {
        return self::all()[$id] ?? throw new \InvalidArgumentException("Unknown report '{$id}'.");
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    /**
     * The reports this reader may run.
     *
     * Filtered here rather than on the screen, so a reader cannot see the shape of a report
     * they have no access to, and so the Centre never offers a card that only answers
     * "not permitted".
     *
     * @return array<string, ReportDefinition>
     */
    public static function permitted(User $user): array
    {
        return array_filter(
            self::all(),
            static fn (ReportDefinition $report): bool => $report->permits($user),
        );
    }

    /** @return array<string, ReportDefinition> */
    private static function build(): array
    {
        $reports = [
            // ---------------------------------------------------------------- sales
            new ReportDefinition(
                id: 'sales_over_time',
                category: 'sales',
                label: 'Sales over time',
                labelAr: 'المبيعات عبر الزمن',
                description: 'Revenue, order count and average order value, bucketed by period.',
                descriptionAr: 'الإيرادات وعدد الطلبات ومتوسط قيمة الطلب، موزّعة على فترات.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'order_count', 'average_order_value', 'customer_count'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'tax', 'grain'],
                requires: ['orders'],
                sort: null,
                direction: 'asc',
                visualisation: 'line',
                respondsToTaxSwitch: true,
                methodology: 'Lines of confirmed sales orders, measured on the order date. The bucket size follows the period unless you choose one.',
                methodologyAr: 'بنود طلبات البيع المؤكدة، مقاسة على تاريخ الطلب. حجم الفترة يتبع المدة المختارة ما لم تحدده بنفسك.',
            ),
            new ReportDefinition(
                id: 'sales_by_customer',
                category: 'sales',
                label: 'Sales by customer',
                labelAr: 'المبيعات حسب العميل',
                description: 'What each customer bought, ranked, with profit where cost is recorded.',
                descriptionAr: 'ما اشتراه كل عميل، مرتّباً، مع الربح حيث تكون التكلفة مسجّلة.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'order_count', 'average_order_value', 'gross_profit', 'margin_percent'],
                dimensions: ['customer'],
                optionalDimensions: ['country', 'city', 'salesperson', 'currency'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort', 'limit'],
                requires: ['orders'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'Grouped by the commercial partner, so a branch counts towards the company it belongs to rather than as a customer of its own.',
                methodologyAr: 'مُجمّعة حسب الشريك التجاري، فيُحتسب الفرع ضمن الشركة التابع لها لا كعميل مستقل.',
                drilldown: 'customer',
            ),
            new ReportDefinition(
                id: 'sales_by_product',
                category: 'sales',
                label: 'Sales by product',
                labelAr: 'المبيعات حسب المنتج',
                description: 'Revenue, units and margin per product.',
                descriptionAr: 'الإيرادات والكميات وهامش الربح لكل منتج.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'qty_ordered', 'order_count', 'gross_profit', 'margin_percent', 'average_selling_price'],
                dimensions: ['product'],
                optionalDimensions: ['brand', 'category', 'customer'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort', 'limit'],
                requires: ['orders'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'Quantities are only added across products that share a unit of measure; where they do not, the figure says so instead of presenting a combined piece count.',
                methodologyAr: 'تُجمع الكميات فقط بين المنتجات التي تشترك في وحدة القياس؛ وحين تختلف الوحدات يُصرَّح بذلك بدل عرض عدد قطع مُجمَّع بلا معنى.',
                drilldown: 'product',
            ),
            new ReportDefinition(
                id: 'sales_by_brand',
                category: 'sales',
                label: 'Sales by brand',
                labelAr: 'المبيعات حسب العلامة التجارية',
                description: 'Revenue and margin by brand, for the brands assigned under Products.',
                descriptionAr: 'الإيرادات وهامش الربح حسب العلامة التجارية، للعلامات المرتبطة من شاشة المنتجات.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'qty_ordered', 'order_count', 'gross_profit', 'margin_percent'],
                dimensions: ['brand'],
                optionalDimensions: ['category', 'customer'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort', 'limit'],
                requires: ['orders', 'brands'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'Brand is assigned in this application, not read from Odoo. A product with no brand is grouped as unassigned rather than dropped.',
                methodologyAr: 'العلامة التجارية تُحدَّد داخل هذا التطبيق لا من أودو. والمنتج بلا علامة يُجمَّع ضمن «غير محدد» بدل استبعاده.',
            ),
            new ReportDefinition(
                id: 'sales_by_category',
                category: 'sales',
                label: 'Sales by category',
                labelAr: 'المبيعات حسب التصنيف',
                description: "Revenue and margin by Odoo's own product category.",
                descriptionAr: 'الإيرادات وهامش الربح حسب تصنيف المنتج في أودو.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'qty_ordered', 'order_count', 'gross_profit', 'margin_percent'],
                dimensions: ['category'],
                optionalDimensions: ['brand', 'product'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort', 'limit'],
                requires: ['orders', 'categories'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
            ),
            new ReportDefinition(
                id: 'sales_by_salesperson',
                category: 'sales',
                label: 'Sales by salesperson',
                labelAr: 'المبيعات حسب المندوب',
                description: 'Revenue, orders and average order value per salesperson.',
                descriptionAr: 'الإيرادات والطلبات ومتوسط قيمة الطلب لكل مندوب.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'order_count', 'average_order_value', 'customer_count'],
                dimensions: ['salesperson'],
                optionalDimensions: ['sales_team', 'customer'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort', 'limit'],
                requires: ['orders', 'salespeople'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'Orders without a recorded salesperson are grouped as unassigned, so the column still adds up to total revenue.',
                methodologyAr: 'الطلبات التي لا تسجّل مندوباً تُجمَّع ضمن «غير محدد»، فيظل مجموع العمود مساوياً لإجمالي الإيرادات.',
            ),
            new ReportDefinition(
                id: 'sales_orders',
                category: 'sales',
                label: 'Sales order register',
                labelAr: 'سجل طلبات البيع',
                description: 'Every confirmed order in the period, with its customer, state and amounts.',
                descriptionAr: 'كل طلب مؤكد في الفترة، مع العميل والحالة والمبالغ.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'sales_orders',
                permission: Permissions::SALES_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('number', 'Order', 'الطلب', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('customer', 'Customer', 'العميل', sortable: true),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::ORDER_STATE),
                    ReportColumn::status('invoice_status', 'Invoicing', 'الفوترة', StatusLabels::INVOICE_STATUS),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money('untaxed', 'Untaxed', 'قبل الضريبة'),
                    ReportColumn::money('tax', 'Tax', 'الضريبة'),
                    ReportColumn::money('total', 'Total', 'الإجمالي', sortable: true),
                    ReportColumn::text('salesperson', 'Salesperson', 'المندوب'),
                ],
                requires: ['orders'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: 'Each order is in the currency it was taken in, so the amount columns cannot be added across rows of different currencies. Measured on the order date.',
                methodologyAr: 'كل طلب بعملته التي حُرِّر بها، فلا يصح جمع أعمدة المبالغ بين صفوف مختلفة العملات. مقاسة على تاريخ الطلب.',
                drilldown: 'order',
            ),

            // -------------------------------------------------------------- finance
            new ReportDefinition(
                id: 'invoiced_over_time',
                category: 'finance',
                label: 'Invoicing over time',
                labelAr: 'الفوترة عبر الزمن',
                description: 'Invoiced totals, counts and what is still outstanding, by period.',
                descriptionAr: 'إجماليات الفوترة وعددها وما زال مستحقاً، حسب الفترة.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::INVOICES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['invoiced_total', 'invoice_count', 'outstanding_balance', 'collection_rate'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'tax', 'grain'],
                requires: ['invoices'],
                direction: 'asc',
                visualisation: 'line',
                respondsToTaxSwitch: true,
                methodology: 'Posted customer invoices and credit notes, measured on the invoice date. Outstanding is a balance, so it is not added across periods.',
                methodologyAr: 'فواتير العملاء وإشعارات الدائن المرحَّلة، مقاسة على تاريخ الفاتورة. والمستحق رصيد، فلا يُجمع عبر الفترات.',
            ),
            new ReportDefinition(
                id: 'invoices',
                category: 'finance',
                label: 'Invoice register',
                labelAr: 'سجل الفواتير',
                description: 'Posted invoices and credit notes with what remains outstanding on each.',
                descriptionAr: 'الفواتير وإشعارات الدائن المرحَّلة مع المتبقي على كل منها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'invoices',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('number', 'Invoice', 'الفاتورة', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::date('due_date', 'Due', 'الاستحقاق'),
                    ReportColumn::text('customer', 'Customer', 'العميل', sortable: true),
                    ReportColumn::status('type', 'Type', 'النوع', StatusLabels::DOCUMENT_TYPE),
                    ReportColumn::status('payment_state', 'Payment', 'حالة السداد', StatusLabels::PAYMENT_STATE),
                    ReportColumn::text('currency', 'Document currency', 'عملة المستند'),
                    ReportColumn::money('total', 'Total (document)', 'الإجمالي (بعملة المستند)', sortable: true),
                    ReportColumn::money('outstanding', 'Outstanding (document)', 'المستحق (بعملة المستند)', sortable: true),
                    ReportColumn::text('company_currency', 'Company currency', 'عملة الشركة'),
                    ReportColumn::money('signed_total_company', 'Signed total (company)', 'الإجمالي الموقَّع (بعملة الشركة)', currencyFrom: 'company_currency'),
                ],
                requires: ['invoices'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: "The signed company-currency total is the figure that adds up correctly: a credit note is negative. The document total is in the invoice's own currency and must not be summed across currencies.",
                methodologyAr: 'الإجمالي الموقَّع بعملة الشركة هو الرقم الذي يُجمع جمعاً صحيحاً: فإشعار الدائن سالب. أما إجمالي المستند فبعملته هو ولا يصح جمعه بين عملات مختلفة.',
                drilldown: 'invoice',
            ),
            new ReportDefinition(
                id: 'receivables_ageing',
                category: 'finance',
                label: 'Receivables ageing',
                labelAr: 'أعمار الذمم المدينة',
                description: 'Every open receivable line as at the end of the period, with how overdue it was then.',
                descriptionAr: 'كل بند ذمة مدينة مفتوح حتى نهاية الفترة، مع مدة تأخره عند ذلك التاريخ.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'accounting_entry_lines',
                permission: Permissions::FINANCE_VIEW_RECEIVABLES,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('document', 'Document', 'المستند'),
                    ReportColumn::text('customer', 'Customer', 'العميل', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::date('due_date', 'Due', 'الاستحقاق'),
                    ReportColumn::count('days_overdue', 'Days overdue', 'أيام التأخر'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money('balance', 'Balance', 'الرصيد', sortable: true),
                ],
                requires: ['receivables'],
                sort: 'due_date',
                direction: 'asc',
                respondsToCurrency: false,
                methodology: "The balance is each line's residual as at the end of the period, and days overdue are counted from that date — not from today. A report about March describes March.",
                methodologyAr: 'الرصيد هو المتبقي على كل بند حتى نهاية الفترة، وأيام التأخر تُحسب من ذلك التاريخ لا من اليوم. فتقرير مارس يصف مارس.',
            ),
            new ReportDefinition(
                id: 'collections_over_time',
                category: 'finance',
                label: 'Collections over time',
                labelAr: 'التحصيلات عبر الزمن',
                description: 'Money actually received, by period, excluding transfers between your own accounts.',
                descriptionAr: 'المبالغ المقبوضة فعلاً حسب الفترة، باستثناء التحويلات بين حسابات المنشأة.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::PAYMENTS,
                permission: Permissions::FINANCE_VIEW_RECEIVABLES,
                metrics: ['collections', 'payment_count', 'average_payment'],
                grain: 'auto',
                optionalDimensions: ['customer', 'currency'],
                filters: ['period', 'companies', 'currency', 'grain'],
                requires: ['payments'],
                direction: 'asc',
                visualisation: 'line',
                methodology: 'Settled inbound customer payments on the payment date. Internal transfers are excluded: moving money between your own accounts is not a receipt from anyone.',
                methodologyAr: 'مدفوعات العملاء الواردة المسوّاة على تاريخ الدفع. والتحويلات الداخلية مستبعدة: فنقل المال بين حسابات المنشأة ليس قبضاً من أحد.',
            ),
            new ReportDefinition(
                id: 'payments',
                category: 'finance',
                label: 'Payment register',
                labelAr: 'سجل الدفعات',
                description: 'Settled payments received and paid out, each in the currency it was paid in.',
                descriptionAr: 'الدفعات المسوّاة المقبوضة والمدفوعة، كل منها بالعملة التي دُفعت بها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'payments',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('number', 'Payment', 'الدفعة', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('partner', 'Paid by / paid to', 'المدفوع منه / إليه', sortable: true),
                    ReportColumn::text('direction', 'Direction', 'الاتجاه'),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::PAYMENT_STATUS),
                    ReportColumn::text('journal', 'Journal', 'اليومية'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money('amount', 'Amount', 'المبلغ', sortable: true),
                    ReportColumn::text('reconciled', 'Matched in Odoo', 'مطابَقة في أودو'),
                ],
                requires: ['payments'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: 'Transfers between the business\'s own accounts are excluded. Each amount is in the currency it was paid in, so amounts here cannot be added together; the converted collections total is in "Collections over time".',
                methodologyAr: 'التحويلات بين حسابات المنشأة نفسها مستبعدة. وكل مبلغ بالعملة التي دُفع بها، فلا تُجمع المبالغ هنا؛ أما الإجمالي المحوَّل فهو في «التحصيلات عبر الزمن».',
                drilldown: 'payment',
            ),
            new ReportDefinition(
                id: 'returns_and_credits',
                category: 'finance',
                label: 'Returns and credit notes',
                labelAr: 'المرتجعات وإشعارات الدائن',
                description: 'What was credited back, against what was invoiced, by product.',
                descriptionAr: 'ما تم رده دائناً مقابل ما تمت فوترته، حسب المنتج.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::INVOICE_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['returned_value', 'returned_qty', 'invoiced_revenue_gross_of_returns', 'return_rate'],
                dimensions: ['product'],
                optionalDimensions: ['brand', 'customer'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                requires: ['invoices'],
                sort: 'returned_value',
                visualisation: 'bar',
                methodology: 'The return rate is recomputed from the two totals, never averaged across rows. It is credited value over invoiced value gross of credits, on the invoice date.',
                methodologyAr: 'نسبة الإرجاع يُعاد حسابها من الإجماليَين ولا تُحسب كمتوسط للصفوف. وهي قيمة الإشعارات الدائنة إلى قيمة الفوترة قبل خصمها، على تاريخ الفاتورة.',
            ),
            new ReportDefinition(
                id: 'financial_summary',
                category: 'finance',
                label: 'Financial summary',
                labelAr: 'الملخص المالي',
                description: "The dashboard's finance figures for a period, including the ones that are unavailable and the reason each is.",
                descriptionAr: 'أرقام المالية في اللوحة لفترة محددة، بما فيها الأرقام غير المتاحة وسبب عدم توفر كل منها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'kpi',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('figure', 'Figure', 'الرقم'),
                    ReportColumn::text('state', 'State', 'الحالة'),
                    ReportColumn::money('value', 'Value', 'القيمة'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::text('reason', 'If unavailable, why', 'سبب عدم التوفر'),
                ],
                sensitivePermission: Permissions::FINANCE_VIEW_PROFIT,
                methodology: 'Every figure the finance screen computes, including the unavailable ones. A figure that could not be computed is listed with its reason rather than omitted, because an export that drops them reads as a complete picture.',
                methodologyAr: 'كل رقم تحسبه شاشة المالية، بما فيها غير المتاح. والرقم الذي تعذّر حسابه يُدرج مع سببه بدل حذفه، لأن تقريراً يحذفها يبدو صورة كاملة وليس كذلك.',
            ),

            // ------------------------------------------------------------ inventory
            new ReportDefinition(
                id: 'inventory_balances',
                category: 'inventory',
                label: 'Stock on hand',
                labelAr: 'المخزون المتوفر',
                description: 'Quantities by product, warehouse and batch, as the last synchronisation recorded them.',
                descriptionAr: 'الكميات حسب المنتج والمستودع والدفعة، كما سجّلتها آخر مزامنة.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'inventory_balances',
                permission: Permissions::INVENTORY_VIEW,
                filters: ['companies', 'warehouse'],
                columns: [
                    ReportColumn::text('sku', 'SKU', 'رمز المنتج', sortable: true),
                    ReportColumn::text('product', 'Product', 'المنتج', sortable: true),
                    ReportColumn::text('warehouse', 'Warehouse', 'المستودع'),
                    ReportColumn::text('lot', 'Batch', 'الدفعة'),
                    ReportColumn::date('expiry', 'Expiry', 'انتهاء الصلاحية', sortable: false),
                    ReportColumn::quantity('quantity', 'Quantity', 'الكمية', sortable: true),
                    ReportColumn::quantity('reserved', 'Reserved', 'المحجوز'),
                    ReportColumn::quantity('available', 'Available', 'المتاح'),
                    ReportColumn::money('value', 'Value', 'القيمة', currencyFrom: 'value_currency', permission: Permissions::INVENTORY_VIEW_VALUATION, sortable: true),
                    ReportColumn::text('value_currency', 'Value currency', 'عملة القيمة'),
                ],
                requires: ['inventory'],
                sensitivePermission: Permissions::INVENTORY_VIEW_VALUATION,
                sort: 'quantity',
                respondsToCurrency: false,
                methodology: 'A balance has no period, so the reporting dates do not apply to it. Internal storage locations only: stock sitting in a customer or supplier location has already moved.',
                methodologyAr: 'الرصيد لا فترة له، فلا تنطبق عليه تواريخ التقرير. ومواقع التخزين الداخلية فقط: فالمخزون في مواقع العملاء أو الموردين قد خرج فعلاً.',
            ),
            new ReportDefinition(
                id: 'stock_by_warehouse',
                category: 'inventory',
                label: 'Stock by warehouse',
                labelAr: 'المخزون حسب المستودع',
                description: 'Quantity, what is reserved and what it is worth, totalled per warehouse.',
                descriptionAr: 'الكمية والمحجوز والقيمة، مجمّعة لكل مستودع.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::INVENTORY,
                permission: Permissions::INVENTORY_VIEW,
                metrics: ['stock_quantity', 'available_quantity', 'reserved_quantity', 'inventory_value'],
                dimensions: ['warehouse'],
                optionalDimensions: ['product', 'brand', 'category', 'stock_location'],
                filters: ['companies', 'currency', 'sort', 'limit'],
                requires: ['inventory'],
                sensitivePermission: Permissions::INVENTORY_VIEW_VALUATION,
                sort: 'inventory_value',
                visualisation: 'bar',
                methodology: 'Stock is a snapshot, not a flow: it may be added across warehouses but never across dates, and the reporting period does not filter it.',
                methodologyAr: 'المخزون لقطة لا تدفّق: يصح جمعه بين المستودعات لا عبر التواريخ، ولا تُرشِّحه فترة التقرير.',
            ),
            new ReportDefinition(
                id: 'expiring_lots',
                category: 'inventory',
                label: 'Batches by expiry',
                labelAr: 'الدفعات حسب الصلاحية',
                description: 'Batches that still hold stock, soonest expiry first.',
                descriptionAr: 'الدفعات التي ما زالت تحمل رصيداً، الأقرب انتهاءً أولاً.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'inventory_lots',
                permission: Permissions::INVENTORY_VIEW,
                filters: ['companies', 'before'],
                columns: [
                    ReportColumn::text('lot', 'Batch', 'الدفعة'),
                    ReportColumn::text('sku', 'SKU', 'رمز المنتج', sortable: true),
                    ReportColumn::text('product', 'Product', 'المنتج', sortable: true),
                    ReportColumn::quantity('quantity', 'Quantity', 'الكمية', sortable: true),
                    ReportColumn::date('expiry', 'Expiry', 'انتهاء الصلاحية'),
                    ReportColumn::count('days_remaining', 'Days remaining', 'الأيام المتبقية'),
                ],
                requires: ['lot_expiry'],
                sort: 'expiry',
                direction: 'asc',
                respondsToCurrency: false,
                methodology: 'Only batches that still hold stock. Days remaining go negative for a batch already past its date, because that is the case this report exists for.',
                methodologyAr: 'الدفعات التي ما زالت تحمل رصيداً فقط. والأيام المتبقية تصبح سالبة للدفعة التي تجاوزت تاريخها، فهذه هي الحالة التي وُجد التقرير من أجلها.',
            ),
            new ReportDefinition(
                id: 'deliveries',
                category: 'inventory',
                label: 'Delivery performance',
                labelAr: 'أداء التسليم',
                description: 'Deliveries, receipts and internal transfers against the date each was scheduled for.',
                descriptionAr: 'التسليمات والاستلامات والتحويلات الداخلية مقابل التاريخ المجدول لكل منها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'shipments',
                permission: Permissions::INVENTORY_VIEW,
                filters: ['period', 'companies', 'kind'],
                columns: [
                    ReportColumn::text('number', 'Reference', 'المرجع', sortable: true),
                    ReportColumn::status('kind', 'Kind', 'النوع', StatusLabels::SHIPMENT_KIND),
                    ReportColumn::text('partner', 'Customer / supplier', 'العميل / المورّد', sortable: true),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::SHIPMENT_STATE),
                    ReportColumn::date('scheduled', 'Scheduled', 'المجدول'),
                    ReportColumn::date('completed', 'Completed', 'المنفَّذ'),
                    ReportColumn::count('days_late', 'Days late', 'أيام التأخر'),
                    ReportColumn::text('source_document', 'Source document', 'المستند المصدر'),
                ],
                requires: ['shipments'],
                sort: 'scheduled',
                respondsToCurrency: false,
                methodology: 'Filtered and sorted by the date the movement was scheduled for, which is the only date a pending movement has. A finished or cancelled movement is never late.',
                methodologyAr: 'التصفية والترتيب بالتاريخ المجدول للحركة، وهو التاريخ الوحيد المتاح لحركة لم تُنفَّذ بعد. والحركة المنفَّذة أو الملغاة لا تُعد متأخرة.',
                drilldown: 'delivery',
            ),

            // ----------------------------------------------- products and purchasing
            new ReportDefinition(
                id: 'products',
                category: 'catalogue',
                label: 'Product catalogue',
                labelAr: 'قائمة المنتجات',
                description: 'Active products with their price, and their cost where you may see it.',
                descriptionAr: 'المنتجات الفعّالة مع أسعارها، وتكلفتها لمن له صلاحية رؤيتها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'products',
                permission: Permissions::PRODUCTS_VIEW,
                filters: ['companies'],
                columns: [
                    ReportColumn::text('sku', 'SKU', 'رمز المنتج', sortable: true),
                    ReportColumn::text('name', 'Product', 'المنتج', sortable: true),
                    ReportColumn::text('brand', 'Brand', 'العلامة التجارية'),
                    ReportColumn::status('type', 'Type', 'النوع', StatusLabels::PRODUCT_TYPE),
                    ReportColumn::text('unit', 'Unit', 'الوحدة'),
                    ReportColumn::money('list_price', 'Price', 'السعر', sortable: true),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money(
                        'cost', 'Cost', 'التكلفة',
                        permission: Permissions::PRODUCTS_VIEW_COST,
                        // On the column, not on the report: a reader without the cost
                        // permission must not be handed a sentence about costs.
                        note: "Cost is the product's current standard price, not the cost of any past sale. It must not be read as a historical cost.",
                        noteAr: 'التكلفة هي السعر المعياري الحالي للمنتج، لا تكلفة أي بيع سابق. ولا يصح قراءتها كتكلفة تاريخية.',
                    ),
                ],
                sensitivePermission: Permissions::PRODUCTS_VIEW_COST,
                sort: 'name',
                direction: 'asc',
                respondsToCurrency: false,
                methodology: 'Prices are the list prices recorded against each product, in the currency that product is priced in.',
                methodologyAr: 'الأسعار هي أسعار القائمة المسجّلة لكل منتج، بعملة تسعير ذلك المنتج.',
                drilldown: 'product',
            ),
            new ReportDefinition(
                id: 'purchase_orders',
                category: 'catalogue',
                label: 'Purchase order register',
                labelAr: 'سجل طلبات الشراء',
                description: 'Confirmed purchase orders with their supplier, receipt and invoicing state.',
                descriptionAr: 'طلبات الشراء المؤكدة مع المورّد وحالة الاستلام والفوترة.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'purchase_orders',
                permission: Permissions::PURCHASES_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('number', 'Order', 'الطلب', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('supplier', 'Supplier', 'المورّد', sortable: true),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::PURCHASE_STATE),
                    ReportColumn::status('receipt_status', 'Receipts', 'الاستلام', StatusLabels::RECEIPT_STATUS),
                    ReportColumn::status('invoice_status', 'Invoicing', 'الفوترة', StatusLabels::INVOICE_STATUS),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money('untaxed', 'Untaxed', 'قبل الضريبة'),
                    ReportColumn::money('tax', 'Tax', 'الضريبة'),
                    ReportColumn::money('total', 'Total', 'الإجمالي', sortable: true),
                ],
                requires: ['purchases'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: 'Each order is in the currency it was placed in. Measured on the order date.',
                methodologyAr: 'كل طلب بالعملة التي حُرِّر بها. مقاسة على تاريخ الطلب.',
                drilldown: 'purchase_order',
            ),
        ];

        $keyed = [];

        foreach ($reports as $report) {
            $keyed[$report->id] = $report;
        }

        return $keyed;
    }
}
