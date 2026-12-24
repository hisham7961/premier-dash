<?php

declare(strict_types=1);

namespace App\Domain\Analytics;

use App\Domain\Access\Permissions;

/**
 * How each figure is produced, in the owner's words.
 *
 * Served at GET /api/v1/kpis/definitions and shown behind the ⓘ on every card. The point is
 * that the owner can always see which records a number came from, which date it was measured
 * on, and when it refuses to be calculated — without reading the code or asking anyone.
 *
 * Kept in step with docs/KPI_DEFINITIONS.md, which carries the same text in long form.
 */
final class KpiDefinitions
{
    /** A comparison opens with the figure it compares. */
    private const FOLLOWS_THE_FIGURE = 'Follows the figure being compared.';

    /**
     * Every field that carries prose is given twice, in English and in Arabic, because this
     * page is read in whichever language the person signed in with — a half-translated
     * explanation of the numbers is no explanation at all for an Arabic-speaking owner.
     *
     * @return array<string, array{
     *     name: string, name_ar: string, source: string, source_ar: string,
     *     formula: string, formula_ar: string, date_basis: string, date_basis_ar: string,
     *     currency: string, currency_ar: string, unavailable_when: string,
     *     unavailable_when_ar: string, permission: string,
     *     caution: ?string, caution_ar: ?string
     * }>
     */
    public static function all(): array
    {
        return [
            'confirmed_orders' => [
                'name' => 'Confirmed sales orders',
                'name_ar' => 'طلبات البيع المؤكدة',
                'source' => 'Sales orders mirrored from Odoo (sale.order), in state Sale or Done.',
                'source_ar' => 'طلبات البيع المنسوخة من أودو (sale.order) في حالة «مؤكد» أو «منتهٍ».',
                'formula' => 'Sum of each order\'s untaxed amount, converted to your reporting currency at the rate for that order\'s date.',
                'formula_ar' => 'مجموع المبلغ غير الخاضع للضريبة لكل طلب، محوَّلاً إلى عملة التقارير بسعر الصرف في تاريخ الطلب نفسه.',
                'date_basis' => 'Order date.',
                'date_basis_ar' => 'تاريخ الطلب.',
                'currency' => 'Each order is converted from its own currency at the rate for its order date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'يُحوَّل كل طلب من عملته الخاصة بسعر الصرف في تاريخ الطلب. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::SALES_VIEW,
                'caution' => 'This is what customers have committed to buy, not revenue. It is never added to invoiced sales — an order and the invoice raised against it are the same money at two different stages.',
                'caution_ar' => 'هذا ما التزم العملاء بشرائه، وليس إيراداً. ولا يُضاف أبداً إلى المبيعات المفوترة، لأن الطلب والفاتورة الصادرة عنه هما المال نفسه في مرحلتين مختلفتين.',
            ],

            'order_count' => [
                'name' => 'Order count',
                'name_ar' => 'عدد الطلبات',
                'source' => 'Sales orders in state Sale or Done.',
                'source_ar' => 'طلبات البيع في حالة «مؤكد» أو «منتهٍ».',
                'formula' => 'Count of orders.',
                'formula_ar' => 'عدد الطلبات.',
                'date_basis' => 'Order date.',
                'date_basis_ar' => 'تاريخ الطلب.',
                'currency' => 'Not applicable.',
                'currency_ar' => 'لا ينطبق.',
                'unavailable_when' => 'Never — a period with no orders returns zero, which is a true answer.',
                'unavailable_when_ar' => 'لا يتعذَّر أبداً؛ الفترة التي بلا طلبات تُرجع صفراً، وهو جواب صحيح.',
                'permission' => Permissions::SALES_VIEW,
                'caution' => null,
                'caution_ar' => null,
            ],

            'average_order_value' => [
                'name' => 'Average order value',
                'name_ar' => 'متوسط قيمة الطلب',
                'source' => 'Confirmed sales orders.',
                'source_ar' => 'طلبات البيع المؤكدة.',
                'formula' => 'Confirmed order value divided by order count.',
                'formula_ar' => 'قيمة الطلبات المؤكدة مقسومة على عدد الطلبات.',
                'date_basis' => 'Order date.',
                'date_basis_ar' => 'تاريخ الطلب.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'There were no orders. It is shown as not available rather than zero, because zero would read as "our average order is worth nothing".',
                'unavailable_when_ar' => 'لم تكن هناك طلبات. ويظهر «غير متاح» بدلاً من صفر، لأن الصفر يُقرأ وكأن متوسط طلبنا لا يساوي شيئاً.',
                'permission' => Permissions::SALES_VIEW,
                'caution' => null,
                'caution_ar' => null,
            ],

            'net_invoiced_sales' => [
                'name' => 'Net invoiced sales',
                'name_ar' => 'صافي المبيعات المفوترة',
                'source' => 'Posted customer invoices and credit notes (account.move).',
                'source_ar' => 'فواتير العملاء وإشعارات الدائن المرحَّلة (account.move).',
                'formula' => 'Customer invoices less credit notes, excluding tax. Credit notes already carry a negative sign in Odoo, so they subtract themselves.',
                'formula_ar' => 'فواتير العملاء ناقص إشعارات الدائن، دون الضريبة. وإشعارات الدائن تحمل إشارة سالبة في أودو، فتطرح نفسها.',
                'date_basis' => 'Invoice date (the document date), not the accounting date.',
                'date_basis_ar' => 'تاريخ الفاتورة (تاريخ المستند)، لا التاريخ المحاسبي.',
                'currency' => 'Company-currency amounts converted at the rate for the invoice date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'مبالغ بعملة الشركة محوَّلة بسعر الصرف في تاريخ الفاتورة. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'Receipts are excluded, because whether they are revenue depends on how each company configures them.',
                'caution_ar' => 'الإيصالات مستثناة، لأن اعتبارها إيراداً يتوقف على طريقة إعداد كل شركة لها.',
            ],

            'credit_notes' => [
                'name' => 'Credit notes issued',
                'name_ar' => 'إشعارات الدائن الصادرة',
                'source' => 'Posted customer credit notes (account.move, out_refund).',
                'source_ar' => 'إشعارات الدائن المرحَّلة للعملاء (account.move، out_refund).',
                'formula' => 'The value of credit notes raised in the period, stated as a positive figure, on the tax basis the reader has selected — the same basis as net invoiced sales beside it, so the two add back to the period\'s gross invoicing.',
                'formula_ar' => 'قيمة إشعارات الدائن الصادرة في الفترة، معروضة كرقم موجب، على أساس الضريبة الذي اختاره القارئ — وهو نفس أساس صافي المبيعات المفوترة بجانبها، فيجتمعان على إجمالي فوترة الفترة.',
                'date_basis' => 'Invoice date (the document date), not the accounting date.',
                'date_basis_ar' => 'تاريخ الفاتورة (تاريخ المستند)، لا التاريخ المحاسبي.',
                'currency' => 'Company-currency amounts converted at the rate for the invoice date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'مبالغ بعملة الشركة محوَّلة بسعر الصرف في تاريخ الفاتورة. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::FINANCE_VIEW,
                // The one thing a reader must not do with this figure, said where they read it.
                'caution' => 'Already subtracted inside net invoiced sales: credit notes carry a negative sign in Odoo and that figure is a plain sum over invoices and credit notes together. This tile shows them on their own so the size of the returns is visible — subtracting it from net invoiced sales would count them twice.',
                'caution_ar' => 'مطروحة أصلاً داخل صافي المبيعات المفوترة: إشعارات الدائن تحمل إشارة سالبة في أودو، وذلك الرقم مجموع بسيط للفواتير والإشعارات معاً. وتعرضها هذه البطاقة وحدها ليظهر حجم المرتجعات — وطرحها من صافي المبيعات المفوترة يحتسبها مرتين.',
            ],

            'active_customers' => [
                'name' => 'Customers who bought',
                'name_ar' => 'العملاء الذين اشتروا',
                'source' => 'Confirmed sales orders (sale.order).',
                'source_ar' => 'طلبات البيع المؤكَّدة (sale.order).',
                'formula' => 'How many distinct counterparties placed a confirmed order in the period. A counterparty is the commercial parent within one Odoo account, so a hospital\'s four delivery addresses count once and two Odoo accounts sharing a partner id count twice.',
                'formula_ar' => 'عدد الأطراف المختلفة التي قدَّمت طلباً مؤكَّداً في الفترة. والطرف هو الأصل التجاري داخل حساب أودو الواحد، فتُحتسب عناوين التسليم الأربعة لمستشفى واحد مرة واحدة، ويُحتسب حسابا أودو اللذان يتشاركان معرّف شريك مرتين.',
                'date_basis' => 'Order date.',
                'date_basis_ar' => 'تاريخ الطلب.',
                'currency' => 'Not a money figure.',
                'currency_ar' => 'ليس رقماً مالياً.',
                'unavailable_when' => 'The reader may not see customers.',
                'unavailable_when_ar' => 'لا يملك القارئ صلاحية عرض العملاء.',
                'permission' => Permissions::SALES_VIEW_CUSTOMERS,
                'caution' => 'A count of counterparties, not of contacts: one business that orders through three of its branches is one customer here.',
                'caution_ar' => 'عدّ للأطراف لا لجهات الاتصال: فالمنشأة الواحدة التي تطلب عبر ثلاثة فروع عميل واحد هنا.',
            ],

            'ledger_revenue' => [
                'name' => 'Revenue in the ledger',
                'name_ar' => 'الإيراد في دفتر الأستاذ',
                'source' => 'Posted journal lines on income accounts (account.move.line).',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات الإيراد (account.move.line).',
                'formula' => 'Credits less debits on income accounts.',
                'formula_ar' => 'الدائن ناقص المدين على حسابات الإيراد.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Company currency, converted at the rate for the accounting date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في التاريخ المحاسبي. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded, or your chart of accounts does not mark any account as income.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل، أو لا يصنِّف دليل حساباتكم أي حساب على أنه إيراد.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'This is the figure that ties to your trial balance. It can differ from net invoiced sales when revenue is posted by something other than a customer invoice, which is why both are shown.',
                'caution_ar' => 'هذا هو الرقم الذي يطابق ميزان المراجعة لديكم. وقد يختلف عن صافي المبيعات المفوترة حين يُرحَّل الإيراد بغير فاتورة عميل، ولهذا يُعرض الرقمان معاً.',
            ],

            'cost_of_sales' => [
                'name' => 'Cost of sales (books)',
                'name_ar' => 'تكلفة المبيعات (حسب الدفاتر)',
                'source' => 'Posted journal lines on cost-of-revenue accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات تكلفة الإيراد.',
                'formula' => 'Debits less credits on cost-of-revenue accounts.',
                'formula_ar' => 'المدين ناقص الدائن على حسابات تكلفة الإيراد.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Company currency, converted at the rate for the accounting date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في التاريخ المحاسبي. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No cost-of-revenue entries were posted. The platform does not substitute an estimate for a recorded cost.',
                'unavailable_when_ar' => 'لم تُرحَّل أي قيود لتكلفة الإيراد. والمنصة لا تضع تقديراً مكان تكلفة مسجَّلة.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
                'caution_ar' => null,
            ],

            'gross_profit' => [
                'name' => 'Gross profit (books)',
                'name_ar' => 'إجمالي الربح (حسب الدفاتر)',
                'source' => 'Ledger revenue and cost of sales.',
                'source_ar' => 'الإيراد في دفتر الأستاذ وتكلفة المبيعات.',
                'formula' => 'Revenue in the ledger less cost of sales.',
                'formula_ar' => 'الإيراد في دفتر الأستاذ ناقص تكلفة المبيعات.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'Either side is unavailable. Profit is never shown with cost treated as zero, because that would read as a 100% margin.',
                'unavailable_when_ar' => 'أحد الطرفين غير متاح. ولا يُعرض الربح أبداً باعتبار التكلفة صفراً، لأن ذلك يُقرأ كهامش ربح مئة بالمئة.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
                'caution_ar' => null,
            ],

            'gross_margin_percent' => [
                'name' => 'Gross margin (books)',
                'name_ar' => 'هامش الربح (حسب الدفاتر)',
                'source' => 'Gross profit and ledger revenue.',
                'source_ar' => 'إجمالي الربح والإيراد في دفتر الأستاذ.',
                'formula' => 'Gross profit divided by revenue, as a percentage.',
                'formula_ar' => 'إجمالي الربح مقسوماً على الإيراد، كنسبة مئوية.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Not applicable.',
                'currency_ar' => 'لا ينطبق.',
                'unavailable_when' => 'There was no revenue in the period. Zero per cent would suggest you sold at cost.',
                'unavailable_when_ar' => 'لم يكن هناك إيراد في الفترة. ونسبة صفر بالمئة توحي بأنكم بعتم بسعر التكلفة.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => null,
                'caution_ar' => null,
            ],

            'operating_expenses' => [
                'name' => 'Operating expenses',
                'name_ar' => 'المصروفات التشغيلية',
                'source' => 'Posted journal lines on expense accounts of a known kind, excluding cost of revenue.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات المصروفات المعروفة الصنف، باستثناء تكلفة الإيراد.',
                'formula' => 'Debits less credits on expense accounts.',
                'formula_ar' => 'المدين ناقص الدائن على حسابات المصروفات.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Company currency, converted at the rate for the accounting date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في التاريخ المحاسبي. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'caution' => 'Cost of sales is not in it, so that nothing is subtracted twice. Nor is an expense whose kind is not known: its amount stands beside this figure, which is an estimate while there is any.',
                'caution_ar' => 'لا تشمل تكلفة المبيعات حتى لا يُطرح شيء مرتين، ولا تشمل مصروفاً غير معروف الصنف: يُذكر مبلغه إلى جانب هذا الرقم، والرقم تقديري ما دام موجوداً.',
            ],

            'unclassified_expenses' => [
                'name' => 'Expenses of a kind not known',
                'name_ar' => 'مصروفات غير معروفة الصنف',
                'source' => 'Posted journal lines on expense accounts whose kind Odoo does not say and nobody here has had approved.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات مصروفات لا يذكر أودو صنفها ولم يُعتمد لها صنف هنا.',
                'formula' => 'Debits less credits on those accounts.',
                'formula_ar' => 'المدين ناقص الدائن على تلك الحسابات.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Company currency, converted at the rate for the accounting date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في التاريخ المحاسبي. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::FINANCE_VIEW_EXPENSES,
                'caution' => 'A known amount of an unknown kind. It is taken off the net profit and is in no figure of a known kind.',
                'caution_ar' => 'مبلغ معروف من صنف غير معروف. وهو مطروح من صافي الربح وليس في أي رقم من صنف معروف.',
            ],

            'operating_profit' => [
                'name' => 'Operating profit (books)',
                'name_ar' => 'الربح التشغيلي (حسب الدفاتر)',
                'source' => 'Gross profit and operating expenses.',
                'source_ar' => 'إجمالي الربح والمصروفات التشغيلية.',
                'formula' => 'Gross profit less operating expenses, each as far as its kind is known.',
                'formula_ar' => 'إجمالي الربح ناقص المصروفات التشغيلية، كل منهما بقدر ما عُرف صنفه.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'Either side is unavailable. Where no cost of sales is posted there is no gross profit to start from, and the net profit is the figure to read.',
                'unavailable_when_ar' => 'أحد الطرفين غير متاح. وحيث لا تُرحَّل تكلفة مبيعات لا يوجد إجمالي ربح يُبدأ منه، ويُقرأ صافي الربح بدلاً منه.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => 'An expense whose kind is not known is not taken off it. How much there is stands beside the figure, which is an estimate while there is any and may be lower by that much.',
                'caution_ar' => 'لا يُطرح منه مصروف غير معروف الصنف. ويُذكر مبلغه إلى جانب الرقم، والرقم تقديري ما دام موجوداً وقد يقل بمقداره.',
            ],

            'net_profit' => [
                'name' => 'Net profit',
                'name_ar' => 'صافي الربح',
                'source' => 'Ledger revenue and every expense, whatever its kind.',
                'source_ar' => 'الإيراد في دفتر الأستاذ وكل مصروف أياً كان صنفه.',
                'formula' => 'Revenue less cost of sales, less operating expenses, less expenses of a kind not known.',
                'formula_ar' => 'الإيراد ناقص تكلفة المبيعات ناقص المصروفات التشغيلية ناقص المصروفات غير معروفة الصنف.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'Any contributing figure is unavailable.',
                'unavailable_when_ar' => 'أي رقم من مكوناته غير متاح.',
                'permission' => Permissions::FINANCE_VIEW_PROFIT,
                'caution' => 'A management figure from your ledger, not a statutory income statement. It does not include tax, depreciation policy or year-end adjustments unless those are already posted.',
                'caution_ar' => 'رقم إداري من دفتر الأستاذ لديكم، وليس قائمة دخل نظامية. ولا يشمل الضريبة أو سياسة الإهلاك أو تسويات نهاية السنة ما لم تكن مرحَّلة أصلاً.',
            ],

            'collections' => [
                'name' => 'Cash collected (books)',
                'name_ar' => 'المبالغ المحصلة (حسب الدفاتر)',
                'source' => 'Posted journal lines on bank and cash accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات البنوك والنقد.',
                'formula' => 'Money received into bank and cash accounts on entries that settle a customer balance.',
                'formula_ar' => 'المبالغ الواردة إلى حسابات البنوك والنقد في القيود التي تسدِّد رصيد عميل.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                'currency' => 'Company currency, converted at the rate for the accounting date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في التاريخ المحاسبي. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded for part of the period.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل لجزء من الفترة.',
                'permission' => Permissions::FINANCE_VIEW,
                'caution' => 'Read from the ledger rather than from payment records, so a receipt entered straight into a bank journal is counted and an unposted payment is not. Only money that reduces what a customer owes is counted: a transfer between your own bank accounts, a loan drawn down and capital you put in are all money arriving in the bank and none of them is a collection. When you read several of your own companies together, a transfer between two of them is found and removed from this figure as well — money leaving one company\'s bank matched by the same amount, in the same currency, on the same accounting date, arriving in another company\'s bank in the same Odoo account. Each company read on its own still counts its own receipt, because on its own books the money did arrive against a balance owed to it. What is matched is the shape of the entries, so a transfer whose two halves differ — a bank charge taken off, two different dates, two currencies — is not found; and nothing else between your companies is eliminated, so a combined reading is still a management report and not a consolidation.',
                'caution_ar' => 'تُقرأ من دفتر الأستاذ لا من سجلات المدفوعات، فيُحتسب الإيصال المقيَّد مباشرة في دفتر البنك، ولا تُحتسب الدفعة غير المرحَّلة. ولا يُحتسب إلا ما يخفّض ما على العميل: فالتحويل بين حساباتكم المصرفية، والقرض المسحوب، ورأس المال الذي تضخّونه، كلها أموال واردة إلى البنك وليس أيٌّ منها تحصيلاً. وعند قراءة عدة شركات من شركاتكم معاً، يُكتشف التحويل بين شركتين منها ويُستبعد من هذا الرقم أيضاً: مبلغ يخرج من بنك شركة ويقابله المبلغ نفسه، بالعملة نفسها، وفي التاريخ المحاسبي نفسه، وارداً إلى بنك شركة أخرى ضمن حساب أودو ذاته. أما الشركة المقروءة وحدها فيبقى إيصالها محتسباً، لأن المال في دفاترها هي قد وصل فعلاً مقابل رصيد مستحق لها. والمطابقة تجري على شكل القيود، فالتحويل الذي يختلف جانباه — باقتطاع رسوم بنكية، أو بتاريخين مختلفين، أو بعملتين — لا يُكتشف؛ ولا يُستبعد سوى ذلك مما يجري بين شركاتكم، فالقراءة المجمَّعة تبقى تقريراً إدارياً لا قوائم مالية موحَّدة.',
            ],

            'receivables' => [
                'name' => 'Owed by customers',
                'name_ar' => 'المستحق على العملاء',
                'source' => 'Posted journal lines on receivable accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات المدينين.',
                // Residual, not balance. The account balance was the earlier implementation and was
                // rejected: a payment posts its own credit line to the same account carrying the
                // payment's date, so summing the balance filed the invoice under how overdue the
                // invoice was and the payment under how overdue the payment was.
                'formula' => 'Each posted receivable line\'s own balance, less whatever had been reconciled against it by the selected date. A line that has been settled contributes nothing; an unapplied credit note keeps its negative residual, which is a real negative receivable.',
                'formula_ar' => 'رصيد كل بند مدين مرحَّل، ناقص ما سُوِّي مقابله حتى التاريخ المحدد. فالبند المسدَّد لا يضيف شيئاً، وإشعار الدائن غير المطبَّق يحتفظ برصيده السالب، وهو ذمة مدينة سالبة حقيقية.',
                'date_basis' => 'Accounting date, up to and including the end of the selected period.',
                'date_basis_ar' => 'التاريخ المحاسبي، حتى نهاية الفترة المحددة وشاملاً لها.',
                'currency' => 'Company currency, converted at the rate for each entry\'s date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في تاريخ كل قيد. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل.',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'caution' => null,
                'caution_ar' => null,
            ],

            'receivables_ageing' => [
                'name' => 'Receivables ageing',
                'name_ar' => 'أعمار الذمم المدينة',
                'source' => 'Posted journal lines on receivable accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات المدينين.',
                'formula' => 'The same residual, split by how many days past the due date each line is. Each bucket is converted on its own, so one missing rate makes that bucket unavailable rather than quietly shrinking the total.',
                'formula_ar' => 'الرصيد المتبقي نفسه، موزَّعاً بحسب عدد الأيام التي تجاوز فيها كل بند تاريخ استحقاقه. وكل شريحة تُحوَّل وحدها، فيجعل سعرُ صرف مفقود تلك الشريحة غير متاحة بدل أن يُنقِص الإجمالي بصمت.',
                'date_basis' => 'Due date where one is recorded, otherwise the accounting date.',
                'date_basis_ar' => 'تاريخ الاستحقاق حيث يكون مسجَّلاً، وإلا فالتاريخ المحاسبي.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'Any bucket cannot be converted — the total is withheld rather than understated.',
                'unavailable_when_ar' => 'تعذَّر تحويل أي شريحة؛ فيُحجب الإجمالي بدلاً من إظهاره ناقصاً.',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'caution' => 'Each bucket is rounded to your currency\'s precision and the total is the sum of those rounded buckets, so the table adds up. That total can differ by a thousandth from the headline receivables figure, which is rounded once from full precision.',
                'caution_ar' => 'تُقرَّب كل شريحة إلى دقة عملتكم ويكون الإجمالي مجموع الشرائح المقرَّبة، فيستقيم الجدول. وقد يختلف هذا الإجمالي بجزء من الألف عن رقم المستحق على العملاء في أعلى الشاشة، لأنه يُقرَّب مرة واحدة من الدقة الكاملة.',
            ],

            'payables' => [
                'name' => 'Owed to suppliers',
                'name_ar' => 'المستحق للموردين',
                'source' => 'Posted journal lines on payable accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات الدائنين.',
                'formula' => 'Each posted payable line\'s own balance, less whatever had been reconciled against it by the selected date, with the sign inverted — a payable is credited when the bill arrives.',
                'formula_ar' => 'رصيد كل بند دائن مرحَّل، ناقص ما سُوِّي مقابله حتى التاريخ المحدد، مع عكس الإشارة؛ فالحساب الدائن يُقيَّد دائناً عند وصول الفاتورة.',
                'date_basis' => 'Accounting date, up to the end of the selected period.',
                'date_basis_ar' => 'التاريخ المحاسبي، حتى نهاية الفترة المحددة.',
                'currency' => 'Company currency, converted at the rate for each entry\'s date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة بسعر الصرف في تاريخ كل قيد. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل.',
                'permission' => Permissions::FINANCE_VIEW_PAYABLES,
                'caution' => null,
                'caution_ar' => null,
            ],

            'cash_position' => [
                'name' => 'Bank and cash balance',
                'name_ar' => 'رصيد البنوك والنقد',
                'source' => 'Posted journal lines on bank and cash accounts.',
                'source_ar' => 'بنود القيود المرحَّلة على حسابات البنوك والنقد.',
                'formula' => 'The balance of those accounts up to the selected date.',
                'formula_ar' => 'رصيد تلك الحسابات حتى التاريخ المحدد.',
                'date_basis' => 'Accounting date.',
                'date_basis_ar' => 'التاريخ المحاسبي.',
                // A balance is what is in the account at one moment, so it is priced once at that
                // moment's rate — which is what the specification has always said. The dictionary
                // used to say "the rate for each entry's date" and the code followed the
                // dictionary, which reported an account that is empty as −500.00.
                'currency' => 'Company currency, converted once at the rate for the selected date. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'عملة الشركة، محوَّلة مرة واحدة بسعر الصرف في التاريخ المحدد. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No exchange rate is recorded.',
                'unavailable_when_ar' => 'لا يوجد سعر صرف مسجَّل.',
                'permission' => Permissions::FINANCE_VIEW_BANK_BALANCES,
                'caution' => 'This is the balance recorded in Odoo, not a bank statement balance. The two differ whenever something is unreconciled.',
                'caution_ar' => 'هذا هو الرصيد المسجَّل في أودو، لا رصيد كشف الحساب البنكي. ويختلف الاثنان كلما بقي شيء دون تسوية.',
            ],

            'stock_value' => [
                'name' => 'Stock value',
                'name_ar' => 'قيمة المخزون',
                'source' => 'Stock quantities mirrored from Odoo, in internal storage locations only.',
                'source_ar' => 'كميات المخزون المنسوخة من أودو، في المواقع الداخلية للتخزين فقط.',
                'formula' => 'The value Odoo records against each quantity on hand.',
                'formula_ar' => 'القيمة التي يسجلها أودو مقابل كل كمية متوفرة.',
                'date_basis' => 'Current position; converted at today\'s rate.',
                'date_basis_ar' => 'الوضع الحالي، محوَّلاً بسعر صرف اليوم.',
                'currency' => 'Converted to your reporting currency.',
                'currency_ar' => 'محوَّلة إلى عملة التقارير.',
                'unavailable_when' => 'Odoo does not report a value — stock valuation needs stock accounting enabled and readable.',
                'unavailable_when_ar' => 'لا يُرجع أودو قيمة؛ فتقييم المخزون يحتاج إلى تفعيل محاسبة المخزون وإتاحتها للقراءة.',
                'permission' => Permissions::INVENTORY_VIEW_VALUATION,
                'caution' => 'Counts only internal storage locations. Stock sitting in a customer or supplier location has already moved and is not yours to count.',
                'caution_ar' => 'تُحتسب المواقع الداخلية للتخزين وحدها. فالمخزون الموجود في موقع عميل أو مورد قد خرج فعلاً وليس لكم أن تحتسبوه.',
            ],

            'estimated_stock_value' => [
                'name' => 'Estimated stock value',
                'name_ar' => 'القيمة التقديرية للمخزون',
                'source' => 'Quantities on hand and each product\'s current cost.',
                'source_ar' => 'الكميات المتوفرة وتكلفة كل منتج الحالية.',
                'formula' => 'Quantity multiplied by the product\'s cost as it stands today.',
                'formula_ar' => 'الكمية مضروبة في تكلفة المنتج كما هي اليوم.',
                'date_basis' => 'Current position.',
                'date_basis_ar' => 'الوضع الحالي.',
                'currency' => 'Converted to your reporting currency.',
                'currency_ar' => 'محوَّلة إلى عملة التقارير.',
                'unavailable_when' => 'No product in stock has a cost recorded against it.',
                'unavailable_when_ar' => 'لا يوجد منتج في المخزون مسجَّلة له تكلفة.',
                'permission' => Permissions::INVENTORY_VIEW_VALUATION,
                'caution' => 'Always marked as an estimate. It uses today\'s cost, not the cost each unit was actually bought at, so it is an indication rather than a valuation. Odoo has no empty cost — a product nobody has costed reads as zero — so those products are left out of the figure and counted beside it rather than valued at nothing.',
                'caution_ar' => 'يُعلَّم دائماً بأنه تقدير. فهو يستخدم تكلفة اليوم لا التكلفة التي اشتُريت بها كل وحدة فعلاً، فهو مؤشر لا تقييم. ولا توجد في أودو تكلفة فارغة؛ فالمنتج الذي لم تُسجَّل له تكلفة تظهر تكلفته صفراً، ولذلك تُستثنى هذه المنتجات من الرقم ويُذكر عددها بجانبه بدلاً من تقييمها بلا شيء.',
            ],

            'new_vs_returning' => [
                'name' => 'New and returning customers',
                'name_ar' => 'العملاء الجدد والعائدون',
                'source' => 'Confirmed sales orders.',
                'source_ar' => 'طلبات البيع المؤكدة.',
                'formula' => 'A customer is new when their first-ever confirmed order falls inside the selected period.',
                'formula_ar' => 'يُعدّ العميل جديداً حين يقع أول طلب مؤكد له على الإطلاق داخل الفترة المحددة.',
                'date_basis' => 'Order date.',
                'date_basis_ar' => 'تاريخ الطلب.',
                'currency' => 'Not applicable.',
                'currency_ar' => 'لا ينطبق.',
                'unavailable_when' => 'Never.',
                'unavailable_when_ar' => 'لا يتعذَّر أبداً.',
                'permission' => Permissions::SALES_VIEW_CUSTOMERS,
                'caution' => 'Counted by parent company, so a hospital\'s several delivery addresses are one customer. "New" means first order ever, not merely absent from the previous period — otherwise a customer returning after a quiet year would be counted as new.',
                'caution_ar' => 'يُحتسب العملاء بالشركة الأم، فتكون عناوين التسليم المتعددة لمستشفى واحد عميلاً واحداً. و«جديد» تعني أول طلب على الإطلاق، لا مجرد الغياب عن الفترة السابقة، وإلا لاحتُسب العميل العائد بعد عام من الانقطاع عميلاً جديداً.',
            ],

            'target_progress' => [
                'name' => 'Target progress',
                'name_ar' => 'التقدم نحو الهدف',
                'source' => 'Targets you set in this platform, and the figure each target was set against.',
                'source_ar' => 'الأهداف التي تحددونها في هذه المنصة، والرقم الذي وُضع كل هدف مقابله.',
                'formula' => 'Achieved divided by target, as a percentage. Pace compares achieved against an even run-rate for the days elapsed.',
                'formula_ar' => 'المحقق مقسوماً على الهدف، كنسبة مئوية. والوتيرة تقارن المحقق بمعدل إنجاز متساوٍ على الأيام المنقضية.',
                'date_basis' => 'The target\'s own period.',
                'date_basis_ar' => 'فترة الهدف نفسها.',
                'currency' => 'Targets are converted to your reporting currency at the rate for the period start. The rate used is the most recent published on or before that date, never more than 31 days old; with none inside that window the figure is withheld rather than converted.',
                'currency_ar' => 'تُحوَّل الأهداف إلى عملة التقارير بسعر الصرف في بداية الفترة. والسعر المستخدم هو أحدث سعر منشور في ذلك التاريخ أو قبله، ولا يتجاوز عمره 31 يوماً؛ وإن لم يوجد سعر داخل هذه النافذة يُحجب الرقم بدلاً من تحويله.',
                'unavailable_when' => 'No target is set for the period.',
                'unavailable_when_ar' => 'لم يُحدَّد هدف للفترة.',
                'permission' => Permissions::TARGETS_VIEW,
                'caution' => 'Targets live only here and are never written to Odoo. Pace is a straight line across the period; real sales are seasonal, so treat it as "where an even month would put me", not a forecast.',
                'caution_ar' => 'الأهداف محفوظة هنا وحدها ولا تُكتب أبداً إلى أودو. والوتيرة خط مستقيم عبر الفترة، بينما المبيعات الحقيقية موسمية، فاقرأوها على أنها «أين يضعني شهر متساوي الإيقاع»، لا على أنها تنبؤ.',
            ],

            'growth' => [
                'name' => 'Change against the previous period',
                'name_ar' => 'التغير مقارنة بالفترة السابقة',
                'source' => 'The same figure, computed again over the comparable earlier period.',
                'source_ar' => 'الرقم نفسه، محسوباً مرة أخرى على الفترة السابقة المماثلة.',
                'formula' => 'Current less previous, and that difference as a percentage of previous.',
                'formula_ar' => 'الحالي ناقص السابق، وذلك الفرق كنسبة مئوية من السابق.',
                'date_basis' => 'The same basis as the figure being compared.',
                'date_basis_ar' => 'الأساس نفسه المعتمد للرقم محل المقارنة.',
                'currency' => 'Reporting currency.',
                'currency_ar' => 'عملة التقارير.',
                'unavailable_when' => 'The previous period was zero. With nothing in either period it reads "no activity"; with activity only now it reads "New". It is never shown as an infinite or 100% increase.',
                'unavailable_when_ar' => 'كانت الفترة السابقة صفراً. فإن لم يكن في الفترتين نشاط يُقرأ «لا نشاط»، وإن كان النشاط في الحالية وحدها يُقرأ «جديد». ولا يُعرض أبداً كزيادة لا نهائية أو بنسبة مئة بالمئة.',
                'permission' => self::FOLLOWS_THE_FIGURE,
                'caution' => 'Calendar periods compare against the same stretch of the previous calendar period — "this month" on the 9th compares against the first 9 days of last month, not against an arbitrary nine-day window.',
                'caution_ar' => 'الفترات التقويمية تُقارن بالمدة نفسها من الفترة التقويمية السابقة، فـ«هذا الشهر» في اليوم التاسع يُقارن بالأيام التسعة الأولى من الشهر الماضي، لا بنافذة تسعة أيام اعتباطية.',
            ],
        ];
    }

    /**
     * What stands where a definition names no permission, beside the names of those that do.
     *
     * @return array<string, array{name: string, name_ar: string}>
     */
    public static function withNoPermissionOfItsOwn(): array
    {
        return [self::FOLLOWS_THE_FIGURE => ['name' => self::FOLLOWS_THE_FIGURE, 'name_ar' => 'تتبع صلاحية الرقم محل المقارنة.']];
    }

    /**
     * Only the definitions the caller is allowed to see, so the help text cannot hint at
     * figures their role hides. A figure of tax takes the permission on amounts of it as well.
     *
     * @param  list<string>  $permissionKeys
     * @return array<string, mixed>
     */
    public static function visibleTo(array $permissionKeys, bool $isOwner = false): array
    {
        return array_filter(
            self::all(),
            static fn (array $definition) => $isOwner
                || $definition['permission'] === self::FOLLOWS_THE_FIGURE
                || array_diff(Permissions::figuresNeed($definition['permission']), $permissionKeys) === [],
        );
    }
}
