<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetPlanner;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\OnTheBudgetsPage;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reporting\BudgetView;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Requests\BudgetPlanRequest;
use App\Http\Requests\BudgetPlanUpdateRequest;
use App\Http\Requests\BudgetRequest;
use App\Http\Requests\BudgetStoreRequest;
use App\Http\Requests\BudgetUpdateRequest;
use App\Http\Support\BesideItsVersion;
use App\Models\Budget;
use App\Models\BudgetPlan;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V3 §37: what each company plans to earn and spend, and how that is going.
 *
 * §37 says "extend existing target management", and this is the extension. `sales_targets` stays as
 * it is: a target is one number one person is measured against, and a budget is a plan laid over a
 * chart of accounts for a year. They share their permissions — `targets.view` to watch and
 * `targets.manage` to set — because they are the same authority over the same kind of local
 * promise, and splitting them would mean a manager allowed to move a sales target but not a
 * marketing budget, which describes no real role.
 *
 * ## Two permissions, not one
 *
 * `targets.view` opens the screen. The measure's own permission opens each budget on it: a budget
 * on operating expenses needs `finance.view_expenses`, one on gross profit needs
 * `finance.view_profit`, and a payroll-category budget needs `finance.view_payroll_expenses` as
 * well. That is §37's "enforce company and sensitive-financial permissions", and it is enforced by
 * removing the rows from the query rather than by hiding a column: a reader without the grant does
 * not learn that the budget exists.
 *
 * Company isolation is structural and not remembered. `Budget` and `BudgetPlan` are
 * `CompanyScoped`, so a budget belonging to a company outside the caller's scope cannot be read,
 * amended or deleted through these routes — route-model binding does not find it.
 *
 * ## Nothing here is accounting, and nothing reaches Odoo
 *
 * Every figure a budget is compared against is read through `QueryEngine`, the same engine and the
 * same metric ids the explorer screen uses, so the actual beside a plan is the figure the rest of
 * the platform publishes. The plan itself is Premier's own record. No accounting entry is created,
 * no Odoo record is written, and the two columns are never added together.
 */
final class BudgetController extends Controller
{
    public function __construct(
        private readonly BudgetProgress $progress,
        private readonly BudgetPlanner $planner,
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * What can be budgeted, on what, and with which members.
     *
     * The measures are filtered to what this reader may see; the scopes and their members are not
     * secret. A form built from this cannot offer a budget the save would then refuse, which is the
     * failure `TargetController::index` already fixed once for currencies.
     */
    public function catalogue(Request $request): JsonResponse
    {
        $companyIds = $this->companies->ids();
        $scopes = [];

        foreach (BudgetScope::catalogue() as $key => $scope) {
            $scopes[] = [
                ...$scope,
                'members' => BudgetScope::isSupported($key)
                    ? BudgetScope::members($key, $companyIds)
                    : [],
            ];
        }

        return response()->json([
            'data' => [
                'measures' => BudgetMeasure::catalogue($request->user()),
                'scopes' => $scopes,
                'period_types' => Budget::PERIOD_TYPES,
                'cadences' => BudgetPlan::CADENCES,
            ],
            'meta' => [
                'note' => 'Budgets are this platform\'s own management plan. Nothing is written to Odoo and no budget figure is an accounting figure.',
                'note_ar' => 'الميزانيات خطة إدارية خاصة بهذه المنصة. لا يُكتب شيء إلى أودو، وليس أي رقم ميزانية رقماً محاسبياً.',
                'max_budgets_per_answer' => BudgetProgress::MAX_BUDGETS,
            ],
        ]);
    }

    /**
     * The budgets covering the period asked for, each measured against what happened.
     *
     * Overlap and not containment: an owner looking at March expects the annual plan that covers
     * March as well as March's own row.
     */
    public function index(BudgetRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $budgets = $this->budgetsFor($request);
        $answer = $this->progress->measure($budgets, $context, $request->user());

        return response()->json([
            'data' => BesideItsVersion::of($answer['groups']),
            'meta' => [
                'range' => [
                    'start' => $context->range->start->toDateString(),
                    'end' => $context->range->end->toDateString(),
                    'preset' => $context->range->preset,
                ],
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'companies' => $context->companyIds,
                'budgets' => count($budgets),
                'warnings' => $answer['warnings'],
                'synced_at' => $this->syncedAt(),
            ],
        ]);
    }

    public function store(BudgetStoreRequest $request): JsonResponse
    {
        [$start, $end] = $request->periodBounds();
        $subject = $request->subject();

        $clash = Budget::query()
            ->where('company_id', $subject->companyId)
            ->where('measure', $subject->measure)
            ->where('scope', $subject->scope)
            ->where('member_key', $subject->memberKey)
            ->where('period_start', $start->toDateString())
            ->where('period_end', $end->toDateString())
            ->first();

        if ($clash !== null) {
            return response()->json([
                'error' => 'budget_exists',
                'message' => 'A budget is already set for this company, figure, scope and period. Edit that one instead.',
                'message_ar' => 'توجد موازنة محددة لهذه الشركة وهذا الرقم والنطاق والفترة. عدّلها بدلاً من إضافة أخرى.',
                'existing_id' => $clash->id,
            ], 422);
        }

        $budget = Budget::query()->create([
            'company_id' => $subject->companyId,
            'measure' => $subject->measure,
            'scope' => $subject->scope,
            'member_key' => $subject->memberKey,
            'member_label' => $subject->memberLabel(),
            'period_type' => (string) $request->input('period_type'),
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'amount' => (string) $request->input('amount'),
            'currency_code' => (string) $request->input('currency_code'),
            'alert_at_percent' => (int) $request->input('alert_at_percent', 100),
            'note' => $request->input('note'),
            'created_by' => $request->user()->id,
        ]);

        $this->audit->log('budget_created', $budget, context: [
            'measure' => $budget->measure,
            'scope' => $budget->scope.':'.$budget->member_key,
            'period' => $start->toDateString().'..'.$end->toDateString(),
            'amount' => (string) $budget->amount,
            'currency' => $budget->currency_code,
        ], companyId: (int) $budget->company_id);

        return response()->json(['data' => $this->present($budget)], 201);
    }

    public function update(BudgetUpdateRequest $request, Budget $budget): JsonResponse
    {
        abort_unless(BudgetMeasure::isReadableBy($request->user(), (string) $budget->measure), 403);

        if ($budget->budget_version_id !== null) {
            return self::isApproved($budget);
        }

        $before = $budget->getAttributes();

        $budget->fill($request->changes());
        $budget->save();

        $this->audit->logChange('budget_updated', $budget, $before);

        return response()->json(['data' => $this->present($budget)]);
    }

    public function destroy(Request $request, Budget $budget): JsonResponse
    {
        abort_unless(BudgetMeasure::isReadableBy($request->user(), (string) $budget->measure), 403);

        if ($budget->budget_version_id !== null) {
            return self::isApproved($budget);
        }

        $this->audit->log('budget_deleted', $budget, context: [
            'measure' => $budget->measure,
            'scope' => $budget->scope.':'.$budget->member_key,
            'period' => $budget->period_start->toDateString().'..'.$budget->period_end->toDateString(),
        ], companyId: (int) $budget->company_id);

        $budget->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** The recurring budgets, with the months each of them wrote. */
    public function plans(Request $request): JsonResponse
    {
        $readable = BudgetMeasure::readableBy($request->user());

        $plans = BudgetPlan::query()
            ->whereIn('measure', $readable)
            ->when(
                $request->filled('fiscal_year'),
                fn ($query) => $query->where('fiscal_year', (int) $request->input('fiscal_year')),
            )
            ->withCount('budgets')
            ->orderByDesc('fiscal_year')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $plans->map(fn (BudgetPlan $plan): array => $this->presentPlan($plan))->all(),
        ]);
    }

    /**
     * Create a plan and write out the months it covers.
     *
     * The months are written now rather than computed on demand, so that one of them can be
     * changed later without changing the rest — see `BudgetPlanner`.
     */
    public function storePlan(BudgetPlanRequest $request): JsonResponse
    {
        $subject = $request->subject();

        $clash = BudgetPlan::query()
            ->where('company_id', $subject->companyId)
            ->where('measure', $subject->measure)
            ->where('scope', $subject->scope)
            ->where('member_key', $subject->memberKey)
            ->where('fiscal_year', (int) $request->input('fiscal_year'))
            ->first();

        if ($clash !== null) {
            return response()->json([
                'error' => 'plan_exists',
                'message' => 'A plan is already set for this company, figure, scope and year. Edit that one instead.',
                'message_ar' => 'توجد خطة محددة لهذه الشركة وهذا الرقم والنطاق والسنة. عدّلها بدلاً من إضافة أخرى.',
                'existing_id' => $clash->id,
            ], 422);
        }

        if (($approved = self::approvedMonth($subject->companyId, $subject->measure, $subject->scope, $subject->memberKey, (int) $request->input('fiscal_year'))) !== null) {
            return self::isApproved($approved);
        }

        $plan = BudgetPlan::query()->create([
            'company_id' => $subject->companyId,
            'name' => (string) $request->input('name'),
            'measure' => $subject->measure,
            'scope' => $subject->scope,
            'member_key' => $subject->memberKey,
            'member_label' => $subject->memberLabel(),
            'fiscal_year' => (int) $request->input('fiscal_year'),
            'cadence' => (string) $request->input('cadence'),
            'amount' => (string) $request->input('amount'),
            'currency_code' => (string) $request->input('currency_code'),
            'alert_at_percent' => (int) $request->input('alert_at_percent', 100),
            'note' => $request->input('note'),
            'created_by' => $request->user()->id,
        ]);

        $written = $this->planner->generate($plan);

        $this->audit->log('budget_plan_created', $plan, context: [
            'measure' => $plan->measure,
            'scope' => $plan->scope.':'.$plan->member_key,
            'fiscal_year' => (int) $plan->fiscal_year,
            'cadence' => $plan->cadence,
            'amount' => (string) $plan->amount,
            'currency' => $plan->currency_code,
            'months_written' => $written['created'],
        ], companyId: (int) $plan->company_id);

        return response()->json([
            'data' => $this->presentPlan($plan->refresh()),
            'meta' => $written,
        ], 201);
    }

    public function updatePlan(BudgetPlanUpdateRequest $request, BudgetPlan $plan): JsonResponse
    {
        abort_unless(BudgetMeasure::isReadableBy($request->user(), (string) $plan->measure), 403);

        // Its months say what was approved. A plan that said another amount beside them would hold for nothing.
        if (($approved = self::approvedMonth((int) $plan->company_id, (string) $plan->measure, (string) $plan->scope, (string) $plan->member_key, (int) $plan->fiscal_year)) !== null) {
            return self::isApproved($approved);
        }

        $before = $plan->getAttributes();

        $plan->fill($request->changes());
        $plan->save();

        $written = $this->planner->generate($plan);

        $this->audit->logChange('budget_plan_updated', $plan, $before);

        return response()->json([
            'data' => $this->presentPlan($plan->refresh()),
            'meta' => $written,
        ]);
    }

    public function destroyPlan(Request $request, BudgetPlan $plan): JsonResponse
    {
        abort_unless(BudgetMeasure::isReadableBy($request->user(), (string) $plan->measure), 403);

        // The months of a plan go with it, and one that a second person approved does not go.
        if (($approved = $plan->budgets()->whereNotNull('budget_version_id')->first()) !== null) {
            return self::isApproved($approved);
        }

        $this->audit->log('budget_plan_deleted', $plan, context: [
            'measure' => $plan->measure,
            'scope' => $plan->scope.':'.$plan->member_key,
            'fiscal_year' => (int) $plan->fiscal_year,
            'months_removed' => (int) $plan->budgets()->count(),
        ], companyId: (int) $plan->company_id);

        // The months cascade with the plan, which the migration says and this depends on: a month
        // left behind with a dangling plan id is a budget no screen can reach and no owner can
        // delete.
        $plan->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * The variance report as a file.
     *
     * Two gates, as every export has: the measure's own permission to see the figures at all, and
     * `reports.export` to take them out of the building. The file is built from a fresh measurement
     * rather than from anything the client sent, so it cannot disagree with the screen it came from.
     */
    public function export(BudgetRequest $request, BudgetView $view, ReportRunner $runner): JsonResponse
    {
        $format = (string) $request->input('format', 'csv');

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $context = $request->metricContext();
        $budgets = $this->budgetsFor($request);
        $answer = $this->progress->measure($budgets, $context, $request->user());
        $measures = array_values(array_unique(array_column(array_column($answer['groups'], 'subject'), 'measure')));

        $export = $runner->runView(
            $request->user(),
            $format,
            [
                'view' => 'budget_variance',
                'companies' => $context->companyIds,
                'period' => $context->range->start->toDateString().'..'.$context->range->end->toDateString(),
                'measures' => $measures,
                // Asked again when the file is downloaded.
                'relies_on' => array_values(array_unique(array_merge(...array_map(BudgetMeasure::permissions(...), $measures)))),
            ],
            [
                'locale' => app()->getLocale(),
                'period' => $context->range->start->toDateString().' – '.$context->range->end->toDateString(),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
                'synced' => $this->syncedAt(),
            ],
            fn (string $locale): array => $view->build($answer, $context, $locale),
        );

        return response()->json([
            'data' => [
                'id' => $export->id,
                'format' => $export->format,
                'status' => $export->status,
                'row_count' => $export->row_count,
                'file_size' => $export->file_size,
                'expires_at' => $export->expires_at?->toIso8601String(),
                'download_url' => $export->status === 'completed'
                    ? url('/api/v1/exports/download/'.$export->download_token)
                    : null,
            ],
            'meta' => [
                'budgets' => count($budgets),
                'retention_hours' => (int) config('premier.exports.retention_hours', 48),
                'the_plan_is_not_a_record' => 'The budget columns are this platform\'s own management plan. Only the actual columns are figures from the accounting records, and nothing in this file was written to Odoo.',
                'the_plan_is_not_a_record_ar' => 'أعمدة الميزانية خطة إدارية خاصة بهذه المنصة. والأعمدة الفعلية وحدها أرقام من السجلات المحاسبية، ولم يُكتب شيء من هذا الملف في أودو.',
            ],
        ], 201);
    }

    /**
     * The budgets this request is asking about.
     *
     * Narrowed to measures the reader may see before anything else, so a budget on a figure their
     * role does not open is absent rather than withheld — a withheld row still says it exists.
     *
     * @return list<Budget>
     */
    private function budgetsFor(BudgetRequest $request): array
    {
        $range = $request->dateRange();

        return Budget::query()
            ->with('company:id,name,display_name_override')
            ->whereIn('measure', BudgetMeasure::readableBy($request->user()))
            ->where('period_start', '<=', $range->end->toDateString())
            ->where('period_end', '>=', $range->start->toDateString())
            ->when(
                $request->filled('measure'),
                fn ($query) => $query->where('measure', (string) $request->input('measure')),
            )
            ->when(
                $request->filled('scope'),
                fn ($query) => $query->where('scope', (string) $request->input('scope')),
            )
            ->when(
                $request->filled('member_key'),
                fn ($query) => $query->where('member_key', (string) $request->input('member_key')),
            )
            ->when(
                $request->filled('period_type'),
                fn ($query) => $query->where('period_type', (string) $request->input('period_type')),
            )
            ->when(
                $request->filled('plan_id'),
                fn ($query) => $query->where('budget_plan_id', (int) $request->input('plan_id')),
            )
            ->when(
                $request->filled('fiscal_year'),
                fn ($query) => $query->whereYear('period_start', (int) $request->input('fiscal_year')),
            )
            ->orderBy('company_id')
            ->orderBy('measure')
            ->orderBy('scope')
            ->orderBy('member_key')
            ->orderBy('period_start')
            ->limit(BudgetProgress::MAX_BUDGETS + 1)
            ->get()
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(Budget $budget): array
    {
        return [
            'id' => (int) $budget->id,
            'budget_plan_id' => $budget->budget_plan_id === null ? null : (int) $budget->budget_plan_id,
            'company_id' => (int) $budget->company_id,
            'measure' => (string) $budget->measure,
            'measure_label' => BudgetMeasure::definition((string) $budget->measure)->label,
            'direction' => BudgetMeasure::direction((string) $budget->measure),
            'scope' => (string) $budget->scope,
            'member_key' => (string) $budget->member_key,
            'member_label' => $budget->member_label,
            'period_type' => (string) $budget->period_type,
            'period_start' => $budget->period_start->toDateString(),
            'period_end' => $budget->period_end->toDateString(),
            'amount' => (string) $budget->amount,
            'currency_code' => (string) $budget->currency_code,
            'alert_at_percent' => (int) $budget->alert_at_percent,
            'note' => $budget->note,
            'budget_version_id' => $budget->budget_version_id === null ? null : (int) $budget->budget_version_id,
        ];
    }

    /** @return array<string, mixed> */
    private function presentPlan(BudgetPlan $plan): array
    {
        $approved = self::approvedMonth((int) $plan->company_id, (string) $plan->measure, (string) $plan->scope, (string) $plan->member_key, (int) $plan->fiscal_year)?->budget_version_id;

        return [
            'id' => (int) $plan->id,
            'company_id' => (int) $plan->company_id,
            'name' => (string) $plan->name,
            'measure' => (string) $plan->measure,
            'measure_label' => BudgetMeasure::definition((string) $plan->measure)->label,
            'direction' => BudgetMeasure::direction((string) $plan->measure),
            'scope' => (string) $plan->scope,
            'member_key' => (string) $plan->member_key,
            'member_label' => $plan->member_label,
            'fiscal_year' => (int) $plan->fiscal_year,
            'cadence' => (string) $plan->cadence,
            'amount' => (string) $plan->amount,
            'monthly_amounts' => $plan->monthlyAmounts(),
            'currency_code' => (string) $plan->currency_code,
            'alert_at_percent' => (int) $plan->alert_at_percent,
            'note' => $plan->note,
            'months_written' => $plan->budgets_count ?? $plan->budgets()->count(),
            // Where there is one, its amounts hold, and those of the plan are what stood before.
            'version' => $approved === null ? null : BesideItsVersion::said(OnTheBudgetsPage::versions([(int) $approved])[$approved] ?? null),
        ];
    }

    /** When the mirror last answered, so a figure can be read against its own freshness. */
    private function syncedAt(): ?string
    {
        // Scoped to the accounts in the reader's own scope, and the OLDEST successful step of
        // each: see `ProvenanceLine`. Read unscoped off the checkpoints, this reported the newest
        // step of every account, which overstates the freshness of every figure beside it.
        return app(ProvenanceLine::class)->iso();
    }

    /** The last month of a year that an approved version says, so the version that holds now, or null where none does. */
    private static function approvedMonth(int $company, string $measure, string $scope, string $member, int $year): ?Budget
    {
        return Budget::query()->where('company_id', $company)->where('measure', $measure)->where('scope', $scope)->where('member_key', $member)->where('period_type', 'month')->whereYear('period_start', $year)->whereNotNull('budget_version_id')->orderByDesc('period_start')->first();
    }

    /** What two people agreed on is not written over by one. The way on is another version of it, and it needs its center. */
    private static function isApproved(Budget $budget): JsonResponse
    {
        $version = OnTheBudgetsPage::versions([(int) $budget->budget_version_id])[$budget->budget_version_id] ?? null;
        $isOff = $version !== null && ! app(EnterpriseSwitch::class)->isOnFor((int) $version->legal_entity_id);

        return response()->json([
            'error' => 'budget_is_approved',
            'message' => 'This budget has versions, and what was approved stays as it is. '.($isOff ? 'It is revised in the connectivity center, which is turned off for this company. Turn it on, and write a revision there.' : 'Write a revision of it instead.'),
            'message_ar' => 'لهذه الميزانية نسخ، وما اعتُمد يبقى كما هو. '.($isOff ? 'تُراجَع في مركز الربط، وهو متوقف لهذه الشركة. شغّله ثم اكتب المراجعة هناك.' : 'اكتب مراجعة لها بدلاً من ذلك.'),
            'budget_version_id' => (int) $budget->budget_version_id, 'center_is_off' => $isOff,
        ], 409);
    }
}
