<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Classifying a company's own expense accounts.
 *
 * V3 §26: "Allow customizable mappings based on actual chart of accounts and analytic
 * classifications. Do not hardcode account numbers across companies." This is where an
 * administrator does that — against their own chart, in Premier's own records, never written back
 * to Odoo.
 *
 * This is configuration, not reporting, so it sits with the other settings: behind `admin.view`
 * and `admin.manage_settings`, and it returns no amounts — the chart's codes and names, and the
 * category each account has been given. Reading an expense FIGURE is a different act, permitted
 * separately, which is why the catalogue this endpoint serves marks each category with whether
 * this particular administrator may read what is in it. Classifying an account as payroll without
 * being able to see payroll is a thing an administrator can do, and should be: configuring a
 * boundary is not standing inside it.
 *
 * A change bumps the KPI cache version. The classification feeds the expense figure's own
 * disclosure, so a stale cached answer would be the previous permission boundary served after the
 * boundary moved.
 */
final class ExpenseCategoryController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * One company's expense accounts and how they are classified.
     *
     * Unclassified accounts are listed as `other` rather than omitted, because the point of this
     * screen is to find the ones nobody has classified.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['sometimes', 'integer']]);

        $company = $this->company($request);

        $map = ExpenseClassification::forCompany($company);

        $counts = [];

        foreach ($map as $row) {
            $counts[$row['category']] = ($counts[$row['category']] ?? 0) + 1;
        }

        return response()->json([
            'data' => [
                'company_id' => $company->id,
                'company_name' => $company->name,
                'accounts' => collect($map)
                    ->map(fn (array $row, int $accountId): array => [
                        'account_id' => $accountId,
                        'code' => $row['code'],
                        'name' => $row['name'],
                        'category' => $row['category'],
                        // `unclassified` is not a category: it says the `other` beside it is a
                        // default and not a decision, which is the difference this screen exists
                        // to show.
                        'source' => $row['source'],
                    ])
                    ->values()
                    ->all(),
            ],
            'meta' => [
                'categories' => $this->catalogue($request),
                'counts' => $counts,
                'unclassified' => $counts[ExpenseCategory::OTHER] ?? 0,
                'note' => 'Classification is local to Premier and is never written back to Odoo. Accounts nobody has classified are reported as "other".',
                'note_ar' => 'التصنيف محلي في بريميير ولا يُكتب إلى أودو إطلاقاً. والحسابات التي لم يصنّفها أحد تظهر ضمن «مصروفات أخرى».',
            ],
        ]);
    }

    /**
     * Classify one account.
     *
     * The account is resolved here rather than by route-model binding, and the reason is the
     * distinction `CompanyContext` draws between analysis and configuration. `CompanyScope`, which
     * a bound model goes through, filters on the companies currently SELECTED. That is right for a
     * figure and wrong here: `index` will happily show the chart of any company this administrator
     * is granted, so binding would 404 on every row of the screen it had just served.
     *
     * So the grant is checked explicitly instead, which is the check that matters anyway — an
     * account id and a category arriving in one request body, joined by nothing, is how one
     * company comes to classify another's chart.
     */
    public function update(Request $request, int $account): JsonResponse
    {
        $request->validate([
            'category' => ['required', Rule::in(ExpenseCategory::all())],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $account = AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account);

        abort_unless($this->companies->isGranted((int) $account->company_id), 404);

        $company = Company::query()->findOrFail($account->company_id);

        if ($account->internal_group !== 'expense') {
            return response()->json([
                'error' => 'not_an_expense_account',
                'message' => 'Only expense accounts carry an expense category. This account is classified by Odoo as '.($account->internal_group ?? 'unclassified').'.',
                'message_ar' => 'تصنيف المصروفات لا يُطبَّق إلا على حسابات المصروفات، وهذا الحساب مصنَّف في أودو ضمن مجموعة أخرى.',
            ], 422);
        }

        $before = ExpenseClassification::forCompany($company)[$account->id]['category'] ?? null;

        $assignment = ExpenseClassification::assign(
            $company,
            $account,
            (string) $request->string('category'),
            $request->user(),
            $request->input('note'),
        );

        KpiCacheVersion::bump();

        $this->audit->log(
            'admin.expense_category_assigned',
            $assignment,
            changes: ['category' => ['from' => $before, 'to' => $assignment->category]],
            context: [
                'account_code' => $account->code,
                'account_name' => $account->name,
                // Worth its own line in the log: this one changes who may see the account at all.
                'changes_disclosure' => $assignment->category === ExpenseCategory::PAYROLL
                    || $before === ExpenseCategory::PAYROLL,
            ],
            companyId: (int) $company->id,
        );

        return response()->json([
            'data' => [
                'account_id' => $account->id,
                'code' => $account->code,
                'category' => $assignment->category,
                'source' => $assignment->source,
            ],
        ]);
    }

    /**
     * Classify what Odoo's own account types already identify.
     *
     * Cost of revenue and depreciation, and nothing else: everything else in the expense group is
     * `expense` in the ledger and cannot be told apart without the chart's own structure. This
     * never overwrites an administrator's own choice.
     */
    public function discover(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['sometimes', 'integer']]);

        $company = $this->company($request);
        $result = ExpenseClassification::discover($company);

        if ($result['added'] > 0 || $result['corrected'] > 0) {
            KpiCacheVersion::bump();
        }

        $this->audit->log(
            'admin.expense_categories_discovered',
            context: $result,
            companyId: (int) $company->id,
        );

        return response()->json([
            'data' => $result,
            'meta' => [
                'note' => 'Only cost of revenue and depreciation are discoverable: Odoo gives those account types of their own. Every other category needs classifying by hand, because the ledger records them all as "expense".',
                'note_ar' => 'لا يمكن اكتشاف غير تكلفة الإيراد والإهلاك، إذ يمنحهما أودو نوعي حسابات مستقلين. وما عدا ذلك يحتاج تصنيفاً يدوياً لأن الدفتر يسجّلها جميعاً بوصفها «مصروفات».',
            ],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(Request $request): array
    {
        $user = $request->user();

        return collect(ExpenseCategory::catalogue())
            ->map(fn (array $spec, string $id): array => [
                'id' => $id,
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'description' => $spec['description'],
                'description_ar' => $spec['description_ar'],
                'permission' => $spec['permission'],
                // Whether THIS administrator may read the figures behind the category they are
                // about to assign to. They may classify an account as payroll without being able
                // to see payroll, which is deliberate: classifying is configuration and reading is
                // disclosure.
                'readable_by_you' => $spec['permission'] === null
                    || ($user !== null && $user->hasPermission($spec['permission'])),
                'discoverable' => array_key_exists($id, ExpenseCategory::discoverable()),
            ])
            ->values()
            ->all();
    }

    /**
     * The company whose chart is being classified.
     *
     * `isGranted()` and not `allows()`: this is a configuration screen, and the subject of it IS a
     * company. An administrator looking at company A's dashboard has not thereby lost the right to
     * classify company B's chart of accounts.
     */
    private function company(Request $request): Company
    {
        $id = $request->filled('company_id')
            ? $request->integer('company_id')
            : $this->companies->first();

        abort_if($id === null, 404);
        abort_unless($this->companies->isGranted((int) $id), 404);

        return Company::query()->findOrFail($id);
    }
}
