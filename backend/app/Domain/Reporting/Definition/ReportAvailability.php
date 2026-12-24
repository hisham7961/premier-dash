<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Models\AccountingEntryLine;
use App\Models\AiBenchmarkCase;
use App\Models\Budget;
use App\Models\InventoryBalance;
use App\Models\InventoryLot;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\ReconciliationCheck;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\SyncCompletenessCheck;
use Illuminate\Support\Facades\Cache;

/**
 * Whether a report has anything to work with.
 *
 * The honest failure mode for a report whose source data was never imported is to say so.
 * The dishonest one is to run it, return nothing, and let the reader conclude that their
 * business had no deliveries last quarter. This class is the difference: each requirement is
 * a question about whether a kind of record exists at all in the companies this reader can
 * see, answered once and cached, with a sentence in both languages for when the answer is no.
 *
 * A requirement is about *existence*, never about the reporting period. "No orders in the
 * last 7 days" is a real, correct, empty report. "No orders have ever been synchronised" is
 * a report that cannot be run.
 */
final class ReportAvailability
{
    /** Long enough that a page of eighteen report cards asks once; short enough to notice a sync. */
    private const TTL = 300;

    private const ABOUT_NOBODY = [
        'available' => false,
        'missing' => ['company'],
        'reason' => 'This report is about companies from Odoo, and there is none here that you can open.',
        'reason_ar' => 'هذا التقرير عن شركات من أودو، ولا توجد هنا شركة منها متاحة لك.',
    ];

    /** @var array<string, bool> */
    private array $memo = [];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly LegalReports $legal,
    ) {}

    /**
     * The same question for the days asked about.
     *
     * A report worked out from rules can be answered for one period and not for the next, because a
     * rule can cover the one and not the other. Everything else depends on what has been imported.
     *
     * @return array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}
     */
    public function checkFor(ReportDefinition $report, string $from, string $to): array
    {
        $check = $this->of($report);

        return $check['available'] && $this->legal->answers($report->id)
            ? ($this->legal->unmet($report->id, $from, $to) ?? $check)
            : $check;
    }

    /**
     * Whether there is anything to make it from, whatever days are asked about.
     *
     * A report of the business is about companies from Odoo. Somebody who can open none of them is told
     * so. What no company has was not looked for, and a list of what is wrong with their books would come
     * back empty and read as books with nothing wrong.
     *
     * @return array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}
     */
    public function of(ReportDefinition $report): array
    {
        $isAboutNobody = $this->companies->isEmpty() && ! $this->companies->isUnscoped() && ! $this->legal->answers($report->id);

        return $isAboutNobody ? self::ABOUT_NOBODY : $this->check($report->requires);
    }

    /**
     * @param  list<string>  $requirements
     * @return array{available: bool, missing: list<string>, reason: ?string, reason_ar: ?string}
     */
    public function check(array $requirements): array
    {
        $missing = array_values(array_filter(
            $requirements,
            fn (string $requirement): bool => ! $this->has($requirement),
        ));

        if ($missing === []) {
            return ['available' => true, 'missing' => [], 'reason' => null, 'reason_ar' => null];
        }

        $reasons = self::reasons();

        return [
            'available' => false,
            'missing' => $missing,
            'reason' => implode(' ', array_map(static fn (string $m): string => $reasons[$m]['en'], $missing)),
            'reason_ar' => implode(' ', array_map(static fn (string $m): string => $reasons[$m]['ar'], $missing)),
        ];
    }

    public function has(string $requirement): bool
    {
        return $this->memo[$requirement] ??= Cache::remember(
            $this->key($requirement),
            self::TTL,
            fn (): bool => $this->resolve($requirement),
        );
    }

    /** Scoped to the reader's companies: a report can be available to one owner and not another. */
    private function key(string $requirement): string
    {
        $companies = $this->companies->ids();
        sort($companies);

        // The version too, which moves when a reading brought something: the first
        // payment to arrive should make the payments reports available at once, not a quarter
        // of an hour later.
        return 'premier:reports:availability:v'.KpiCacheVersion::ofCompanies($companies)
            .':'.$requirement.':'.implode(',', $companies);
    }

    private function resolve(string $requirement): bool
    {
        return match ($requirement) {
            'orders' => SalesOrder::query()->whereIn('state', ['sale', 'done'])->exists(),
            'invoices' => Invoice::query()
                ->whereIn('move_type', ['out_invoice', 'out_refund'])
                ->where('state', 'posted')
                ->exists(),
            'payments' => Payment::query()->whereIn('state', Payment::SETTLED_STATES)->exists(),

            // The ageing report reads the ledger, not the invoice documents: a business whose
            // accountant posts journal entries without mirroring every invoice still has
            // receivables to age. Asking for invoices here would have called a report
            // unanswerable while the figures it needs were sitting in the ledger.
            'receivables' => AccountingEntryLine::query()->receivable()->exists(),
            'ledger' => AccountingEntryLine::query()->where('move_state', 'posted')->exists(),
            'purchases' => PurchaseOrder::query()->whereIn('state', ['purchase', 'done'])->exists(),
            'inventory' => InventoryBalance::query()->exists(),
            'shipments' => Shipment::query()->exists(),

            // Not "are there lots", but "does any lot carry a date to expire on". A product
            // tracked by lot without expiry dates cannot produce an expiry report, and a
            // table of lots with an empty date column is not one. A lot Odoo ties to no company
            // counts for whoever has it on a shelf.
            'lot_expiry' => InventoryLot::query()->knownTo($this->companies->ids())->whereNotNull('expiration_date')->exists(),

            // Not "is the company taxable", which is a local setting and a matter of fact
            // about the business, but "did Odoo post any tax at all". A company that is not
            // registered anywhere has no tax lines and its tax reports say so, rather than
            // showing empty tables that look like a synchronisation fault.
            'tax_lines' => InvoiceTax::query()->where('move_state', 'posted')->exists(),
            'supplier_tax' => InvoiceTax::query()
                ->where('move_state', 'posted')
                ->whereIn('move_type', ['in_invoice', 'in_refund', 'in_receipt'])
                ->exists(),

            'brands' => Product::query()->whereNotNull('product_brand_id')->exists(),
            'categories' => Product::query()->whereNotNull('category_odoo_id')->exists(),

            // Odoo leaves the salesperson blank on orders entered by a back office, so a
            // ranking by salesperson is only meaningful where somebody records one.
            'salespeople' => SalesOrder::query()
                ->whereIn('state', ['sale', 'done'])
                ->whereNotNull('salesperson_name')
                ->exists(),

            /*
             * Posted expense lines, narrowed exactly as the expense fact source narrows them —
             * `internal_group = expense` and not a cost-of-sales account, one whose kind is not known
             * among them, because the report has a figure for those. A business whose
             * accountant posts only sales has nothing for an expense report to show, and an
             * empty expense table reads as a company that spent nothing last quarter.
             */
            'expenses' => AccountingEntryLine::query()
                ->where('move_state', 'posted')
                ->expenseBesideCostOfSales()
                ->exists(),

            // Not "does Odoo support subscriptions", which is a question about the installation
            // and is answered on the connection, but "has a subscription been mirrored here".
            'subscriptions' => SalesOrder::query()->where('is_subscription', true)->exists(),

            // The owner's own goals, held only here. No budget, no variance to report.
            'budgets' => Budget::query()->exists(),

            'reconciliation' => ReconciliationCheck::query()
                ->whereIn('company_id', $this->companies->ids())
                ->exists(),

            'completeness' => SyncCompletenessCheck::query()
                ->whereIn('company_id', $this->companies->ids())
                ->exists(),

            // A benchmark is only ever run on the owner's authorisation (§40), so "none yet" is
            // the normal state of a fresh installation rather than a fault.
            'benchmarks' => AiBenchmarkCase::query()->exists(),

            default => throw new \InvalidArgumentException("Unknown availability requirement '{$requirement}'."),
        };
    }

    /**
     * Why each requirement blocks a report, said to the owner rather than to a developer.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function reasons(): array
    {
        return [
            'orders' => [
                'en' => 'No confirmed sales orders have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي طلبات بيع مؤكدة بعد.',
            ],
            'ledger' => [
                'en' => 'No posted journal entries have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي قيود يومية مرحَّلة بعد.',
            ],
            'receivables' => [
                'en' => 'No receivable ledger lines have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي بنود ذمم مدينة بعد.',
            ],
            'invoices' => [
                'en' => 'No posted customer invoices have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي فواتير عملاء مرحَّلة بعد.',
            ],
            'payments' => [
                'en' => 'No settled payments have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي دفعات مسوّاة بعد.',
            ],
            'purchases' => [
                'en' => 'No confirmed purchase orders have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي طلبات شراء مؤكدة بعد.',
            ],
            'inventory' => [
                'en' => 'No stock positions have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي أرصدة مخزون بعد.',
            ],
            'shipments' => [
                'en' => 'No deliveries or receipts have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي تسليمات أو استلامات بعد.',
            ],
            'lot_expiry' => [
                'en' => 'No batch carries an expiry date, so there is nothing to age.',
                'ar' => 'لا توجد دفعة تحمل تاريخ انتهاء صلاحية، فلا شيء يمكن تتبّع أعماره.',
            ],
            'tax_lines' => [
                'en' => 'Odoo has posted no tax on any synchronised document, so there is no tax to report.',
                'ar' => 'لم يُرحِّل أودو أي ضريبة على أي مستند متزامن، فلا توجد ضريبة لعرضها.',
            ],
            'supplier_tax' => [
                'en' => 'No supplier bill carries tax, so there is no input tax to report.',
                'ar' => 'لا توجد فاتورة مورّد تحمل ضريبة، فلا توجد ضريبة مدخلات لعرضها.',
            ],
            'brands' => [
                'en' => 'No product is assigned to a brand. Assign brands under Products to use this report.',
                'ar' => 'لا يوجد منتج مرتبط بعلامة تجارية. اربط العلامات من شاشة المنتجات لاستخدام هذا التقرير.',
            ],
            'categories' => [
                'en' => 'No product carries an Odoo category.',
                'ar' => 'لا يوجد منتج يحمل تصنيفاً من أودو.',
            ],
            'salespeople' => [
                'en' => 'No order records a salesperson, so there is nobody to rank.',
                'ar' => 'لا يوجد طلب يسجّل مندوب مبيعات، فلا يوجد من يمكن ترتيبه.',
            ],

            'expenses' => [
                'en' => 'No posted expense entries have been synchronised yet.',
                'ar' => 'لم تتم مزامنة أي قيود مصروفات مرحَّلة بعد.',
            ],
            'subscriptions' => [
                'en' => 'No subscriptions have been mirrored from Odoo yet. Check the connection page for whether this database records them at all.',
                'ar' => 'لم تُنسخ أي اشتراكات من أودو بعد. راجع صفحة الاتصال لمعرفة ما إذا كانت قاعدة البيانات تسجّلها أصلاً.',
            ],
            'budgets' => [
                'en' => 'No budget has been set, so there is nothing to compare actuals against.',
                'ar' => 'لم تُحدَّد أي ميزانية، فلا يوجد ما تُقارَن به الأرقام الفعلية.',
            ],
            'reconciliation' => [
                'en' => 'No reconciliation has been run against Odoo for these companies yet.',
                'ar' => 'لم تُجرَ أي مطابقة مع أودو لهذه الشركات بعد.',
            ],
            'completeness' => [
                'en' => 'No completeness check has been run for these companies yet.',
                'ar' => 'لم يُجرَ أي فحص اكتمال لهذه الشركات بعد.',
            ],
            'benchmarks' => [
                'en' => 'No model evaluation has been run yet. One is only ever started on your own authorisation.',
                'ar' => 'لم يُجرَ أي تقييم للنماذج بعد. ولا يبدأ أي تقييم إلا بتفويض منك.',
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::reasons());
    }
}
