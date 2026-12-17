<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\RevenueCategory;
use App\Domain\Business\RevenueClassification;
use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Classifying a company's own income accounts.
 *
 * The income counterpart of `ExpenseCategoryController`, built for V3 §37's revenue-category
 * budgets. Everything that controller's docblock says applies here: this is configuration and not
 * reporting, so it sits with the other settings behind `admin.view` and `admin.manage_settings`, it
 * returns no amounts, and nothing it writes is ever sent to Odoo.
 *
 * Two differences from the expense screen, both worth stating.
 *
 * No revenue category is a disclosure boundary, so `readable_by_you` is true for every category
 * here and will stay true until a section names one — it is reported all the same, because an
 * administrator reading the two screens side by side should not have to work out whether the field
 * is missing or the answer is yes.
 *
 * Only one category is discoverable: Odoo types other income `income_other` and says nothing about
 * where trading revenue came from.
 */
final class RevenueCategoryController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * One company's income accounts and how they are classified.
     *
     * Unclassified accounts are listed as `other` rather than omitted, because the point of this
     * screen is to find the ones nobody has classified.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['sometimes', 'integer']]);

        $company = $this->company($request);

        $map = RevenueClassification::forCompany($company);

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
                        // default and not a decision.
                        'source' => $row['source'],
                    ])
                    ->values()
                    ->all(),
            ],
            'meta' => [
                'categories' => $this->catalogue($request),
                'counts' => $counts,
                'unclassified' => $counts[RevenueCategory::OTHER] ?? 0,
                'note' => 'Classification is local to Premier and is never written back to Odoo. Accounts nobody has classified are reported as unclassified revenue.',
                'note_ar' => 'التصنيف محلي في بريميير ولا يُكتب إلى أودو إطلاقاً. والحسابات التي لم يصنّفها أحد تظهر ضمن «إيرادات غير مصنَّفة».',
            ],
        ]);
    }

    /**
     * Classify one account.
     *
     * The account is resolved here rather than by route-model binding, for the reason the expense
     * twin gives in full: `CompanyScope` filters on the companies currently SELECTED, which is right
     * for a figure and wrong for configuration — binding would 404 on every row of the screen this
     * controller had just served. The grant is checked explicitly instead, which is the check that
     * matters anyway.
     */
    public function update(Request $request, int $account): JsonResponse
    {
        $request->validate([
            'category' => ['required', Rule::in(RevenueCategory::all())],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $account = AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account);

        abort_unless($this->companies->isGranted((int) $account->company_id), 404);

        $company = Company::query()->findOrFail($account->company_id);

        if ($account->internal_group !== 'income') {
            return response()->json([
                'error' => 'not_an_income_account',
                'message' => 'Only income accounts carry a revenue category. This account is classified by Odoo as '.($account->internal_group ?? 'unclassified').'.',
                'message_ar' => 'تصنيف الإيرادات لا يُطبَّق إلا على حسابات الإيراد، وهذا الحساب مصنَّف في أودو ضمن مجموعة أخرى.',
            ], 422);
        }

        $before = RevenueClassification::forCompany($company)[$account->id]['category'] ?? null;

        $assignment = RevenueClassification::assign(
            $company,
            $account,
            (string) $request->string('category'),
            $request->user(),
            $request->input('note'),
        );

        // The classification feeds a grouped figure that is cached, so a stale answer would be the
        // previous mapping served after the mapping moved.
        KpiCacheVersion::bump();

        $this->audit->log(
            'admin.revenue_category_assigned',
            $assignment,
            changes: ['category' => ['from' => $before, 'to' => $assignment->category]],
            context: [
                'account_code' => $account->code,
                'account_name' => $account->name,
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
     * Other income, and nothing else. This never overwrites an administrator's own choice.
     */
    public function discover(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['sometimes', 'integer']]);

        $company = $this->company($request);
        $result = RevenueClassification::discover($company);

        if ($result['added'] > 0 || $result['corrected'] > 0) {
            KpiCacheVersion::bump();
        }

        $this->audit->log(
            'admin.revenue_categories_discovered',
            context: $result,
            companyId: (int) $company->id,
        );

        return response()->json([
            'data' => $result,
            'meta' => [
                'note' => 'Only other income is discoverable: Odoo gives it an account type of its own. Where trading revenue came from needs classifying by hand, because the ledger records it all as "income".',
                'note_ar' => 'لا يمكن اكتشاف غير الإيرادات غير التشغيلية، إذ يمنحها أودو نوع حساب مستقلاً. أما مصدر الإيراد التجاري فيحتاج تصنيفاً يدوياً لأن الدفتر يسجّله كله بوصفه «إيراداً».',
            ],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(Request $request): array
    {
        $user = $request->user();

        return collect(RevenueCategory::catalogue())
            ->map(fn (array $spec, string $id): array => [
                'id' => $id,
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'description' => $spec['description'],
                'description_ar' => $spec['description_ar'],
                'permission' => $spec['permission'],
                'readable_by_you' => $spec['permission'] === null
                    || ($user !== null && $user->hasPermission($spec['permission'])),
                'discoverable' => array_key_exists($id, RevenueCategory::discoverable()),
            ])
            ->values()
            ->all();
    }

    /**
     * The company whose chart is being classified.
     *
     * `isGranted()` and not `allows()`: an administrator looking at company A's dashboard has not
     * thereby lost the right to classify company B's chart of accounts.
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
