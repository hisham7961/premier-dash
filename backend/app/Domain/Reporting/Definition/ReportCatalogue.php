<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FactSource;
use App\Domain\Support\ArtifactClass;
use App\Domain\Tax\TaxReportVisibility;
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
            'company' => ['label' => 'Companies and connections', 'label_ar' => 'الشركات والاتصالات'],
            'sales' => ['label' => 'Sales', 'label_ar' => 'المبيعات'],
            'finance' => ['label' => 'Finance', 'label_ar' => 'المالية'],
            'subscriptions' => ['label' => 'Subscriptions', 'label_ar' => 'الاشتراكات'],
            'tax' => ['label' => 'Tax', 'label_ar' => 'الضريبة'],
            'inventory' => ['label' => 'Inventory', 'label_ar' => 'المخزون'],
            'catalogue' => ['label' => 'Products and purchasing', 'label_ar' => 'المنتجات والمشتريات'],
            'intelligence' => ['label' => 'Forecasts and decisions', 'label_ar' => 'التوقعات والقرارات'],
            'quality' => ['label' => 'Data quality', 'label_ar' => 'جودة البيانات'],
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
        /*
         * `reports_visible`, which the owner decided on 2026-12-19 should mean what its label
         * says. The gate is on the LISTING and deliberately not on `ReportDefinition::permits()`:
         * that is the permission boundary the run endpoint, the export writer, saved reports and
         * scheduled delivery all consult, and gating there would silently stop a tax report the
         * owner had already scheduled — a presentation preference behaving like a revocation.
         * A tax report reached by its id still runs and still answers the same figures.
         *
         * `ReportController::index()` drops a category with nothing left in it, so the whole
         * shelf goes rather than an empty heading. See `TaxReportVisibility` for why the rule is
         * "every company in scope" and not "any".
         */
        $taxIsHidden = TaxReportVisibility::taxCategoryIsHidden();

        return array_filter(
            self::all(),
            static fn (ReportDefinition $report): bool => $report->permits($user)
                && ! ($taxIsHidden && $report->category === TaxReportVisibility::CATEGORY),
        );
    }

    /** Every segment `LedgerDisclosure` knows, for the statements that show every account. */
    private const WHOLE_LEDGER = ['expenses', 'payroll', 'income', 'receivables', 'payables', 'bank'];

    /**
     * The columns every financial statement shares, around its own figures.
     *
     * @return list<ReportColumn>
     */
    private static function statementColumns(ReportColumn ...$figures): array
    {
        return [
            ReportColumn::text('company', 'Company', 'الشركة'),
            ReportColumn::text('account', 'Account', 'الحساب'),
            ReportColumn::localisedText('line', 'Line', 'البند'),
            ...array_values($figures),
            ReportColumn::text('currency', 'Currency', 'العملة'),
            ReportColumn::localisedText('note', 'Note', 'ملاحظة'),
        ];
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
                methodology: "Grouped by the product category Odoo itself records against each product, not by a grouping this platform invented. A line whose product has no category is grouped as uncategorised rather than dropped, so the rows still add up to the period's revenue. Margin uses the cost Odoo wrote on the line itself; lines it left without a cost are excluded from the margin and counted beside it, so a category's margin covers the lines that had a cost rather than treating the rest as free.",
                methodologyAr: 'مُجمَّعة حسب تصنيف المنتج الذي يسجّله أودو نفسه لكل منتج، لا حسب تجميع ابتكرته هذه المنصة. والسطر الذي لا تصنيف لمنتجه يُجمَّع تحت «غير مصنّف» بدل استبعاده، فتبقى الصفوف مطابقة لإيراد الفترة. ويستخدم الهامش الكلفة التي كتبها أودو على السطر نفسه؛ والأسطر التي تركها بلا كلفة تُستبعَد من الهامش وتُحصى بجانبه، فيغطّي هامش التصنيف الأسطرَ التي لها كلفة بدل معاملة الباقي كأنه بلا كلفة.',
            ),
            new ReportDefinition(
                id: 'sales_mix_over_time',
                category: 'sales',
                label: 'Sales mix over time',
                labelAr: 'تركيبة المبيعات عبر الزمن',
                description: 'Revenue period by period, split by what was sold.',
                descriptionAr: 'الإيراد فترةً بفترة، موزَّعًا على ما بيع منه.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'qty_ordered', 'gross_profit'],
                dimensions: ['category'],
                optionalDimensions: ['brand', 'product', 'customer', 'salesperson'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'tax', 'grain', 'sort', 'limit'],
                requires: ['orders', 'categories'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: "The one report grouped by a period and by a grouping at the same time, which is what makes a mix visible: a category that is growing while the total holds flat is a change this shows and a flat ranking cannot. Each bar is a period and each segment of it a category, so the segments add up to the period's revenue — which is only true of a figure that may be added, and revenue, quantity and gross profit are the three here that may. Where there are more categories than a readable chart carries, the smallest are added together into one remainder rather than dropped, and the table keeps every one of them. A period in which a category sold nothing has no segment, which is not the same as a segment of nought.",
                methodologyAr: 'التقرير الوحيد المجمَّع حسب فترة وحسب تجميع في آنٍ واحد، وهذا ما يُظهر التركيبة: فالتصنيف الذي ينمو بينما يبقى الإجمالي ثابتًا تغيُّرٌ يُظهره هذا التقرير ولا يُظهره ترتيبٌ ثابت. كل عمود فترة، وكل جزء منه تصنيف، فتتجمَّع الأجزاء لتساوي إيراد الفترة — وهذا صحيح فقط لرقم يقبل الجمع، والإيراد والكمية ومجمل الربح هي الثلاثة التي تقبله هنا. وحين تزيد التصنيفات عمّا يحتمله رسم مقروء، تُجمَع أصغرها في بندٍ واحد للباقي بدل إسقاطها، ويحتفظ الجدول بها جميعًا. والفترة التي لم يُبَع فيها تصنيفٌ شيئًا لا جزء لها، وهذا غير الجزء الذي قيمته صفر.',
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
                methodology: "The balance is each line's residual as at the end of the period, and days overdue are counted from that date — not from today. A report about March describes March. Every open receivable line is listed, including an intercompany control account: over several companies at once the dashboard's receivable figure eliminates a detected transfer between two of them and this list does not, so the two can differ by that amount.",
                methodologyAr: 'الرصيد هو المتبقي على كل بند حتى نهاية الفترة، وأيام التأخر تُحسب من ذلك التاريخ لا من اليوم. فتقرير مارس يصف مارس. وتُدرَج كل بنود الذمم المفتوحة، ومنها حساب المعاملات البينية: فعند قراءة عدة شركات معاً يستبعد رقم الذمم في لوحة المعلومات التحويل المكتشف بين شركتين منها بينما لا تستبعده هذه القائمة، فقد يختلف الاثنان بذلك المبلغ.',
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
                    // localisedText, not text: the row names are prose this platform writes,
                    // and `text` defaults to `localised: false`. They used to be the KPI
                    // payload's own English key path — `revenue / net_invoiced_sales` — in a
                    // report whose every column header is in both languages.
                    ReportColumn::localisedText('figure', 'Figure', 'الرقم'),
                    ReportColumn::text('state', 'State', 'الحالة'),
                    ReportColumn::money('value', 'Value', 'القيمة'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    // Amounts, percentages, buckets and their subtotal all arrive in the one
                    // money column. `currency` tells a percentage from an amount and nothing
                    // more: it says nothing about a row that repeats another, or one that is
                    // the sum of the rows above it. This does.
                    ReportColumn::localisedText('basis', 'What this row is', 'ما يمثله هذا الصف'),
                    ReportColumn::text('reason', 'If unavailable, why', 'سبب عدم التوفر'),
                ],
                sensitiveHint: Permissions::FINANCE_VIEW_PROFIT,
                methodology: 'Every figure the finance screen computes, including the unavailable ones. A figure that could not be computed is listed with its reason rather than omitted, because an export that drops them reads as a complete picture. The value column is not a column to add up: it carries amounts, percentages, the five receivables-ageing buckets and their own subtotal, and each comparison figure is repeated beside its previous period. Read the "what this row is" column before totalling anything — only rows marked as an amount are additive.',
                methodologyAr: 'كل رقم تحسبه شاشة المالية، بما فيها غير المتاح. والرقم الذي تعذّر حسابه يُدرج مع سببه بدل حذفه، لأن تقريراً يحذفها يبدو صورة كاملة وليس كذلك. وعمود القيمة ليس عموداً يُجمع: فهو يضم مبالغ ونسباً مئوية وشرائح أعمار الذمم الخمس ومجموعها الفرعي، كما يتكرر كل رقم مقارنة بجانب فترته السابقة. راجع عمود «ما يمثله هذا الصف» قبل جمع أي شيء — فالصفوف المعلَّمة كمبلغ وحدها قابلة للجمع.',
            ),

            // ------------------------------------------------- financial statements
            new ReportDefinition(
                id: 'trial_balance',
                category: 'finance',
                label: 'Trial balance',
                labelAr: 'ميزان المراجعة',
                description: 'Every account of each company: what it carried in, what was debited and credited in the period, and what it carries out.',
                descriptionAr: 'كل حساب في كل شركة: رصيده الافتتاحي، وما قُيّد مديناً ودائناً في الفترة، ورصيده الختامي.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ledger',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: self::statementColumns(
                    ReportColumn::money('opening', 'Opening', 'الرصيد الافتتاحي'),
                    ReportColumn::money('debit', 'Debit', 'مدين'),
                    ReportColumn::money('credit', 'Credit', 'دائن'),
                    ReportColumn::money('closing', 'Closing', 'الرصيد الختامي'),
                ),
                requires: ['ledger'],
                respondsToCurrency: false,
                methodology: 'Posted entries only, each company in the currency its books are kept in and never added to another. Opening and closing are debit less credit. Where debits and credits do not agree the difference has a line of its own.',
                methodologyAr: 'القيود المرحَّلة فقط، وكل شركة بعملة دفاترها ولا تُجمع مع غيرها. والرصيدان الافتتاحي والختامي هما المدين ناقص الدائن. وإذا لم يتساوَ المدين والدائن ظهر الفرق في سطر مستقل.',
                ledgerSegments: self::WHOLE_LEDGER,
                artifactClass: ArtifactClass::ACCOUNTING_STATEMENT,
            ),
            new ReportDefinition(
                id: 'general_ledger',
                category: 'finance',
                label: 'General ledger',
                labelAr: 'دفتر الأستاذ العام',
                description: 'Every posted line, account by account in date order, with what the account stood at after it.',
                descriptionAr: 'كل بند مرحَّل، حساباً حساباً وبترتيب التاريخ، مع رصيد الحساب بعده.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ledger',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies', 'account', 'journal'],
                columns: [
                    ReportColumn::text('company', 'Company', 'الشركة'),
                    ReportColumn::text('account', 'Account', 'الحساب', sortable: true),
                    ReportColumn::text('account_name', 'Account name', 'اسم الحساب'),
                    ReportColumn::date('date', 'Date', 'التاريخ', sortable: false),
                    ReportColumn::text('entry', 'Entry', 'القيد'),
                    ReportColumn::text('description', 'Description', 'البيان'),
                    ReportColumn::text('counterparty', 'Counterparty', 'الطرف المقابل'),
                    ReportColumn::localisedText('journal', 'Journal', 'دفتر اليومية'),
                    ReportColumn::money('debit', 'Debit', 'مدين'),
                    ReportColumn::money('credit', 'Credit', 'دائن'),
                    ReportColumn::money('balance', 'Balance after', 'الرصيد بعده'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                ],
                requires: ['ledger'],
                sort: 'account',
                direction: 'asc',
                respondsToCurrency: false,
                methodology: 'The balance after each line starts from what the account carried into the period and is worked out over the whole account, so it carries on from page to page. It stays the account\'s balance when only one journal is shown. It is left empty for a company whose books were not imported back to their beginning.',
                methodologyAr: 'يبدأ الرصيد بعد كل بند من رصيد الحساب عند بداية الفترة، ويُحتسب على الحساب كله فيستمر من صفحة إلى أخرى. ويبقى رصيد الحساب نفسه عند عرض دفتر يومية واحد. ويُترك فارغاً لشركة لم تُستورد دفاترها من بدايتها.',
                drilldown: 'ledger-lines',
                ledgerSegments: self::WHOLE_LEDGER,
                artifactClass: ArtifactClass::ACCOUNTING_STATEMENT,
            ),
            new ReportDefinition(
                id: 'balance_sheet',
                category: 'finance',
                label: 'Balance sheet',
                labelAr: 'الميزانية العمومية',
                description: 'What each company owned, owed and was worth on the last day of the period.',
                descriptionAr: 'ما تملكه كل شركة وما عليها وصافي حقوقها في آخر يوم من الفترة.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ledger',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: self::statementColumns(ReportColumn::money('amount', 'Amount', 'المبلغ')),
                requires: ['ledger'],
                respondsToCurrency: false,
                methodology: 'Balances on the last day of the period, placed by the type Odoo gives each account. Odoo posts no closing entries, so profit not yet distributed is worked out from the income and expense accounts and split at the first day of the period. An account with no type, or one this statement has no place for, is listed on its own with the reason.',
                methodologyAr: 'الأرصدة في آخر يوم من الفترة، وموضع كل حساب بحسب نوعه في أودو. ولا يرحّل أودو قيود إقفال، فتُحتسب الأرباح غير الموزعة من حسابات الإيرادات والمصروفات وتُقسم عند أول يوم من الفترة. والحساب الذي لا نوع له، أو لا موضع له في هذه القائمة، يُدرج وحده مع السبب.',
                ledgerSegments: self::WHOLE_LEDGER,
                artifactClass: ArtifactClass::ACCOUNTING_STATEMENT,
            ),
            new ReportDefinition(
                id: 'profit_and_loss',
                category: 'finance',
                label: 'Profit and loss',
                labelAr: 'قائمة الأرباح والخسائر',
                description: 'What each company earned and spent in the period, beside the period before it.',
                descriptionAr: 'ما كسبته كل شركة وما أنفقته في الفترة، مقارنةً بالفترة التي قبلها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ledger',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: self::statementColumns(
                    ReportColumn::money('amount', 'This period', 'هذه الفترة'),
                    ReportColumn::money('prior', 'Period before', 'الفترة السابقة'),
                ),
                requires: ['ledger'],
                respondsToCurrency: false,
                methodology: 'The totals are the finance screen\'s own figures and the accounts under them are the ledger\'s, both in the currency of the books. A period of whole months is compared with as many whole months before it. Where no cost of sales was posted, gross and net profit are not stated, because sales with no cost behind them would look like profit.',
                methodologyAr: 'الإجماليات هي أرقام شاشة المالية نفسها، والحسابات تحتها من دفتر الأستاذ، وكلها بعملة الدفاتر. وتُقارَن الفترة المكوّنة من أشهر كاملة بعدد مماثل من الأشهر الكاملة قبلها. وإذا لم تُقيَّد أي تكلفة مبيعات فلا يُذكر مجمل الربح ولا صافيه، لأن المبيعات بلا تكلفة تبدو ربحاً.',
                ledgerSegments: ['income', 'expenses', 'payroll'],
                artifactClass: ArtifactClass::ACCOUNTING_STATEMENT,
            ),
            new ReportDefinition(
                id: 'cash_flow_statement',
                category: 'finance',
                label: 'Cash flow statement',
                labelAr: 'قائمة التدفقات النقدية',
                description: 'Where each company\'s money came from and went in the period, from what it held at the start to what it held at the end.',
                descriptionAr: 'من أين جاءت أموال كل شركة وإلى أين ذهبت في الفترة، من رصيدها في البداية إلى رصيدها في النهاية.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ledger',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies'],
                columns: self::statementColumns(ReportColumn::money('amount', 'Amount', 'المبلغ')),
                requires: ['ledger'],
                respondsToCurrency: false,
                methodology: 'What happened, from posted entries, and not a forecast. Each movement is placed by the type of the account on the other side of the entry, which is not the same as an accountant\'s classification under a reporting standard. Moving money between two of a company\'s own accounts is not a movement here. The balances are the ledger\'s and have not been compared with a bank statement.',
                methodologyAr: 'ما حدث فعلاً من القيود المرحَّلة، وليس توقعاً. وتُصنَّف كل حركة بحسب نوع الحساب في الطرف المقابل من القيد، وهذا ليس تصنيف محاسب وفق معيار للتقارير. ونقل المال بين حسابين للشركة نفسها ليس حركة هنا. والأرصدة هي أرصدة دفتر الأستاذ ولم تُقارَن بكشف حساب بنكي.',
                ledgerSegments: self::WHOLE_LEDGER,
                artifactClass: ArtifactClass::ACCOUNTING_STATEMENT,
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
                    // The same permission as the amount it denominates. Without it the run
                    // endpoint dropped `value` and still named "Value currency" in the header
                    // and emitted its values in the rows — so the column that was supposed to
                    // be withheld announced itself through the one describing it.
                    new ReportColumn(
                        'value_currency',
                        'Value currency',
                        'عملة القيمة',
                        permission: Permissions::INVENTORY_VIEW_VALUATION,
                    ),
                ],
                requires: ['inventory'],
                sensitiveHint: Permissions::INVENTORY_VIEW_VALUATION,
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
                sensitiveHint: Permissions::INVENTORY_VIEW_VALUATION,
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
                        // On the column rather than in the report's methodology for the same
                        // reason the note is: the methodology is printed for every reader of
                        // the report, so a sentence there about the cost would tell a reader
                        // who may not see the column that the column exists.
                        note: "Cost is the product's current standard price, not the cost of any past sale. It must not be read as a historical cost. It is company-dependent in Odoo, so it is resolved for the company named beside it, and left empty where the companies in scope pay different amounts for the same product.",
                        noteAr: 'التكلفة هي السعر المعياري الحالي للمنتج، لا تكلفة أي بيع سابق. ولا يصح قراءتها كتكلفة تاريخية. وهي تختلف باختلاف الشركة في أودو، لذا تُحتسب للشركة المذكورة بجانبها، وتُترك فارغة إذا اختلفت تكلفة المنتج نفسه بين الشركات المشمولة بالنطاق.',
                    ),
                    // Whose cost it is. `standard_price` is company-dependent in Odoo, so a
                    // cost with no company named is a figure a reader cannot place — and the
                    // bare column served one company's figure to a reader granted another.
                    // Empty when the companies in scope pay different amounts, which is the
                    // row saying it has no single cost rather than picking one.
                    //
                    // The same permission as the column it qualifies: a reader who may not see
                    // the cost must not be told which company's cost they are not seeing.
                    new ReportColumn(
                        'cost_company',
                        'Cost company',
                        'شركة التكلفة',
                        permission: Permissions::PRODUCTS_VIEW_COST,
                    ),
                ],
                sensitiveHint: Permissions::PRODUCTS_VIEW_COST,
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['tax_collected', 'taxable_base_collected', 'tax_paid', 'taxable_base_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_direction'],
                optionalDimensions: ['company', 'tax', 'tax_group', 'tax_category', 'fiscal_position'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'The tax lines Odoo posted on posted documents, measured on the document date. The net position is collected less paid. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'السطور الضريبية التي رحَّلها أودو على المستندات المرحَّلة، مقاسة على تاريخ المستند. وصافي المركز هو المحصَّل ناقص المدفوع. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['tax_collected', 'tax_paid', 'tax_net', 'taxable_base_collected', 'taxable_base_paid'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'grain'],
                requires: ['tax_lines'],
                sort: null,
                direction: 'asc',
                visualisation: 'line',
                methodology: 'Bucketed on the document date, which is the date Odoo posted the tax on. A document posted in one month for a supply made in another sits in the month it was posted. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'موزّعة على تاريخ المستند، وهو التاريخ الذي رحَّل أودو الضريبة فيه. والمستند المرحَّل في شهر عن توريد تم في شهر آخر يقع في شهر ترحيله. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['tax'],
                optionalDimensions: ['tax_direction', 'tax_group', 'tax_category', 'company'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                visualisation: 'bar',
                methodology: 'Grouped by the tax on the journal item, not by the rate written on the tax today: a rate that changed since the document was posted would otherwise regroup history. A line whose tax Odoo did not name is grouped as unidentified rather than dropped. The rate itself is read a row at a time, in the "Recorded rate" column of the Tax line register, rather than grouped on here. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'مجمَّعة حسب الضريبة المسجَّلة في القيد لا حسب النسبة المدوَّنة على الضريبة اليوم: فنسبة تغيَّرت بعد ترحيل المستند كانت ستعيد تجميع التاريخ. والسطر الذي لم يسمِّ أودو ضريبته يُجمَّع ضمن «غير محددة» بدل استبعاده. أما النسبة نفسها فتُقرأ سطراً سطراً في عمود «النسبة المسجَّلة» من «سجل السطور الضريبية» بدل التجميع عليها هنا. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_group'],
                optionalDimensions: ['tax_direction', 'tax', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'A tax that belongs to no group is reported as having none rather than being folded into the largest group. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'الضريبة التي لا تنتمي إلى مجموعة تُعرض بلا مجموعة بدل ضمّها إلى أكبر مجموعة. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_net', 'tax_line_count'],
                dimensions: ['tax_category'],
                optionalDimensions: ['tax_direction', 'tax', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'The categories are your mapping, not Odoo\'s. A tax you have not categorised is reported as unknown — it is not assumed to be standard, and it is not left out. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'الفئات إسنادك أنت لا إسناد أودو. والضريبة التي لم تُسنِد لها فئة تُعرض بوصفها «غير معروفة» — لا تُفترض أساسية ولا تُستبعد. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['tax_classification'],
                optionalDimensions: ['tax_direction', 'tax', 'tax_category'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'This is evidence, not interpretation. A zero rate recorded in Odoo is reported as a zero rate; whether that supply is exempt, zero-rated or out of scope is the reporting category you assign, and the two are deliberately kept apart. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'هذا دليل لا تفسير. فالنسبة الصفرية المسجَّلة في أودو تُعرض نسبةً صفرية؛ أما كون التوريد معفى أو بنسبة صفر أو خارج النطاق فهو الفئة التقريرية التي تسندها أنت، والاثنان مفصولان عمداً. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base', 'tax_collected', 'tax_line_count'],
                dimensions: ['counterparty'],
                optionalDimensions: ['tax', 'tax_group', 'tax_category', 'fiscal_position'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                fixedFilters: ['tax_direction' => ['collected']],
                requires: ['tax_lines'],
                sort: 'tax_collected',
                visualisation: 'bar',
                methodology: 'Customer documents only — this report is the customer side of the tax ledger and cannot be widened to both. Grouped by the commercial entity, so a branch and its head office are one customer rather than two. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'مستندات العملاء وحدها — هذا التقرير هو جانب العملاء من دفتر الضريبة ولا يمكن توسيعه للجانبين. والتجميع حسب الكيان التجاري، فالفرع ومقرّه الرئيسي عميل واحد لا اثنان. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base', 'tax_paid', 'tax_line_count'],
                dimensions: ['counterparty'],
                optionalDimensions: ['tax', 'tax_group', 'tax_category'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                fixedFilters: ['tax_direction' => ['paid']],
                requires: ['tax_lines', 'supplier_tax'],
                sort: 'tax_paid',
                visualisation: 'bar',
                methodology: 'Supplier documents only. A bill posted without tax contributes nothing here and is not evidence that no tax was charged — it is evidence that none was recorded. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'مستندات الموردين وحدها. والفاتورة المرحَّلة بلا ضريبة لا تساهم هنا، وليست دليلاً على أن لا ضريبة احتُسبت، بل دليل على أن لا ضريبة سُجِّلت. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base_collected', 'tax_collected', 'taxable_base_paid', 'tax_paid', 'tax_line_count'],
                dimensions: ['fiscal_position'],
                optionalDimensions: ['tax_direction', 'tax', 'counterparty'],
                filters: ['period', 'companies', 'currency', 'sort'],
                requires: ['tax_lines'],
                sort: 'taxable_base_collected',
                methodology: 'A document with no fiscal position is reported as having none. That is common and usually means the domestic default; it is not read as an export. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'المستند بلا وضع ضريبي يُعرض بلا وضع. وهذا شائع ويعني عادةً الوضع المحلي الافتراضي، ولا يُقرأ تصديراً. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
                metrics: ['taxable_base', 'tax_collected', 'tax_line_count'],
                dimensions: ['tax'],
                optionalDimensions: ['counterparty', 'fiscal_position', 'tax_category', 'company'],
                filters: ['period', 'companies', 'currency', 'sort'],
                fixedFilters: ['tax_direction' => ['collected'], 'tax_classification' => ['zero_or_exempt']],
                requires: ['tax_lines'],
                sort: 'taxable_base',
                methodology: 'A supply with a zero-rated tax on it is not the same thing as a supply with no tax on it, and this report holds only the first. The second is "Sales with no tax recorded", kept separate on purpose: one is a decision Odoo recorded, the other is the absence of one. Odoo records the taxable base and the tax in the company\'s own currency; the figures here are converted into the reporting currency you selected, each document at the rate for its own date. A return is filed in the company\'s currency, so read these in that currency before filing.',
                methodologyAr: 'التوريد الذي عليه ضريبة بنسبة صفر ليس كالتوريد الذي لا ضريبة عليه، وهذا التقرير يضم الأول وحده. أما الثاني ففي «المبيعات بلا ضريبة مسجَّلة»، وقد فُصلا عمداً: الأول قرار سجَّله أودو، والثاني غياب قرار. يسجّل أودو الوعاء الضريبي والضريبة بعملة الشركة نفسها؛ والأرقام هنا محوَّلة إلى عملة العرض التي اخترتها، كل مستند بسعر تاريخه. والإقرار يُقدَّم بعملة الشركة، فاقرأها بتلك العملة قبل التقديم.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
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
                methodology: 'Two different things in one list, told apart by the last column. "None recorded" is a line Odoo holds no tax on. "Not read" is a line synchronised before this mirror began reading tax references, and its tax is unknown rather than absent. Customer documents only — invoices, credit notes and sales receipts — so a supplier bill with no tax on it is not here. Amounts are in each document\'s own currency and must not be summed across them.',
                methodologyAr: 'شيئان مختلفان في قائمة واحدة، يفرّق بينهما العمود الأخير. «لا ضريبة مسجَّلة» بند لا يحمل أودو عليه ضريبة. و«لم تُقرأ» بند تمت مزامنته قبل أن تبدأ هذه النسخة بقراءة مراجع الضريبة، فضريبته مجهولة لا معدومة. ويقتصر التقرير على مستندات العملاء — الفواتير وإشعارات الدائن وإيصالات البيع — فلا تظهر فيه فاتورة مورّد بلا ضريبة. والمبالغ بعملة كل مستند ولا يصح جمعها بين العملات.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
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
                permission: Permissions::FINANCE_VIEW_TAX,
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
                methodology: 'Both figures are in the document\'s own currency: the header total Odoo wrote, and the sum of the tax lines it posted. They should be equal, and a difference is a synchronisation gap or a document Odoo itself holds inconsistently — either way it is shown rather than reconciled away. Every posted document type is compared, customer and supplier alike: invoices, credit notes and receipts. Rows are ordered by the largest difference first.',
                methodologyAr: 'كلا الرقمين بعملة المستند: الإجمالي الذي كتبه أودو في الترويسة، ومجموع السطور الضريبية التي رحَّلها. ويُفترض تساويهما، والفرق إما فجوة مزامنة أو مستند يحمله أودو نفسه متعارضاً — وفي الحالين يُعرض بدل تسويته. وتُقارَن كل أنواع المستندات المرحَّلة لدى العملاء والموردين: الفواتير وإشعارات الدائن والإيصالات. والسطور مرتَّبة بالأكبر فرقاً أولاً.',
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
                permission: Permissions::FINANCE_VIEW_TAX,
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
                methodology: 'A local setting never overrules the books. Declaring a company unregistered does not erase tax Odoo recorded for it: the tax is still reported, and the disagreement is listed here for you to resolve in one place or the other. Most of these checks are bounded by the period you chose. The registration-date checks are not, on purpose: a registration that began or ended on a date is a fact about the whole book and not about a month, so they scan every mirrored document before the registration date and every one after the date registration ended, whatever period is selected. Each finding states the range it was found in. An empty list means the two agree — over this period for the period-bounded checks, and over the whole mirrored history for the registration dates.',
                methodologyAr: 'الإعداد المحلي لا يَعلو على الدفاتر أبداً. فإعلان شركة غير مسجَّلة لا يمحو ضريبة سجَّلها أودو لها: تبقى الضريبة معروضة، ويُدرج التعارض هنا لتحسمه في أحد الموضعين. ومعظم هذه الفحوص مقيَّدة بالفترة التي اخترتها، أما فحوص تاريخ التسجيل فغير مقيَّدة بها عن قصد: فبدء التسجيل أو انتهاؤه في تاريخ ما حقيقة تخص الدفتر كله لا شهراً بعينه، لذا تفحص كل مستند مُرحَّل قبل تاريخ التسجيل وكل مستند بعد تاريخ انتهائه، أياً كانت الفترة المختارة. وتذكر كل ملاحظة النطاق الذي وُجدت فيه. والقائمة الفارغة تعني اتفاقهما — خلال هذه الفترة للفحوص المقيَّدة بها، وعلى كامل التاريخ المُرحَّل لتواريخ التسجيل.',
            ),

            // ------------------------------------------- companies and connections
            new ReportDefinition(
                id: 'company_comparison',
                category: 'company',
                label: 'Company comparison',
                labelAr: 'مقارنة الشركات',
                description: 'Every company you can see, side by side, on the figures that decide a month.',
                descriptionAr: 'كل شركة يمكنك الاطلاع عليها، جنباً إلى جنب، على الأرقام التي يُحسم بها الشهر.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'gross_profit', 'margin_percent', 'invoiced_revenue', 'collections', 'outstanding_balance'],
                dimensions: ['company'],
                optionalDimensions: ['connection', 'currency'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort'],
                requires: ['orders'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'One row per company, each figure the same one that company\'s own dashboard shows — nothing is pooled and nothing is averaged across companies. Which companies appear is your scope, and seeing more than one at once is itself a permission; a reader who holds only one company sees one row rather than a comparison.',
                methodologyAr: 'صف واحد لكل شركة، وكل رقم هو نفسه الرقم الذي تعرضه لوحة تلك الشركة — لا يُجمَع شيء ولا يُحسب متوسط عبر الشركات. والشركات الظاهرة هي نطاقك، ورؤية أكثر من شركة معاً صلاحية بحد ذاتها؛ فمن يملك شركة واحدة يرى صفاً واحداً لا مقارنة.',
            ),
            new ReportDefinition(
                id: 'connection_overview',
                category: 'company',
                label: 'Connection overview',
                labelAr: 'نظرة عامة على الاتصالات',
                description: 'The same figures rolled up by Odoo installation, for a business whose companies live in more than one database.',
                descriptionAr: 'الأرقام نفسها مُجمَّعة حسب تثبيت أودو، لمنشأة تتوزّع شركاتها على أكثر من قاعدة بيانات.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SALES_LINES,
                permission: Permissions::SALES_VIEW,
                metrics: ['revenue', 'invoiced_revenue', 'collections', 'outstanding_balance', 'order_count', 'customer_count'],
                dimensions: ['connection'],
                optionalDimensions: ['company', 'currency'],
                filters: ['period', 'companies', 'currency', 'tax', 'sort'],
                requires: ['orders'],
                sort: 'revenue',
                visualisation: 'bar',
                respondsToTaxSwitch: true,
                methodology: 'Grouped by the connection each record was mirrored from. The grouping is a label on rows your scope has already narrowed: a connection you hold no company in has no row here, because the company filter runs before the grouping does. A customer trading with two companies in two installations counts once in each row and once in the total, which is the same rule every other grouping follows.',
                methodologyAr: 'مُجمَّعة حسب الاتصال الذي نُسخ منه كل سجل. والتجميع تسمية على صفوف ضيّقها نطاقك مسبقاً: فالاتصال الذي لا تملك فيه شركة لا صف له هنا، لأن مرشّح الشركة يُطبَّق قبل التجميع. والعميل الذي يتعامل مع شركتين في تثبيتين يُحتسب مرة في كل صف ومرة في الإجمالي، وهي القاعدة نفسها في كل تجميع آخر.',
            ),

            // ----------------------------------------------------------- expenses
            new ReportDefinition(
                id: 'expenses_over_time',
                category: 'finance',
                label: 'Expenses over time',
                labelAr: 'المصروفات عبر الزمن',
                description: 'What the business spent, period by period, and what share of revenue it took.',
                descriptionAr: 'ما أنفقته المنشأة، فترةً بفترة، وكم بلغت نسبته من الإيرادات.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::OPERATING_EXPENSE_LINES,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                metrics: ['operating_expenses', 'cash_operating_expenses', 'depreciation_expense', 'expense_to_revenue', 'expense_entry_count'],
                grain: 'auto',
                filters: ['period', 'companies', 'currency', 'grain'],
                requires: ['expenses'],
                sort: null,
                direction: 'asc',
                visualisation: 'line',
                methodology: 'Posted expense entries on their accounting date, excluding cost of sales — that belongs to gross profit, not to running costs. The cash figure takes depreciation out, because a depreciation charge is not money leaving the business this period.',
                methodologyAr: 'قيود المصروفات المرحَّلة على تاريخها المحاسبي، باستثناء تكلفة المبيعات — فهي تخص مجمل الربح لا مصاريف التشغيل. والرقم النقدي يستبعد الإهلاك، لأن قسط الإهلاك ليس مالاً يخرج من المنشأة في هذه الفترة.',
            ),
            new ReportDefinition(
                id: 'expenses_by_category',
                category: 'finance',
                label: 'Expenses by category',
                labelAr: 'المصروفات حسب الفئة',
                description: 'Where the money went, by the category each expense account belongs to.',
                descriptionAr: 'أين ذهب المال، حسب الفئة التي ينتمي إليها كل حساب مصروف.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::OPERATING_EXPENSE_LINES,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                metrics: ['operating_expenses', 'cash_operating_expenses', 'expense_entry_count'],
                dimensions: ['expense_category'],
                optionalDimensions: ['company', 'connection', 'account'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                requires: ['expenses'],
                sort: 'operating_expenses',
                visualisation: 'bar',
                methodology: 'Categories are this platform\'s own grouping of Odoo\'s expense accounts, so that "rent" and "utilities" read as words rather than as account codes. An account nobody has categorised is reported as uncategorised rather than dropped, because a category list that quietly omits spending understates the total it sits beside.',
                methodologyAr: 'الفئات تجميع خاص بهذه المنصة لحسابات المصروفات في أودو، كي يُقرأ «الإيجار» و«المرافق» كلماتٍ لا رموز حسابات. والحساب غير المصنَّف يُعرض بوصفه غير مصنَّف لا يُحذف، لأن قائمة فئات تُسقط إنفاقاً بصمت تُقلّل الإجمالي المعروض بجانبها.',
            ),

            // ------------------------------------------------------ subscriptions
            new ReportDefinition(
                id: 'subscription_revenue',
                category: 'subscriptions',
                label: 'Recurring revenue by plan',
                labelAr: 'الإيراد المتكرر حسب الخطة',
                description: 'Monthly and annual recurring revenue as it stands now, by subscription plan.',
                descriptionAr: 'الإيراد المتكرر الشهري والسنوي كما هو الآن، حسب خطة الاشتراك.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::SUBSCRIPTIONS,
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                metrics: ['recurring_revenue', 'annual_recurring_revenue', 'active_subscriptions', 'subscribed_customers', 'revenue_per_subscribed_customer'],
                dimensions: ['subscription_plan'],
                optionalDimensions: ['billing_cycle', 'subscription_state', 'customer', 'company', 'connection'],
                filters: ['companies', 'currency', 'sort', 'limit'],
                requires: ['subscriptions'],
                sort: 'recurring_revenue',
                visualisation: 'bar',
                methodology: 'A snapshot as at the last synchronisation, not a period figure: a subscription mirror holds what is running now and carries no history of its own, so the period filter is deliberately not offered. Recurring revenue is each contract\'s monthly amount as Odoo itself computes it, read from the record and not derived here, and the annual figure is twelve of it — neither is an amount anybody was invoiced. For a weekly or a daily billing cycle no exact monthly equivalent exists, so Odoo\'s own figure for those rests on a calendar convention; the `billing_cycle` dimension says which cycle each row is on.',
                methodologyAr: 'لقطة عند آخر مزامنة لا رقم فترة: فنسخة الاشتراكات تحمل ما هو جارٍ الآن ولا تحمل تاريخاً خاصاً بها، لذلك لا يُعرض مرشّح الفترة عمداً. والإيراد المتكرر هو المبلغ الشهري لكل عقد كما يحسبه أودو نفسه، مقروءاً من السجل لا مشتقاً هنا، والرقم السنوي اثنا عشر مثله — وليس أيٌّ منهما مبلغاً فُوتر به أحد. وللدورة الأسبوعية أو اليومية لا يوجد مقابل شهري دقيق، فرقم أودو لها يقوم على اصطلاح تقويمي؛ ويبيّن تجميع «دورة الفوترة» دورةَ كل صف.',
            ),
            new ReportDefinition(
                id: 'subscription_renewals',
                category: 'subscriptions',
                label: 'Upcoming renewals',
                labelAr: 'التجديدات القادمة',
                description: 'Contracts Odoo expects to bill next, soonest first, with the ones whose date has already passed.',
                descriptionAr: 'العقود التي يتوقّع أودو فوترتها تالياً، الأقرب أولاً، ومعها ما مضى تاريخه.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'subscription_renewals',
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                filters: ['companies', 'currency'],
                columns: [
                    ReportColumn::date('due_on', 'Bills on', 'تاريخ الفوترة'),
                    ReportColumn::count('days_until', 'Days away', 'عدد الأيام'),
                    ReportColumn::text('customer_name', 'Customer', 'العميل'),
                    ReportColumn::text('order_name', 'Contract', 'العقد'),
                    ReportColumn::text('plan_name', 'Plan', 'الخطة'),
                    ReportColumn::status('subscription_state', 'Stage', 'المرحلة', StatusLabels::SUBSCRIPTION_STATE),
                    ReportColumn::money('recurring_monthly', 'Monthly amount', 'المبلغ الشهري', currencyFrom: 'recurring_currency'),
                    ReportColumn::text('recurring_currency', 'Currency', 'العملة'),
                    ReportColumn::date('ends_on', 'Contract ends', 'انتهاء العقد'),
                ],
                requires: ['subscriptions'],
                sort: 'due_on',
                direction: 'asc',
                respondsToCurrency: false,
                methodology: 'The next billing date Odoo itself records, mirrored verbatim. It is a date Odoo expects to invoice on, not a promise that the contract will be renewed, and the amount is the contract\'s monthly figure rather than what the next invoice will come to unless it bills monthly. The period filter is not offered: a renewal due next week is due next week whichever month you are looking at. A date already past is listed with a negative number of days rather than hidden — it is a fact about the mirror or about a contract nobody has invoiced, and both are worth seeing.',
                methodologyAr: 'تاريخ الفوترة القادم كما يسجّله أودو نفسه، منسوخاً حرفياً. وهو تاريخ يتوقّع أودو أن يُفوتر فيه، لا وعداً بتجديد العقد، والمبلغ هو الرقم الشهري للعقد لا ما ستبلغه الفاتورة القادمة إلا إن كان يُفوتر شهرياً. ولا يُعرض مرشّح الفترة: فالتجديد المستحق الأسبوع القادم مستحق فيه أياً كان الشهر المعروض. والتاريخ الذي مضى يُدرج بعدد أيام سالب لا يُخفى — فهو حقيقة عن النسخة أو عن عقد لم يُفوتره أحد، وكلاهما يستحق الاطلاع.',
                drilldown: 'customers',
            ),
            new ReportDefinition(
                id: 'subscription_movement',
                category: 'subscriptions',
                label: 'Recurring revenue movement',
                labelAr: 'حركة الإيراد المتكرر',
                description: 'What opened, what was added, what shrank, what ended, and what closed — with the four retention rates over the same window.',
                descriptionAr: 'ما كان في البداية، وما أُضيف، وما انكمش، وما انتهى، وما بقي — مع معدلات الاحتفاظ الأربعة على المدة نفسها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'subscription_movement',
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::status('figure', 'Figure', 'الرقم', StatusLabels::BRIDGE_FIGURE),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::FIGURE_STATE),
                    ReportColumn::money('value', 'Value', 'القيمة'),
                    ReportColumn::text('unit', 'Unit', 'الوحدة'),
                    ReportColumn::localisedText('reason', 'If unavailable, why', 'سبب عدم التوفر'),
                ],
                requires: ['subscriptions'],
                sort: null,
                direction: 'asc',
                methodology: 'Measured from what this platform observed at the two ends of the period, never from Odoo history it does not keep: a window that starts before observation began is reported as uncovered rather than as nought. The bridge closes — opening plus new plus expansion minus contraction minus churned equals closing — and the report says so, because a bridge that does not close is five numbers and a hope.',
                methodologyAr: 'مقيسة مما لاحظته هذه المنصة عند طرفَي الفترة، لا من تاريخ لا يحتفظ به أودو: فالمدة التي تبدأ قبل بدء الملاحظة تُعرض بوصفها غير مغطاة لا بوصفها صفراً. والمعادلة تُغلق — الافتتاح زائد الجديد زائد التوسّع ناقص الانكماش ناقص المنتهي يساوي الإقفال — والتقرير يقول ذلك، لأن معادلة لا تُغلق هي خمسة أرقام وأمنية.',
            ),
            new ReportDefinition(
                id: 'subscription_retention',
                category: 'subscriptions',
                label: 'Cohort retention',
                labelAr: 'احتفاظ الأفواج',
                description: 'For each month a customer first subscribed, how much of that cohort was still subscribed later.',
                descriptionAr: 'لكل شهر اشترك فيه عميل لأول مرة، كم بقي من ذلك الفوج مشتركاً لاحقاً.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'subscription_retention',
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                filters: ['companies'],
                columns: [
                    ReportColumn::text('cohort', 'First subscribed', 'شهر أول اشتراك'),
                    ReportColumn::count('subscriptions', 'Contracts', 'العقود'),
                    ReportColumn::count('customers', 'Customers', 'العملاء'),
                    ReportColumn::count('month', 'Months later', 'بعد كم شهر'),
                    ReportColumn::text('retained', 'Still subscribed', 'ما زال مشتركاً'),
                    ReportColumn::status('state', 'State', 'الحالة', StatusLabels::COHORT_STATE),
                ],
                requires: ['subscriptions'],
                sort: null,
                direction: 'asc',
                respondsToCurrency: false,
                methodology: 'Cohort membership is read from the date Odoo records as a customer\'s first contract. Retention is read from what this platform observed at each month end, so a month before observation began is reported as unobserved rather than as a retention of nought. An unobserved month and a month in which everybody left look nothing alike and are never printed alike.',
                methodologyAr: 'تُقرأ عضوية الفوج من التاريخ الذي يسجّله أودو لأول عقد للعميل. ويُقرأ الاحتفاظ مما لاحظته هذه المنصة في نهاية كل شهر، لذلك يُعرض الشهر السابق لبدء الملاحظة على أنه غير ملاحَظ لا على أنه احتفاظ صفري. فالشهر غير الملاحَظ والشهر الذي غادر فيه الجميع لا يتشابهان، ولا يُطبعان متشابهين أبداً.',
            ),

            // ------------------------------------------------- budget and planning
            new ReportDefinition(
                id: 'budget_variance',
                category: 'finance',
                label: 'Budget variance',
                labelAr: 'انحراف الميزانية',
                description: 'Each budget against the figure it is measured by, with the variance and what share of the plan has been used.',
                descriptionAr: 'كل ميزانية مقابل الرقم الذي تُقاس به، مع الانحراف ونسبة ما استُهلك من الخطة.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'budget_variance',
                permission: Permissions::FINANCE_VIEW,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('company', 'Company', 'الشركة'),
                    ReportColumn::localisedText('measure', 'Measured by', 'يُقاس بـ'),
                    ReportColumn::localisedText('member', 'Applies to', 'ينطبق على'),
                    ReportColumn::text('period', 'Period', 'الفترة'),
                    ReportColumn::money('budget', 'Budget', 'الميزانية'),
                    ReportColumn::money('actual', 'Actual', 'الفعلي'),
                    ReportColumn::money('variance', 'Variance', 'الانحراف'),
                    ReportColumn::text('variance_percent', 'Variance %', 'نسبة الانحراف'),
                    ReportColumn::status('status', 'Status', 'الحالة', StatusLabels::BUDGET_STATUS),
                ],
                requires: ['budgets'],
                sort: null,
                methodology: 'A budget is this platform\'s own management plan. It is never written to Odoo and never added to an accounting figure. The actual beside it is the same figure the dashboard computes for that measure over the same period, so a variance here and a figure there cannot disagree. A budget whose actual could not be computed — a figure your role does not open, a period with no data — is listed with the reason instead of a variance, because a blank variance reads as nil variance.',
                methodologyAr: 'الميزانية خطة إدارية خاصة بهذه المنصة. لا تُكتب إلى أودو أبداً ولا تُضاف إلى أي رقم محاسبي. والرقم الفعلي بجانبها هو نفسه الذي تحسبه اللوحة لذلك المقياس على الفترة نفسها، فلا يمكن أن يختلف انحراف هنا عن رقم هناك. والميزانية التي تعذّر حساب فعليّها — رقم لا تفتحه صلاحيتك، أو فترة بلا بيانات — تُدرج مع السبب بدل انحراف، لأن الانحراف الفارغ يُقرأ انحرافاً صفرياً.',
            ),

            // --------------------------------------------------------- data quality
            new ReportDefinition(
                id: 'data_quality',
                category: 'quality',
                label: 'Data quality findings',
                labelAr: 'ملاحظات جودة البيانات',
                description: 'What this platform can tell is wrong, missing or unverifiable in the data it is reporting on.',
                descriptionAr: 'ما تستطيع هذه المنصة أن تجزم بأنه خاطئ أو ناقص أو غير قابل للتحقق في البيانات التي تقدّم تقاريرها عنها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'data_quality',
                permission: Permissions::ADMIN_VIEW_SYNC_HEALTH,
                filters: ['companies'],
                columns: [
                    ReportColumn::status('severity', 'Severity', 'الأهمية', StatusLabels::QUALITY_SEVERITY),
                    ReportColumn::status('state', 'Certainty', 'درجة اليقين', StatusLabels::QUALITY_CERTAINTY),
                    ReportColumn::text('check', 'Check', 'الفحص'),
                    ReportColumn::localisedText('title', 'Finding', 'الملاحظة'),
                    ReportColumn::localisedText('detail', 'Detail', 'التفصيل'),
                    ReportColumn::text('company', 'Company', 'الشركة'),
                    ReportColumn::text('connection', 'Connection', 'الاتصال'),
                    ReportColumn::localisedText('affected_metrics', 'Figures affected', 'الأرقام المتأثرة'),
                    ReportColumn::localisedText('remediation', 'What to do', 'ما العمل'),
                ],
                requires: [],
                sort: null,
                respondsToCurrency: false,
                methodology: 'The checks run now, against the data in your scope, rather than being read from a stored verdict. A finding is reported with its certainty as well as its severity: confirmed means the platform measured the condition, a warning means it saw a sign of it, and unknown means a check could not be completed — which is not the same as a clean result and is never printed as one.',
                methodologyAr: 'تُجرى الفحوص الآن على البيانات ضمن نطاقك، لا تُقرأ من حكم مخزَّن. وتُعرض الملاحظة بدرجة يقينها إلى جانب أهميتها: المؤكَّد يعني أن المنصة قاست الحالة، والتحذير يعني أنها رأت مؤشراً عليها، وغير المعروف يعني أن فحصاً تعذّر إتمامه — وهو ليس نتيجة سليمة ولا يُطبع على أنه كذلك أبداً.',
            ),
            new ReportDefinition(
                id: 'sync_completeness',
                category: 'quality',
                label: 'Synchronisation completeness',
                labelAr: 'اكتمال المزامنة',
                description: 'Per mirrored model: how many records Odoo holds, how many are here, and what is missing.',
                descriptionAr: 'لكل نموذج منسوخ: كم سجلاً لدى أودو، وكم سجلاً هنا، وما الناقص.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'sync_completeness',
                permission: Permissions::ADMIN_VIEW_SYNC_HEALTH,
                filters: ['companies'],
                columns: [
                    ReportColumn::date('checked_at', 'Checked', 'وقت الفحص'),
                    ReportColumn::text('company', 'Company', 'الشركة'),
                    ReportColumn::text('model', 'Odoo model', 'نموذج أودو'),
                    ReportColumn::status('status', 'Verdict', 'الحكم', StatusLabels::COMPLETENESS_STATUS),
                    ReportColumn::count('source_count', 'In Odoo', 'في أودو', sortable: true),
                    ReportColumn::count('local_count', 'Here', 'هنا', sortable: true),
                    ReportColumn::count('missing_count', 'Missing', 'ناقص', sortable: true),
                    ReportColumn::count('unexpected_count', 'Here but not in Odoo', 'هنا وليس في أودو', sortable: true),
                    ReportColumn::text('note', 'Note', 'ملاحظة'),
                ],
                requires: ['completeness'],
                sort: 'checked_at',
                respondsToCurrency: false,
                methodology: 'Each row is one completeness check as it was recorded, not a figure recomputed now: a count is only true of the moment it was taken. "Missing" counts records Odoo has and this mirror does not. A model the connection could not read is reported as unreadable rather than as complete, because a comparison that never happened is not an agreement.',
                methodologyAr: 'كل صف فحص اكتمال كما سُجِّل، لا رقماً أُعيد حسابه الآن: فالعدّ لا يصحّ إلا للحظة أُخذ فيها. و«الناقص» يعدّ السجلات الموجودة في أودو وغير الموجودة في هذه النسخة. والنموذج الذي تعذّر على الاتصال قراءته يُعرض بوصفه غير مقروء لا بوصفه مكتملاً، لأن مقارنة لم تحدث ليست اتفاقاً.',
            ),
            new ReportDefinition(
                id: 'odoo_reconciliation',
                category: 'quality',
                label: 'Odoo reconciliation',
                labelAr: 'مطابقة أودو',
                description: 'Figures this platform computed against the same figures read back from Odoo, and where the two differ.',
                descriptionAr: 'أرقام حسبتها هذه المنصة مقابل الأرقام نفسها مقروءةً من أودو، وأين يختلفان.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'odoo_reconciliation',
                permission: Permissions::ADMIN_VIEW_SYNC_HEALTH,
                filters: ['companies'],
                columns: [
                    ReportColumn::date('checked_at', 'Checked', 'وقت الفحص'),
                    ReportColumn::text('company', 'Company', 'الشركة'),
                    ReportColumn::text('measure', 'Figure', 'الرقم'),
                    ReportColumn::text('period', 'Period', 'الفترة'),
                    ReportColumn::status('status', 'Verdict', 'الحكم', StatusLabels::RECONCILIATION_STATUS),
                    ReportColumn::money('source_value', 'Odoo says', 'أودو يقول', currencyFrom: 'currency'),
                    ReportColumn::money('local_value', 'This platform says', 'المنصة تقول', currencyFrom: 'currency'),
                    ReportColumn::money('difference', 'Difference', 'الفرق', currencyFrom: 'currency'),
                    ReportColumn::text('currency', 'Currency', 'العملة'),
                    ReportColumn::count('source_records', 'Records in Odoo', 'سجلات أودو'),
                    ReportColumn::count('local_records', 'Records here', 'سجلات هنا'),
                    ReportColumn::text('note', 'Note', 'ملاحظة'),
                ],
                requires: ['reconciliation'],
                sort: 'checked_at',
                respondsToCurrency: false,
                methodology: 'Each row is one comparison as it was recorded. The four ways a comparison can fail to happen — Odoo unreadable, the read refused, the figure unverifiable, the check not attempted — are kept apart from the one way it can disagree, because a reader shown all five under one word would be told the books disagree when nobody has checked.',
                methodologyAr: 'كل صف مقارنة كما سُجِّلت. والطرق الأربع التي قد لا تتم بها المقارنة — تعذّر قراءة أودو، ورفض القراءة، وتعذّر التحقق، وعدم المحاولة — تبقى منفصلة عن الطريقة الوحيدة للاختلاف، لأن من يُعرض عليه الخمسة تحت كلمة واحدة يُقال له إن الدفاتر مختلفة ولم يفحصها أحد.',
            ),
            new ReportDefinition(
                id: 'ai_benchmark',
                category: 'quality',
                label: 'Model evaluation results',
                labelAr: 'نتائج تقييم النماذج',
                description: 'How each evaluated model answered the corpus: which tool it chose, whether its figures were grounded, and what it cost.',
                descriptionAr: 'كيف أجاب كل نموذج مُقيَّم على مجموعة الاختبار: أي أداة اختار، وهل كانت أرقامه مستندة، وكم كلّف.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'ai_benchmark',
                permission: Permissions::AI_MANAGE,
                filters: ['companies'],
                columns: [
                    ReportColumn::date('ran_at', 'Run', 'وقت التشغيل'),
                    ReportColumn::text('model', 'Model', 'النموذج'),
                    ReportColumn::text('category', 'Category', 'الفئة'),
                    ReportColumn::text('case_id', 'Case', 'الحالة'),
                    ReportColumn::status('state', 'Outcome', 'النتيجة', StatusLabels::BENCHMARK_CASE_STATE),
                    ReportColumn::text('expected_tool', 'Tool expected', 'الأداة المتوقعة'),
                    ReportColumn::text('chosen_tool', 'Tool chosen', 'الأداة المختارة'),
                    ReportColumn::count('figures_stated', 'Figures stated', 'أرقام ذُكرت'),
                    ReportColumn::count('figures_grounded', 'Figures grounded', 'أرقام مستندة'),
                    ReportColumn::count('latency_ms', 'Latency (ms)', 'زمن الاستجابة (مللي)'),
                    ReportColumn::money('cost', 'Cost', 'التكلفة', currencyFrom: 'cost_currency'),
                ],
                requires: ['benchmarks'],
                sort: 'ran_at',
                respondsToCurrency: false,
                methodology: 'One row per case per model, read from the stored run rather than re-answered. "Figures grounded" counts the figures in an answer that this platform could match to a figure it had computed; a stated figure that could not be matched is what a hallucinated number looks like from here. Only runs whose companies are all inside your scope are listed.',
                methodologyAr: 'صف واحد لكل حالة لكل نموذج، مقروء من التشغيل المخزَّن لا مُعاد سؤاله. و«أرقام مستندة» يعدّ الأرقام في الإجابة التي استطاعت المنصة مطابقتها برقم حسبته؛ والرقم المذكور الذي تعذّرت مطابقته هو ما يبدو عليه الرقم المُختلَق من هنا. ولا تُدرج إلا التشغيلات التي تقع شركاتها كلها ضمن نطاقك.',
            ),

            // ------------------------------------------------- purchasing partners
            new ReportDefinition(
                id: 'supplier_performance',
                category: 'catalogue',
                label: 'Supplier performance',
                labelAr: 'أداء المورّدين',
                description: 'What each supplier was ordered, what arrived on time, and how late the rest was.',
                descriptionAr: 'ما طُلب من كل مورّد، وما وصل في موعده، وكم تأخّر الباقي.',
                kind: ReportDefinition::KIND_ANALYSIS,
                source: FactSource::PURCHASE_ORDERS,
                permission: Permissions::PURCHASES_VIEW,
                metrics: ['purchase_total', 'purchase_order_count', 'receipts_due', 'receipt_on_time_rate', 'receipt_completion_rate', 'average_receipt_delay'],
                dimensions: ['supplier'],
                optionalDimensions: ['company', 'connection', 'currency'],
                filters: ['period', 'companies', 'currency', 'sort', 'limit'],
                requires: ['purchases'],
                sort: 'purchase_total',
                visualisation: 'bar',
                methodology: 'Orders are measured on their order date and receipts on the date they were scheduled for, so a supplier\'s on-time rate is about the promises made in this period rather than the deliveries that happened to land in it. A rate is recomputed from its two counts and never averaged across suppliers.',
                methodologyAr: 'تُقاس الطلبات على تاريخ الطلب والاستلامات على التاريخ المقرر لها، فتكون نسبة الالتزام عن الوعود المقطوعة في هذه الفترة لا عن الشحنات التي صادف وصولها فيها. والنسبة يُعاد حسابها من عدديها ولا تُحسب كمتوسط عبر المورّدين.',
            ),

            // ------------------------------------------ forecasts and decisions
            new ReportDefinition(
                id: 'abc_analysis',
                category: 'intelligence',
                label: 'ABC analysis',
                labelAr: 'تحليل ABC',
                description: 'Products ranked by what they contribute, and the class each falls in.',
                descriptionAr: 'المنتجات مرتَّبة حسب مساهمتها، والفئة التي يقع فيها كل منها.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'abc_analysis',
                permission: Permissions::SALES_VIEW,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::count('rank', 'Rank', 'الترتيب'),
                    ReportColumn::text('product', 'Product', 'المنتج'),
                    ReportColumn::text('class', 'Class', 'الفئة'),
                    ReportColumn::money('revenue', 'Revenue', 'الإيراد', currencyFrom: 'currency'),
                    ReportColumn::text('share', 'Share', 'الحصة'),
                    ReportColumn::text('cumulative', 'Cumulative share', 'الحصة التراكمية'),
                ],
                requires: ['orders'],
                sort: null,
                direction: 'asc',
                methodology: 'The engine\'s own ranking, on the revenue figure the dashboard shows for each product. The class boundaries are the standard 80 and 95 per cent of cumulative contribution; a product with no revenue in the period is not ranked rather than ranked last, because nought is not a contribution of nought per cent.',
                methodologyAr: 'ترتيب المحرك نفسه، على رقم الإيراد الذي تعرضه اللوحة لكل منتج. وحدود الفئات هي 80 و95 بالمئة المعتادة من المساهمة التراكمية؛ والمنتج الذي لا إيراد له في الفترة لا يُرتَّب أخيراً بل لا يُرتَّب، لأن الصفر ليس مساهمة بنسبة صفر بالمئة.',
                drilldown: 'products',
            ),
            new ReportDefinition(
                id: 'smart_reorder',
                category: 'intelligence',
                label: 'Reorder recommendations',
                labelAr: 'توصيات إعادة الطلب',
                description: 'What the engine suggests buying, for the products running low, and when to order it.',
                descriptionAr: 'ما يقترح المحرك شراءه، للمنتجات التي أوشكت على النفاد، ومتى يُطلب.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'smart_reorder',
                permission: Permissions::INVENTORY_VIEW,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('product', 'Product', 'المنتج'),
                    ReportColumn::text('risk', 'Risk', 'الخطورة'),
                    ReportColumn::quantity('on_hand', 'On hand', 'في المخزن'),
                    ReportColumn::quantity('demand_per_day', 'Demand per day', 'الطلب يومياً'),
                    ReportColumn::count('cover_days', 'Days to cover', 'أيام التغطية'),
                    ReportColumn::quantity('reorder_point', 'Reorder point', 'نقطة إعادة الطلب'),
                    ReportColumn::quantity('suggested_quantity', 'Suggested quantity', 'الكمية المقترحة'),
                    ReportColumn::date('depletion_date', 'Estimated depletion', 'النفاد المتوقع'),
                    ReportColumn::date('order_by', 'Order by', 'يُطلب قبل'),
                ],
                requires: ['inventory'],
                sort: null,
                direction: 'asc',
                methodology: 'These are recommendations. Nothing here writes to Odoo and nothing raises a purchase order. The products are the ones already running low — the same list the Smart Reorder screen opens on — and the demand rate is measured from this platform\'s own history of movements, so a product with too little history is listed with the reason rather than with a quantity invented from one week.',
                methodologyAr: 'هذه توصيات. ولا شيء هنا يكتب في أودو ولا ينشئ طلب شراء. والمنتجات هي التي أوشكت على النفاد — القائمة نفسها التي تفتح عليها شاشة إعادة الطلب الذكية — ومعدل الطلب مقيس من تاريخ الحركات لدى هذه المنصة، فالمنتج الذي تاريخه أقصر من اللازم يُدرج مع السبب لا بكمية مُختلَقة من أسبوع واحد.',
                drilldown: 'products',
            ),
            new ReportDefinition(
                id: 'demand_forecast',
                category: 'intelligence',
                label: 'Revenue outlook',
                labelAr: 'توقع الإيرادات',
                description: 'Measured revenue per period and the projection that follows it, with the interval around each projected figure.',
                descriptionAr: 'الإيراد المقاس لكل فترة والتوقع الذي يليه، مع المدى حول كل رقم متوقَّع.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'demand_forecast',
                permission: Permissions::SALES_VIEW,
                // The figures are revenue, so `sales.view`; the statement is about months
                // that have not happened, so §27's forecast key as well — the same pair
                // `/analytics/forecast` stacks as two middlewares. Without the second, a
                // reader refused that endpoint read the identical projection here.
                alsoRequires: Permissions::DASHBOARD_VIEW_FORECASTS,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('bucket', 'Period', 'الفترة'),
                    ReportColumn::status('basis', 'Measured or projected', 'مقاس أم متوقَّع', StatusLabels::FORECAST_BASIS),
                    ReportColumn::money('value', 'Revenue', 'الإيراد', currencyFrom: 'currency'),
                    ReportColumn::money('low', 'Low', 'الحد الأدنى', currencyFrom: 'currency'),
                    ReportColumn::money('high', 'High', 'الحد الأعلى', currencyFrom: 'currency'),
                    ReportColumn::status('method', 'Method', 'الطريقة', StatusLabels::FORECAST_METHOD),
                ],
                requires: ['orders'],
                sort: null,
                direction: 'asc',
                methodology: 'Every row says whether it is measured or projected, and a projected row carries the interval the method produced — a measured one carries none, because a measurement has no interval. The projection is fitted to this platform\'s measured history and names the method it used; it is not a promise, and nothing here is written back to Odoo as a figure.',
                methodologyAr: 'كل صف يقول إن كان مقاساً أم متوقَّعاً، والصف المتوقَّع يحمل المدى الذي أنتجته الطريقة — أما المقاس فلا مدى له، لأن القياس لا مدى له. والتوقع مُركَّب على التاريخ المقاس لدى هذه المنصة ويسمّي الطريقة المستخدمة؛ وهو ليس وعداً، ولا يُكتب منه شيء إلى أودو كرقم.',
            ),
            new ReportDefinition(
                id: 'cash_flow_forecast',
                category: 'intelligence',
                label: 'Cash flow forecast',
                labelAr: 'توقع التدفق النقدي',
                description: 'What is expected in, what is expected out, and the balance each period ends on.',
                descriptionAr: 'ما يُتوقع دخوله، وما يُتوقع خروجه، والرصيد الذي تنتهي به كل فترة.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'cash_flow_forecast',
                permission: Permissions::FINANCE_VIEW,
                // No second key, unlike the two projections above, and deliberately so.
                // §35's statement is not an extrapolation: it walks today's cash balance
                // through what is already owed in and due out, and the engine withholds
                // each component — bank, receivables, payables — on its own key, stopping
                // the balance chain where something is missing rather than treating it as
                // nought. `/cash-flow` is on `finance.view` for that reason, with the
                // reasoning written out beside the route, and this agrees with it.
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('bucket', 'Period', 'الفترة'),
                    ReportColumn::money('opening', 'Opening', 'رصيد الافتتاح', currencyFrom: 'currency'),
                    ReportColumn::money('inflow', 'Expected in', 'المتوقع داخلاً', currencyFrom: 'currency'),
                    ReportColumn::money('outflow', 'Expected out', 'المتوقع خارجاً', currencyFrom: 'currency'),
                    ReportColumn::money('closing', 'Closing', 'رصيد الإقفال', currencyFrom: 'currency'),
                    ReportColumn::money('closing_with_assumptions', 'Closing with assumptions', 'الإقفال مع الافتراضات', currencyFrom: 'currency'),
                ],
                requires: ['receivables'],
                sort: null,
                direction: 'asc',
                methodology: 'Open items on the dates they are expected to settle, from the payment behaviour this platform has measured, plus recurring costs read from the ledger. The last column adds the assumptions somebody entered by hand; the one before it does not, so a reader can see which part of the balance rests on a measurement and which on somebody\'s word. A figure that could not be computed leaves the chain broken from that bucket onward rather than carrying a balance that is quietly wrong.',
                methodologyAr: 'البنود المفتوحة على التواريخ المتوقع سدادها فيها، من سلوك السداد الذي قاسته هذه المنصة، إضافةً إلى التكاليف المتكررة المقروءة من الدفاتر. والعمود الأخير يضيف الافتراضات التي أدخلها شخص يدوياً؛ أما الذي قبله فلا، ليرى القارئ أي جزء من الرصيد يستند إلى قياس وأيّه إلى قول شخص. والرقم الذي تعذّر حسابه يترك السلسلة مقطوعة من تلك الفترة فصاعداً بدل أن يحمل رصيداً خاطئاً بصمت.',
            ),
            new ReportDefinition(
                id: 'scenario_comparison',
                category: 'intelligence',
                label: 'Scenario comparison',
                labelAr: 'مقارنة السيناريوهات',
                description: 'Your saved what-if scenarios side by side: the baseline figure, the simulated one, and the difference.',
                descriptionAr: 'سيناريوهات «ماذا لو» المحفوظة جنباً إلى جنب: الرقم الأساسي، والمحاكى، والفرق بينهما.',
                kind: ReportDefinition::KIND_RECORDS,
                source: 'scenario_comparison',
                permission: Permissions::FINANCE_VIEW,
                // As above, for what-if: the figures are financial and the act of supposing
                // a different price or volume is §27's simulation key, which the nine
                // `/analytics/what-if*` routes already require.
                alsoRequires: Permissions::FINANCE_VIEW_SIMULATIONS,
                filters: ['period', 'companies', 'currency'],
                columns: [
                    ReportColumn::text('scenario', 'Scenario', 'السيناريو'),
                    ReportColumn::localisedText('figure', 'Figure', 'الرقم'),
                    ReportColumn::money('baseline', 'Baseline', 'الأساس', currencyFrom: 'currency'),
                    ReportColumn::money('simulated', 'Simulated', 'المحاكى', currencyFrom: 'currency'),
                    ReportColumn::money('impact', 'Difference', 'الفرق', currencyFrom: 'currency'),
                ],
                requires: [],
                sort: null,
                direction: 'asc',
                methodology: 'Every figure in the simulated and difference columns is simulated: it is what the assumptions imply, not anything that happened. The baseline beside it is the measured figure the finance screen shows for the same period, so the difference is between a measurement and a supposition rather than between two suppositions. Only scenarios you saved or that were shared with you are compared.',
                methodologyAr: 'كل رقم في عمودَي المحاكى والفرق محاكى: فهو ما تستلزمه الافتراضات لا ما حدث فعلاً. والأساس بجانبه هو الرقم المقاس الذي تعرضه شاشة المالية للفترة نفسها، فيكون الفرق بين قياس وافتراض لا بين افتراضين. ولا تُقارَن إلا السيناريوهات التي حفظتها أو التي شورِكت معك.',
            ),
        ];

        $keyed = [];

        foreach ($reports as $report) {
            $keyed[$report->id] = $report;
        }

        return $keyed;
    }
}
