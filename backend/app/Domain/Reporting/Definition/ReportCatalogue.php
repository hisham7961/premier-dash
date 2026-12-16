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
            'tax' => ['label' => 'Tax', 'label_ar' => 'الضريبة'],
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
                drilldown: 'customers',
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
                drilldown: 'products',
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
                drilldown: 'orders',
            ),

            // -------------------------------------------------------------- finance

            /*
             * No balance among these figures, because this report buckets by time.
             *
             * It used to declare `outstanding_balance`, and the methodology underneath
             * explained that a balance is not added across periods — but the explanation was
             * the whole of the defence. `outstanding_balance` is `SUM(amount_residual_signed)`
             * read as the documents stand *now*, so bucketing it by invoice date does not
             * produce "what was outstanding in June": it produces today's unpaid remainder of
             * June's invoices, and the same unpaid remainder again in every later bucket the
             * document survives into. The engine refuses the combination outright, which
             * turned this report into a 422 for any reader who could see receivables — in
             * practice the owner, while a reader with fewer permissions lost the figure from
             * the catalogue first and got their report.
             *
             * What is outstanding, as a balance read at one moment, is `receivables_ageing`
             * and the outstanding column of the invoice register. Both are below.
             *
             * `collection_rate` is still here, and it is the same residual column read as at
             * today — `settled_amount / invoiced_total_incl_tax`, where `settled_amount` is
             * `SUM(amount_total_signed - amount_residual_signed)`. The engine accepts it
             * because the ratio is declared a RATIO and only its components know what they are
             * read from, so for a while the sentence above said the as-at-now figure was not
             * plotted here while this one plotted it. Measured: one invoice dated 7 April 2026
             * at a monthly grain gives `invoiced=400.000 collection_rate='0.00'`, and clearing
             * its residual with no date touched gives `collection_rate='100.00'`.
             *
             * It is kept, because how much of a period's invoicing has come back is a figure
             * an owner genuinely wants, and it is named for what it is: a recovery rate for
             * that period's invoices as they stand today, which moves when a payment lands,
             * rather than that period's own collection performance. The methodology below says
             * exactly that, in both languages, because the previous one said the opposite.
             */
            new ReportDefinition(
                id: 'invoiced_over_time',
                category: 'finance',
                label: 'Invoicing over time',
                labelAr: 'الفوترة عبر الزمن',
                description: 'Invoiced totals and counts by period, with how much of each period\'s invoices has been collected so far.',
                descriptionAr: 'إجماليات الفوترة وعددها حسب الفترة، مع ما حُصِّل حتى الآن من فواتير كل فترة.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::INVOICES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['invoiced_total', 'invoice_count', 'collection_rate'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'tax', 'grain'],
                requires: ['invoices'],
                direction: 'asc',
                visualisation: 'line',
                respondsToTaxSwitch: true,
                methodology: 'Posted customer invoices and credit notes, measured on the invoice date. The invoiced total and the count belong to the period they were raised in. The collected share does not: it is each period\'s invoices measured against what is still unpaid on them today, so it is the recovery rate of that period\'s invoices as they stand now — it rises when a payment lands, without any past date changing — and not that period\'s own collection performance. The outstanding balance it is derived from is read as a balance in Receivables ageing and in the invoice register.',
                methodologyAr: 'فواتير العملاء وإشعارات الدائن المرحَّلة، مقاسة على تاريخ الفاتورة. والإجمالي المفوتر وعدد الفواتير يخصّان الفترة التي حُرِّرت فيها. أما النسبة المحصَّلة فلا: فهي فواتير كل فترة مقيسةً بما لا يزال غير مسدَّد عليها اليوم، أي معدَّل تحصيل فواتير تلك الفترة بوضعها الآن — يرتفع عند ورود سداد دون أن يتغيَّر أي تاريخ ماضٍ — لا أداء التحصيل في تلك الفترة نفسها. والرصيد المستحق المشتقَّة منه يُقرأ بوصفه رصيداً في «أعمار الذمم المدينة» وفي سجل الفواتير.',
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
                drilldown: 'invoices',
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
                /*
                 * `finance.view`, like every other definition over the payment register.
                 *
                 * This asked for `finance.view_receivables` until V2.1, and the stricter gate
                 * bought nothing: the `payments` report below reads the same register at one row
                 * per payment — strictly more detail, partner names included — on `finance.view`,
                 * as do all three of the metrics this report aggregates. A reader refused the
                 * total could fetch the rows and add them up. The permission catalogue settles
                 * which of the two is the mistake: `finance.view` is described to the owner as
                 * "Invoiced sales, collections and financial summaries", and
                 * `finance.view_receivables` as "Outstanding customer balances and ageing" —
                 * collections are a receipt, not a balance outstanding.
                 *
                 * No built-in role can tell the two gates apart (Manager and Accountant hold
                 * both; Sales viewer and Inventory viewer hold neither), so this changes nothing
                 * for them. It matters for a hand-built permission set, which the admin screens
                 * allow.
                 */
                permission: Permissions::FINANCE_VIEW,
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
                drilldown: 'payments',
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
                drilldown: 'deliveries',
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
                drilldown: 'products',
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
                drilldown: 'purchase-orders',
            ),

            /*
             * The tax section.
             *
             * Every figure in it is a tax line Odoo posted, added up. Nothing here applies a
             * rate to anything, which is the brief's first rule about tax: a rate in force
             * today was not in force three years ago, one of these companies may not be
             * registered at all, and the only trustworthy record of what was charged is the
             * journal item that charged it.
             *
             * None of these is a tax return. They are the figures a return is prepared from,
             * and a return also needs a jurisdiction's own rules about which input tax may be
             * recovered, which supply is in scope, and how the filing period is bounded. The
             * methodology of each says so, and `docs/v2/TAX.md` says it once in full.
             */
            new ReportDefinition(
                id: 'tax_summary',
                category: 'tax',
                label: 'Tax summary',
                labelAr: 'ملخص الضريبة',
                description: 'Tax collected, tax paid on purchases and the arithmetic position between them, with the base each was charged on.',
                descriptionAr: 'الضريبة المحصَّلة والضريبة المدفوعة على المشتريات والمركز الحسابي بينهما، مع الوعاء الذي احتُسبت عليه كل منهما.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['tax_collected', 'taxable_base_collected', 'tax_paid', 'taxable_base_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_direction'],
                optionalDimensions: ['company', 'tax', 'tax_group', 'tax_category', 'fiscal_position'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'The tax lines Odoo posted on posted documents, measured on the document date and read in the company currency. The net position is collected less paid.',
                methodologyAr: 'السطور الضريبية التي رحَّلها أودو على المستندات المرحَّلة، مقاسة على تاريخ المستند ومقروءة بعملة الشركة. وصافي المركز هو المحصَّل ناقص المدفوع.',
            ),
            new ReportDefinition(
                id: 'tax_over_time',
                category: 'tax',
                label: 'Tax over time',
                labelAr: 'الضريبة عبر الزمن',
                description: 'The same three figures bucketed by period, on the date Odoo posted each document. A filing period bounded on any other date has to be read with that in mind.',
                descriptionAr: 'الأرقام الثلاثة نفسها موزّعة على فترات، بتاريخ ترحيل أودو لكل مستند. وفترة التقديم المحدَّدة بتاريخ آخر تُقرأ مع مراعاة ذلك.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['tax_collected', 'tax_paid', 'tax_net', 'taxable_base_collected', 'taxable_base_paid'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'grain'],
                requires: ['tax_lines'],
                sort: null,
                direction: 'asc',
                visualisation: 'line',
                methodology: 'Bucketed on the document date, which is the date Odoo posted the tax on. A document posted in one month for a supply made in another sits in the month it was posted.',
                methodologyAr: 'موزّعة على تاريخ المستند، وهو التاريخ الذي رحَّل أودو الضريبة فيه. والمستند المرحَّل في شهر عن توريد تم في شهر آخر يقع في شهر ترحيله.',
            ),
            new ReportDefinition(
                id: 'tax_by_rate',
                category: 'tax',
                label: 'Tax by rate',
                labelAr: 'الضريبة حسب النسبة',
                description: 'Each tax Odoo charged, with its base and its amount. A tax with no rate — a fixed amount, or a container of other taxes — appears as itself.',
                descriptionAr: 'كل ضريبة احتسبها أودو، مع وعائها ومبلغها. والضريبة بلا نسبة — مبلغ ثابت أو حاوية لضرائب أخرى — تظهر كما هي.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['tax'],
                optionalDimensions: ['tax_direction', 'tax_group', 'tax_category', 'company'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                visualisation: 'bar',
                methodology: 'Grouped by the tax on the journal item, not by the rate written on the tax today: a rate that changed since the document was posted would otherwise regroup history. A line whose tax Odoo did not name is grouped as unidentified rather than dropped. The rate itself is read a row at a time, in the "Recorded rate" column of the Tax line register, rather than grouped on here.',
                methodologyAr: 'مجمَّعة حسب الضريبة المسجَّلة في القيد لا حسب النسبة المدوَّنة على الضريبة اليوم: فنسبة تغيَّرت بعد ترحيل المستند كانت ستعيد تجميع التاريخ. والسطر الذي لم يسمِّ أودو ضريبته يُجمَّع ضمن «غير محددة» بدل استبعاده. أما النسبة نفسها فتُقرأ سطراً سطراً في عمود «النسبة المسجَّلة» من «سجل السطور الضريبية» بدل التجميع عليها هنا.',
            ),
            new ReportDefinition(
                id: 'tax_by_group',
                category: 'tax',
                label: 'Tax by group',
                labelAr: 'الضريبة حسب المجموعة',
                description: "Odoo's own tax groups, which are usually the lines a return is filed on.",
                descriptionAr: 'مجموعات الضريبة في أودو نفسه، وهي عادةً بنود الإقرار الضريبي.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_group'],
                optionalDimensions: ['tax_direction', 'tax', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'A tax that belongs to no group is reported as having none rather than being folded into the largest group.',
                methodologyAr: 'الضريبة التي لا تنتمي إلى مجموعة تُعرض بلا مجموعة بدل ضمّها إلى أكبر مجموعة.',
            ),
            new ReportDefinition(
                id: 'tax_by_category',
                category: 'tax',
                label: 'Tax by reporting category',
                labelAr: 'الضريبة حسب الفئة التقريرية',
                description: 'Grouped by the category you assigned each tax under Tax settings — standard, reduced, zero-rated, exempt, out of scope, recoverable, non-recoverable, reverse charge or withholding.',
                descriptionAr: 'مجمَّعة حسب الفئة التي أسندتها لكل ضريبة من إعدادات الضريبة — أساسية أو مخفَّضة أو بنسبة صفر أو معفاة أو خارج النطاق أو قابلة للاسترداد أو غير قابلة أو عكسية أو استقطاع.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_category'],
                optionalDimensions: ['tax_direction', 'tax', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'The categories are your mapping, not Odoo\'s. A tax you have not categorised is reported as unknown — it is not assumed to be standard, and it is not left out.',
                methodologyAr: 'الفئات إسنادك أنت لا إسناد أودو. والضريبة التي لم تُسنِد لها فئة تُعرض بوصفها «غير معروفة» — لا تُفترض أساسية ولا تُستبعد.',
            ),
            new ReportDefinition(
                id: 'tax_as_recorded',
                category: 'tax',
                label: 'Tax as Odoo recorded it',
                labelAr: 'الضريبة كما سجَّلها أودو',
                description: 'Grouped by what the tax record itself says: a rate, a zero rate, a fixed amount, a container of other taxes, or nothing this mirror could read.',
                descriptionAr: 'مجمَّعة حسب ما يقوله سجل الضريبة نفسه: نسبة، أو نسبة صفرية، أو مبلغ ثابت، أو حاوية لضرائب أخرى، أو ما لم تستطع هذه النسخة قراءته.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['tax_classification'],
                optionalDimensions: ['tax_direction', 'tax', 'tax_category'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'This is evidence, not interpretation. A zero rate recorded in Odoo is reported as a zero rate; whether that supply is exempt, zero-rated or out of scope is the reporting category you assign, and the two are deliberately kept apart.',
                methodologyAr: 'هذا دليل لا تفسير. فالنسبة الصفرية المسجَّلة في أودو تُعرض نسبةً صفرية؛ أما كون التوريد معفى أو بنسبة صفر أو خارج النطاق فهو الفئة التقريرية التي تسندها أنت، والاثنان مفصولان عمداً.',
            ),
            new ReportDefinition(
                id: 'tax_by_customer',
                category: 'tax',
                label: 'Tax collected by customer',
                labelAr: 'الضريبة المحصَّلة حسب العميل',
                description: 'Output tax by the customer it was charged to, net of their credit notes.',
                descriptionAr: 'ضريبة المخرجات حسب العميل الذي احتُسبت عليه، صافية من إشعارات الدائن الخاصة به.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base', 'tax_collected', 'tax_line_count'],
                dimensions: ['counterparty'],
                optionalDimensions: ['tax', 'tax_group', 'tax_category', 'fiscal_position'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                fixedFilters: ['tax_direction' => ['collected']],
                requires: ['tax_lines'],
                sort: 'tax_collected',
                visualisation: 'bar',
                methodology: 'Customer documents only — this report is the customer side of the tax ledger and cannot be widened to both. Grouped by the commercial entity, so a branch and its head office are one customer rather than two.',
                methodologyAr: 'مستندات العملاء وحدها — هذا التقرير هو جانب العملاء من دفتر الضريبة ولا يمكن توسيعه للجانبين. والتجميع حسب الكيان التجاري، فالفرع ومقرّه الرئيسي عميل واحد لا اثنان.',
            ),
            new ReportDefinition(
                id: 'tax_by_supplier',
                category: 'tax',
                label: 'Tax paid by supplier',
                labelAr: 'الضريبة المدفوعة حسب المورّد',
                description: 'Input tax by the supplier that charged it, net of their credit notes. Whether any of it is recoverable is a category you assign, not something Odoo records.',
                descriptionAr: 'ضريبة المدخلات حسب المورّد الذي احتسبها، صافية من إشعارات الدائن الخاصة به. وكون أي منها قابلاً للاسترداد فئة تسندها أنت ولا يسجلها أودو.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base', 'tax_paid', 'tax_line_count'],
                dimensions: ['counterparty'],
                optionalDimensions: ['tax', 'tax_group', 'tax_category'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                fixedFilters: ['tax_direction' => ['paid']],
                requires: ['tax_lines', 'supplier_tax'],
                sort: 'tax_paid',
                visualisation: 'bar',
                methodology: 'Supplier documents only. A bill posted without tax contributes nothing here and is not evidence that no tax was charged — it is evidence that none was recorded.',
                methodologyAr: 'مستندات الموردين وحدها. والفاتورة المرحَّلة بلا ضريبة لا تساهم هنا، وليست دليلاً على أن لا ضريبة احتُسبت، بل دليل على أن لا ضريبة سُجِّلت.',
            ),
            new ReportDefinition(
                id: 'tax_by_fiscal_position',
                category: 'tax',
                label: 'Tax by fiscal position',
                labelAr: 'الضريبة حسب الوضع الضريبي',
                description: 'The fiscal position Odoo applied to each document — domestic, export, a foreign registration — with the tax that followed from it.',
                descriptionAr: 'الوضع الضريبي الذي طبَّقه أودو على كل مستند — محلي أو تصدير أو تسجيل أجنبي — مع الضريبة الناتجة عنه.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['fiscal_position'],
                optionalDimensions: ['tax_direction', 'tax', 'counterparty'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'A document with no fiscal position is reported as having none. That is common and usually means the domestic default; it is not read as an export.',
                methodologyAr: 'المستند بلا وضع ضريبي يُعرض بلا وضع. وهذا شائع ويعني عادةً الوضع المحلي الافتراضي، ولا يُقرأ تصديراً.',
            ),
            new ReportDefinition(
                id: 'zero_rated_sales',
                category: 'tax',
                label: 'Zero-rated and exempt sales',
                labelAr: 'المبيعات بنسبة صفر والمعفاة',
                description: 'Customer supplies that carry a tax recorded at zero — a return asks for their value even though no tax was charged.',
                descriptionAr: 'توريدات العملاء التي تحمل ضريبة مسجَّلة بصفر — فالإقرار يطلب قيمتها وإن لم تُحتسب عليها ضريبة.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::TAX_LINES,
                permission: Permissions::FINANCE_VIEW,
                metrics: ['taxable_base', 'tax_collected', 'tax_line_count'],
                dimensions: ['tax'],
                optionalDimensions: ['counterparty', 'fiscal_position', 'tax_category', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                fixedFilters: ['tax_direction' => ['collected'], 'tax_classification' => ['zero_or_exempt']],
                requires: ['tax_lines'],
                sort: 'taxable_base',
                methodology: 'A supply with a zero-rated tax on it is not the same thing as a supply with no tax on it, and this report holds only the first. The second is "Sales with no tax recorded", kept separate on purpose: one is a decision Odoo recorded, the other is the absence of one.',
                methodologyAr: 'التوريد الذي عليه ضريبة بنسبة صفر ليس كالتوريد الذي لا ضريبة عليه، وهذا التقرير يضم الأول وحده. أما الثاني ففي «المبيعات بلا ضريبة مسجَّلة»، وقد فُصلا عمداً: الأول قرار سجَّله أودو، والثاني غياب قرار.',
            ),
            new ReportDefinition(
                id: 'untaxed_sales',
                category: 'tax',
                label: 'Sales with no tax recorded',
                labelAr: 'المبيعات بلا ضريبة مسجَّلة',
                description: 'Invoice lines Odoo recorded no tax on at all, and lines whose taxes this mirror has not read. Neither is a zero-rated supply.',
                descriptionAr: 'بنود الفواتير التي لم يسجّل أودو عليها أي ضريبة، والبنود التي لم تقرأ هذه النسخة ضرائبها. وليس أيٌّ منهما توريداً بنسبة صفر.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'invoice_items',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('document', 'Document', 'المستند', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('customer', 'Customer', 'العميل', sortable: true),
                    ReportColumn::status('type', 'Type', 'النوع', StatusLabels::DOCUMENT_TYPE),
                    ReportColumn::text('product', 'Line', 'البند'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::money('net', 'Net', 'الصافي', sortable: true),
                    ReportColumn::status('tax_state', 'Tax on the line', 'الضريبة على البند', StatusLabels::LINE_TAX_STATE),
                ],
                requires: ['invoices'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: 'Two different things in one list, told apart by the last column. "None recorded" is a line Odoo holds no tax on. "Not read" is a line synchronised before this mirror began reading tax references, and its tax is unknown rather than absent. Amounts are in each document\'s own currency and must not be summed across them.',
                methodologyAr: 'شيئان مختلفان في قائمة واحدة، يفرّق بينهما العمود الأخير. «لا ضريبة مسجَّلة» بند لا يحمل أودو عليه ضريبة. و«لم تُقرأ» بند تمت مزامنته قبل أن تبدأ هذه النسخة بقراءة مراجع الضريبة، فضريبته مجهولة لا معدومة. والمبالغ بعملة كل مستند ولا يصح جمعها بين العملات.',
                drilldown: 'invoices',
            ),
            new ReportDefinition(
                id: 'tax_documents',
                category: 'tax',
                label: 'Tax line register',
                labelAr: 'سجل السطور الضريبية',
                description: 'Every tax line Odoo posted in the period — one row per tax per document, with the rate recorded on the tax it was posted with.',
                descriptionAr: 'كل سطر ضريبي رحَّله أودو في الفترة — سطر لكل ضريبة في كل مستند، مع النسبة المسجَّلة على الضريبة التي رُحِّل بها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'invoice_taxes',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('document', 'Document', 'المستند', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('counterparty', 'Customer or supplier', 'العميل أو المورّد', sortable: true),
                    ReportColumn::status('direction', 'Direction', 'الاتجاه', StatusLabels::TAX_DIRECTION),
                    ReportColumn::text('tax', 'Tax', 'الضريبة', sortable: true),
                    // The rate as Odoo holds it on the tax record, never a rate inferred from
                    // the amounts beside it. A line whose rate cannot be read says which of
                    // the three reasons applies instead of showing a figure.
                    ReportColumn::status('rate', 'Recorded rate', 'النسبة المسجَّلة', StatusLabels::TAX_RATE, sortable: true),
                    ReportColumn::text('tax_group', 'Group', 'المجموعة'),
                    ReportColumn::status('classification', 'As recorded', 'كما سُجِّلت', StatusLabels::TAX_CLASSIFICATION),
                    ReportColumn::text('company_currency', 'Company currency', 'عملة الشركة'),
                    ReportColumn::money('base', 'Base (company)', 'الوعاء (بعملة الشركة)', currencyFrom: 'company_currency', sortable: true),
                    ReportColumn::money('tax_amount', 'Tax (company)', 'الضريبة (بعملة الشركة)', currencyFrom: 'company_currency', sortable: true),
                ],
                requires: ['tax_lines'],
                sort: 'date',
                respondsToCurrency: false,
                methodology: 'The signed figures: a credit note is negative here, so the column adds up to the period\'s tax rather than to the gross of charges and reversals. Both amounts are in the company\'s own currency, which is the currency Odoo records a taxable base in. The rate is the one held on the tax record itself, not the tax divided by its base: Odoo rounds per line and a base can carry more than one tax, so that quotient would be a rate this application invented. A fixed-amount tax, a group of taxes and a tax this mirror has not read each say so instead of showing a percentage.',
                methodologyAr: 'الأرقام موقَّعة: فإشعار الدائن سالب هنا، ليجمع العمود ضريبة الفترة لا مجموع الاحتسابات والعكوسات. وكلا المبلغين بعملة الشركة، وهي العملة التي يسجل أودو الوعاء الخاضع بها. والنسبة هي المسجَّلة على سجل الضريبة نفسه لا الضريبة مقسومة على وعائها: فأودو يقرِّب لكل سطر وقد يحمل الوعاء أكثر من ضريبة، فيكون ذلك القسمة نسبةً اخترعها التطبيق. والضريبة ذات المبلغ الثابت ومجموعة الضرائب والضريبة التي لم تقرأها هذه النسخة، كلٌّ منها يُصرِّح بذلك بدل عرض نسبة.',
                drilldown: 'invoices',
            ),
            new ReportDefinition(
                id: 'tax_reconciliation',
                category: 'tax',
                label: 'Document tax reconciliation',
                labelAr: 'مطابقة ضريبة المستندات',
                description: 'Each posted document\'s own tax total against the tax lines posted under it, and the difference where they disagree.',
                descriptionAr: 'إجمالي الضريبة المسجَّل على كل مستند مرحَّل مقابل السطور الضريبية المرحَّلة تحته، والفرق حيث يختلفان.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'invoices',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::text('document', 'Document', 'المستند', sortable: true),
                    ReportColumn::date('date', 'Date', 'التاريخ'),
                    ReportColumn::text('counterparty', 'Customer or supplier', 'العميل أو المورّد', sortable: true),
                    ReportColumn::status('type', 'Type', 'النوع', StatusLabels::DOCUMENT_TYPE),
                    ReportColumn::text('currency', 'Document currency', 'عملة المستند'),
                    ReportColumn::money('header_tax', 'Tax on the document', 'الضريبة على المستند', sortable: true),
                    ReportColumn::money('line_tax', 'Tax posted in lines', 'الضريبة المرحَّلة في السطور', sortable: true),
                    ReportColumn::money('difference', 'Difference', 'الفرق', sortable: true),
                ],
                requires: ['invoices'],
                sort: 'difference',
                respondsToCurrency: false,
                methodology: 'Both figures are in the document\'s own currency: the header total Odoo wrote, and the sum of the tax lines it posted. They should be equal, and a difference is a synchronisation gap or a document Odoo itself holds inconsistently — either way it is shown rather than reconciled away. Rows are ordered by the largest difference first.',
                methodologyAr: 'كلا الرقمين بعملة المستند: الإجمالي الذي كتبه أودو في الترويسة، ومجموع السطور الضريبية التي رحَّلها. ويُفترض تساويهما، والفرق إما فجوة مزامنة أو مستند يحمله أودو نفسه متعارضاً — وفي الحالين يُعرض بدل تسويته. والسطور مرتَّبة بالأكبر فرقاً أولاً.',
                drilldown: 'invoices',
            ),
            new ReportDefinition(
                id: 'tax_settings_review',
                category: 'tax',
                label: 'Tax settings review',
                labelAr: 'مراجعة إعدادات الضريبة',
                description: 'Where what you have declared about a company\'s tax registration disagrees with what Odoo actually posted, and which taxes still have no reporting category.',
                descriptionAr: 'المواضع التي يختلف فيها ما أعلنته عن تسجيل الشركة الضريبي عمّا رحَّله أودو فعلاً، والضرائب التي لا تزال بلا فئة تقريرية.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'company_tax_settings',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: [
                    ReportColumn::status('severity', 'Severity', 'الأهمية', StatusLabels::REVIEW_SEVERITY),
                    ReportColumn::text('company', 'Company', 'الشركة', sortable: true),
                    ReportColumn::text('finding', 'Finding', 'الملاحظة'),
                    ReportColumn::text('detail', 'Detail', 'التفصيل'),
                ],
                requires: [],
                sort: 'severity',
                respondsToCurrency: false,
                methodology: 'A local setting never overrules the books. Declaring a company unregistered does not erase tax Odoo recorded for it: the tax is still reported, and the disagreement is listed here for you to resolve in one place or the other. An empty list means the two agree over this period.',
                methodologyAr: 'الإعداد المحلي لا يَعلو على الدفاتر أبداً. فإعلان شركة غير مسجَّلة لا يمحو ضريبة سجَّلها أودو لها: تبقى الضريبة معروضة، ويُدرج التعارض هنا لتحسمه في أحد الموضعين. والقائمة الفارغة تعني اتفاقهما خلال هذه الفترة.',
            ),
        ];

        $keyed = [];

        foreach ($reports as $report) {
            $keyed[$report->id] = $report;
        }

        return $keyed;
    }
}
