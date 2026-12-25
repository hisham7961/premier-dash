<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Forecast\ForecastMethod;

/**
 * The words behind Odoo's codes.
 *
 * A record report carries codes — `sale`, `to invoice`, `out_refund`, `partial` — because
 * that is what the mirror holds and what the apps translate. A file has no app to translate
 * it, so an exported register that says "partial" where the screen says "مدفوعة جزئياً" is
 * not the view it claims to be. These are those words, in both languages, for the
 * enumerations the declared reports actually expose.
 *
 * A code with no entry here is written out as itself. Blanking an unknown status would be
 * worse than printing a code: the reader would think the field was empty.
 */
final class StatusLabels
{
    public const ORDER_STATE = 'order_state';

    public const INVOICE_STATUS = 'invoice_status';

    public const DOCUMENT_TYPE = 'document_type';

    public const PAYMENT_STATE = 'payment_state';

    public const PAYMENT_STATUS = 'payment_status';

    public const PAYMENT_KIND = 'payment_kind';

    public const SHIPMENT_STATE = 'shipment_state';

    public const SHIPMENT_KIND = 'shipment_kind';

    public const RECEIPT_STATUS = 'receipt_status';

    public const PURCHASE_STATE = 'purchase_state';

    public const PRODUCT_TYPE = 'product_type';

    public const TAX_DIRECTION = 'tax_direction';

    public const TAX_CLASSIFICATION = 'tax_classification';

    public const EXPENSE_CATEGORY = 'expense_category';

    public const REVENUE_CATEGORY = 'revenue_category';

    /**
     * Why a tax line shows no rate. A rate it does have is the number itself, which passes
     * through this vocabulary untranslated because a percentage is already in both languages.
     */
    public const TAX_RATE = 'tax_rate';

    public const LINE_TAX_STATE = 'line_tax_state';

    public const REVIEW_SEVERITY = 'review_severity';

    /** §31's verdict on one measured figure, as `FinancialReconciler::STATUSES` writes it. */
    public const RECONCILIATION_STATUS = 'reconciliation_status';

    /** §30's verdict on one mirrored model, as `CompletenessVerifier::classify()` writes it. */
    public const COMPLETENESS_STATUS = 'completeness_status';

    /** What became of one benchmark case, as `AiBenchmarkCase` writes it. */
    public const BENCHMARK_CASE_STATE = 'benchmark_case_state';

    /** How serious a data-quality finding is, as `Finding::SEVERITIES` writes it. */
    public const QUALITY_SEVERITY = 'quality_severity';

    /** Odoo's own subscription stage, as `SubscriptionState::ALL` writes it. */
    public const SUBSCRIPTION_STATE = 'subscription_state';

    /** Whether a figure in a report of figures was answerable at all. */
    public const FIGURE_STATE = 'figure_state';

    /** The named amounts of §17's recurring-revenue bridge, which must add up. */
    public const BRIDGE_FIGURE = 'bridge_figure';

    /** Whether a cohort month was actually observed, or falls before observation began. */
    public const COHORT_STATE = 'cohort_state';

    /** Whether a point in an outlook was measured or projected. */
    public const FORECAST_BASIS = 'forecast_basis';

    /** Which method a projection chose, as `ForecastEngine` names them. */
    public const FORECAST_METHOD = 'forecast_method';

    /** How certain a data-quality finding is, as `Finding` writes it. */
    public const QUALITY_CERTAINTY = 'quality_certainty';

    /** Where a budget stands against its plan, as `BudgetProgress::status()` writes it. */
    public const BUDGET_STATUS = 'budget_status';

    /** Whether a legal duty is met, as a legal obligation's own vocabulary writes it. */
    public const COMPLIANCE_STATUS = 'compliance_status';

    /** @return array<string, array<string, array{en: string, ar: string}>> */
    public static function sets(): array
    {
        return [
            self::COMPLIANCE_STATUS => [
                'compliant' => ['en' => 'Compliant', 'ar' => 'ملتزم'],
                'pending' => ['en' => 'Pending', 'ar' => 'لم يُستوفَ بعد'],
                'at_risk' => ['en' => 'At risk', 'ar' => 'معرّض للمخالفة'],
                'non_compliant' => ['en' => 'Non-compliant', 'ar' => 'مخالف'],
                'unknown' => ['en' => 'Unknown', 'ar' => 'غير معروف'],
                'not_applicable' => ['en' => 'Not applicable', 'ar' => 'لا ينطبق'],
                'under_review' => ['en' => 'Under review', 'ar' => 'قيد المراجعة'],
            ],
            self::ORDER_STATE => [
                'draft' => ['en' => 'Quotation', 'ar' => 'عرض سعر'],
                'sent' => ['en' => 'Quotation sent', 'ar' => 'عرض سعر مُرسل'],
                'sale' => ['en' => 'Confirmed', 'ar' => 'مؤكد'],
                'done' => ['en' => 'Locked', 'ar' => 'مقفل'],
                'cancel' => ['en' => 'Cancelled', 'ar' => 'ملغى'],
            ],
            self::INVOICE_STATUS => [
                'upselling' => ['en' => 'Upselling opportunity', 'ar' => 'فرصة بيع إضافي'],
                'invoiced' => ['en' => 'Fully invoiced', 'ar' => 'مفوتر بالكامل'],
                'to invoice' => ['en' => 'To invoice', 'ar' => 'بانتظار الفوترة'],
                'no' => ['en' => 'Nothing to invoice', 'ar' => 'لا شيء للفوترة'],
            ],
            self::DOCUMENT_TYPE => [
                'invoice' => ['en' => 'Invoice', 'ar' => 'فاتورة'],
                'credit_note' => ['en' => 'Credit note', 'ar' => 'إشعار دائن'],
                // Odoo's third document type on each side. A receipt used to fall through to
                // "Invoice", which told a counter business that a row it could not have raised
                // as an invoice was one.
                'receipt' => ['en' => 'Receipt', 'ar' => 'إيصال'],
                'out_invoice' => ['en' => 'Invoice', 'ar' => 'فاتورة'],
                'out_refund' => ['en' => 'Credit note', 'ar' => 'إشعار دائن'],
            ],
            self::PAYMENT_STATE => [
                'not_paid' => ['en' => 'Not paid', 'ar' => 'غير مدفوعة'],
                'in_payment' => ['en' => 'In payment', 'ar' => 'قيد السداد'],
                'partial' => ['en' => 'Partially paid', 'ar' => 'مدفوعة جزئياً'],
                'paid' => ['en' => 'Paid', 'ar' => 'مدفوعة'],
                'reversed' => ['en' => 'Reversed', 'ar' => 'معكوسة'],
                'invoicing_legacy' => ['en' => 'Legacy invoicing', 'ar' => 'فوترة قديمة'],
                'blocked' => ['en' => 'Blocked', 'ar' => 'محجوبة'],
            ],
            self::PAYMENT_STATUS => [
                'draft' => ['en' => 'Draft', 'ar' => 'مسودة'],
                'in_process' => ['en' => 'In process', 'ar' => 'قيد المعالجة'],
                'paid' => ['en' => 'Paid', 'ar' => 'مدفوعة'],
                'reconciled' => ['en' => 'Matched', 'ar' => 'مطابَقة'],
                'posted' => ['en' => 'Posted', 'ar' => 'مرحّلة'],
                'cancel' => ['en' => 'Cancelled', 'ar' => 'ملغاة'],
                'rejected' => ['en' => 'Rejected', 'ar' => 'مرفوضة'],
            ],
            self::PAYMENT_KIND => [
                'inbound' => ['en' => 'Received', 'ar' => 'مقبوضة'],
                'outbound' => ['en' => 'Paid out', 'ar' => 'مدفوعة'],
            ],
            self::SHIPMENT_STATE => [
                'draft' => ['en' => 'Draft', 'ar' => 'مسودة'],
                'waiting' => ['en' => 'Waiting', 'ar' => 'بانتظار'],
                'confirmed' => ['en' => 'Confirmed', 'ar' => 'مؤكد'],
                'assigned' => ['en' => 'Ready', 'ar' => 'جاهز'],
                'done' => ['en' => 'Done', 'ar' => 'مُنجز'],
                'cancel' => ['en' => 'Cancelled', 'ar' => 'ملغى'],
            ],
            self::SHIPMENT_KIND => [
                'incoming' => ['en' => 'Receipt', 'ar' => 'استلام'],
                'outgoing' => ['en' => 'Delivery', 'ar' => 'تسليم'],
                'internal' => ['en' => 'Internal transfer', 'ar' => 'تحويل داخلي'],
                'mrp_operation' => ['en' => 'Manufacturing', 'ar' => 'تصنيع'],
            ],
            self::RECEIPT_STATUS => [
                'pending' => ['en' => 'Nothing received', 'ar' => 'لم يُستلم شيء'],
                'partial' => ['en' => 'Partially received', 'ar' => 'مستلم جزئياً'],
                'full' => ['en' => 'Fully received', 'ar' => 'مستلم بالكامل'],
            ],
            self::PURCHASE_STATE => [
                'draft' => ['en' => 'Request for quotation', 'ar' => 'طلب عرض سعر'],
                'sent' => ['en' => 'Quotation sent', 'ar' => 'عرض سعر مُرسل'],
                'to approve' => ['en' => 'To approve', 'ar' => 'بانتظار الاعتماد'],
                'purchase' => ['en' => 'Purchase order', 'ar' => 'طلب شراء'],
                'done' => ['en' => 'Locked', 'ar' => 'مقفل'],
                'cancel' => ['en' => 'Cancelled', 'ar' => 'ملغى'],
            ],
            self::TAX_DIRECTION => [
                'collected' => ['en' => 'Collected from customers', 'ar' => 'محصَّلة من العملاء'],
                'paid' => ['en' => 'Paid to suppliers', 'ar' => 'مدفوعة للموردين'],
            ],
            self::TAX_CLASSIFICATION => [
                'rated' => ['en' => 'Charged at a rate', 'ar' => 'محتسبة بنسبة'],
                'zero_or_exempt' => ['en' => 'Recorded at zero', 'ar' => 'مسجَّلة بصفر'],
                'fixed' => ['en' => 'Fixed amount', 'ar' => 'مبلغ ثابت'],
                'group' => ['en' => 'Group of taxes', 'ar' => 'مجموعة ضرائب'],
                'unknown' => ['en' => 'Not described to this mirror', 'ar' => 'غير موصوفة لهذه النسخة'],
            ],
            self::EXPENSE_CATEGORY => [
                // From `ExpenseCategory::catalogue()`, which is the single definition. Repeated
                // here because an export has no app to translate a key, and a register that says
                // `selling_and_marketing` where the screen says "مصروفات بيع وتسويق" is not the
                // view it claims to be. `ExpenseCategoryLabelTest` holds the two in step.
                'operating' => ['en' => 'Operating expenses', 'ar' => 'مصروفات تشغيلية'],
                'administrative' => ['en' => 'Administrative expenses', 'ar' => 'مصروفات إدارية'],
                'legal_and_compliance' => ['en' => 'Legal and compliance costs', 'ar' => 'التكاليف القانونية وتكاليف الامتثال'],
                'selling_and_marketing' => ['en' => 'Selling and marketing', 'ar' => 'مصروفات بيع وتسويق'],
                'payroll' => ['en' => 'Payroll', 'ar' => 'الرواتب والأجور'],
                'hosting_and_software' => ['en' => 'Hosting and software', 'ar' => 'الاستضافة والبرمجيات'],
                'rent' => ['en' => 'Rent', 'ar' => 'الإيجارات'],
                'logistics' => ['en' => 'Logistics', 'ar' => 'الشحن والنقل'],
                'utilities' => ['en' => 'Utilities', 'ar' => 'المرافق'],
                'financial' => ['en' => 'Financial expenses', 'ar' => 'مصروفات تمويلية'],
                'direct_costs' => ['en' => 'Direct costs', 'ar' => 'التكاليف المباشرة'],
                'depreciation' => ['en' => 'Depreciation', 'ar' => 'الإهلاك'],
                'other' => ['en' => 'Other expenses', 'ar' => 'مصروفات أخرى'],
            ],
            self::REVENUE_CATEGORY => [
                // From `RevenueCategory::catalogue()`, repeated here for the reason the expense set
                // above gives: an export has no app to translate a key, and a register that says
                // `shipping_and_handling` where the screen says "إيرادات شحن ومناولة" is not the
                // view it claims to be. `RevenueCategoryLabelTest` holds the two in step.
                'product_sales' => ['en' => 'Product sales', 'ar' => 'مبيعات بضائع'],
                'service_revenue' => ['en' => 'Service revenue', 'ar' => 'إيرادات خدمات'],
                'subscription_revenue' => ['en' => 'Subscription revenue', 'ar' => 'إيرادات اشتراكات'],
                'rental_income' => ['en' => 'Rental income', 'ar' => 'إيرادات إيجار'],
                'commission' => ['en' => 'Commission', 'ar' => 'عمولات'],
                'shipping_and_handling' => ['en' => 'Shipping and handling', 'ar' => 'إيرادات شحن ومناولة'],
                'other_operating_income' => ['en' => 'Other operating income', 'ar' => 'إيرادات تشغيلية أخرى'],
                'financial_income' => ['en' => 'Financial income', 'ar' => 'إيرادات تمويلية'],
                'other_income' => ['en' => 'Other income', 'ar' => 'إيرادات غير تشغيلية'],
                'other' => ['en' => 'Unclassified revenue', 'ar' => 'إيرادات غير مصنَّفة'],
            ],
            self::TAX_RATE => [
                'fixed' => ['en' => 'A fixed amount, not a rate', 'ar' => 'مبلغ ثابت لا نسبة'],
                'group' => ['en' => 'A group of other taxes', 'ar' => 'مجموعة ضرائب أخرى'],
                'not_recorded' => ['en' => 'No rate recorded', 'ar' => 'لا نسبة مسجَّلة'],
            ],
            self::LINE_TAX_STATE => [
                'none' => ['en' => 'None recorded', 'ar' => 'لا ضريبة مسجَّلة'],
                'unread' => ['en' => 'Not read by this mirror', 'ar' => 'لم تقرأها هذه النسخة'],
                'kind_unknown' => ['en' => 'May be a cost and not a sale', 'ar' => 'قد يكون تكلفة لا بيعاً'],
            ],
            self::REVIEW_SEVERITY => [
                'high' => ['en' => 'Needs a decision', 'ar' => 'تحتاج قراراً'],
                'medium' => ['en' => 'Worth checking', 'ar' => 'تستحق المراجعة'],
                'low' => ['en' => 'For information', 'ar' => 'للعلم'],
            ],
            self::PRODUCT_TYPE => [
                'consu' => ['en' => 'Goods', 'ar' => 'سلعة'],
                'service' => ['en' => 'Service', 'ar' => 'خدمة'],
                'combo' => ['en' => 'Combo', 'ar' => 'حزمة'],
                'product' => ['en' => 'Storable product', 'ar' => 'منتج قابل للتخزين'],
            ],

            /*
             * The four ways a comparison can fail to be a disagreement, kept apart from the one
             * way it can be one. "Could not be read" is not "differs", and a reader who is shown
             * both under one word is being told the books disagree when nobody has checked.
             */
            self::RECONCILIATION_STATUS => [
                'agrees' => ['en' => 'Agrees', 'ar' => 'مطابق'],
                'differs' => ['en' => 'Differs', 'ar' => 'مختلف'],
                'source_unavailable' => ['en' => 'Odoo could not be read', 'ar' => 'تعذّرت قراءة أودو'],
                'access_restricted' => ['en' => 'Odoo refused the read', 'ar' => 'رفض أودو القراءة'],
                'unverifiable' => ['en' => 'Not verifiable', 'ar' => 'غير قابل للتحقق'],
                'not_attempted' => ['en' => 'Not attempted', 'ar' => 'لم يُحاول'],
            ],

            self::COMPLETENESS_STATUS => [
                'complete' => ['en' => 'Complete', 'ar' => 'مكتمل'],
                'incomplete' => ['en' => 'Rows missing', 'ar' => 'صفوف ناقصة'],
                'incremental_only' => ['en' => 'Only partly imported', 'ar' => 'مستورد جزئياً'],
                'diverged' => ['en' => 'Holds rows Odoo does not', 'ar' => 'يحوي صفوفاً ليست في أودو'],
                'failed' => ['en' => 'Last check failed', 'ar' => 'فشل آخر فحص'],
                'in_progress' => ['en' => 'Checking', 'ar' => 'قيد الفحص'],
                'unavailable' => ['en' => 'Model not readable', 'ar' => 'النموذج غير مقروء'],
                'access_restricted' => ['en' => 'Odoo refused the read', 'ar' => 'رفض أودو القراءة'],
                'unverifiable' => ['en' => 'Not verifiable', 'ar' => 'غير قابل للتحقق'],
            ],

            self::BENCHMARK_CASE_STATE => [
                'queued' => ['en' => 'Queued', 'ar' => 'في الانتظار'],
                'passed' => ['en' => 'Passed', 'ar' => 'ناجح'],
                'failed' => ['en' => 'Failed', 'ar' => 'فاشل'],
                'errored' => ['en' => 'Errored', 'ar' => 'خطأ'],
                'skipped' => ['en' => 'Skipped', 'ar' => 'متخطّى'],
            ],

            /*
             * A figure that could not be answered says so where its value would be. The word
             * matters more here than anywhere else in this file: a report of figures whose
             * cells are empty reads as a report of noughts.
             */
            self::FIGURE_STATE => [
                'ok' => ['en' => 'Measured', 'ar' => 'مقاس'],
                'estimated' => ['en' => 'Estimate', 'ar' => 'تقدير'],
                'partial' => ['en' => 'Partly measured', 'ar' => 'مقاس جزئياً'],
                'unavailable' => ['en' => 'Not available', 'ar' => 'غير متوفر'],
            ],

            self::BRIDGE_FIGURE => [
                'opening' => ['en' => 'Recurring revenue at the start', 'ar' => 'الإيراد المتكرر في البداية'],
                'new' => ['en' => 'Added by new subscriptions', 'ar' => 'المضاف من اشتراكات جديدة'],
                'expansion' => ['en' => 'Added by existing subscriptions', 'ar' => 'المضاف من اشتراكات قائمة'],
                'contraction' => ['en' => 'Lost to smaller subscriptions', 'ar' => 'المفقود بتقليص اشتراكات'],
                'churned' => ['en' => 'Lost to ended subscriptions', 'ar' => 'المفقود بانتهاء اشتراكات'],
                'closing' => ['en' => 'Recurring revenue at the end', 'ar' => 'الإيراد المتكرر في النهاية'],
                'gross_revenue_retention' => ['en' => 'Gross revenue retention', 'ar' => 'الاحتفاظ الإجمالي بالإيراد'],
                'net_revenue_retention' => ['en' => 'Net revenue retention', 'ar' => 'الاحتفاظ الصافي بالإيراد'],
                'revenue_churn' => ['en' => 'Revenue churn', 'ar' => 'تسرّب الإيراد'],
                'customer_churn' => ['en' => 'Customer churn', 'ar' => 'تسرّب العملاء'],
            ],

            self::COHORT_STATE => [
                'observed' => ['en' => 'Observed', 'ar' => 'مرصود'],
                'unobserved' => ['en' => 'Before observation began', 'ar' => 'قبل بدء الرصد'],
            ],

            self::FORECAST_BASIS => [
                'measured' => ['en' => 'Measured', 'ar' => 'مقاس'],
                'estimated' => ['en' => 'Estimate', 'ar' => 'تقدير'],
                'projected' => ['en' => 'Projected', 'ar' => 'متوقَّع'],
            ],

            /*
             * Read from ForecastMethod, for the same reason the subscription stages are: the
             * forecast screen already names these methods, and a report that renamed them
             * would be describing a different method to the same owner.
             */
            self::FORECAST_METHOD => array_combine(
                ForecastMethod::ALL,
                array_map(
                    static fn (string $method): array => ForecastMethod::label($method),
                    ForecastMethod::ALL,
                ),
            ),

            self::QUALITY_CERTAINTY => [
                'confirmed' => ['en' => 'Confirmed', 'ar' => 'مؤكَّد'],
                'warning' => ['en' => 'Worth a look', 'ar' => 'يستحق النظر'],
                'unknown' => ['en' => 'Could not be checked', 'ar' => 'تعذّر فحصه'],
            ],

            self::BUDGET_STATUS => [
                'met' => ['en' => 'Met', 'ar' => 'مُحقَّقة'],
                'on_track' => ['en' => 'On track', 'ar' => 'على المسار'],
                'at_risk' => ['en' => 'At risk', 'ar' => 'في خطر'],
                'over' => ['en' => 'Over budget', 'ar' => 'تجاوزت الميزانية'],
                'unknown' => ['en' => 'Not known', 'ar' => 'غير معروف'],
            ],

            self::QUALITY_SEVERITY => [
                'critical' => ['en' => 'Critical', 'ar' => 'حرج'],
                'high' => ['en' => 'Needs a decision', 'ar' => 'يحتاج قراراً'],
                'medium' => ['en' => 'Worth checking', 'ar' => 'يستحق المراجعة'],
                'low' => ['en' => 'For information', 'ar' => 'للعلم'],
                'none' => ['en' => 'Healthy', 'ar' => 'سليم'],
            ],

            /*
             * Read from SubscriptionState rather than restated. The dimension registry already
             * reads its subscription words from there, and a second copy here is a second place
             * for "paused" to mean something slightly different.
             */
            self::SUBSCRIPTION_STATE => array_combine(
                SubscriptionState::ALL,
                array_map(
                    static fn (string $state): array => [
                        'en' => SubscriptionState::label($state),
                        'ar' => SubscriptionState::labelAr($state),
                    ],
                    SubscriptionState::ALL,
                ),
            ),
        ];
    }

    /** The word for a code, or the code itself when this vocabulary has not met it. */
    public static function label(?string $set, mixed $code, bool $arabic): string
    {
        if ($code === null || $code === '') {
            return '';
        }

        $code = (string) $code;

        if ($set === null) {
            return $code;
        }

        $entry = self::sets()[$set][$code] ?? null;

        return $entry === null ? $code : ($arabic ? $entry['ar'] : $entry['en']);
    }
}
