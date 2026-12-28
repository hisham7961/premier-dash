<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Access\CompanyContext;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\RevenueCategory;
use App\Models\Company;
use App\Models\CompanyBusinessActivity;
use App\Models\ProductBrand;
use App\Models\ProductCategory;

/**
 * What a budget is set on — V3 §37's list, and nothing beyond it.
 *
 * §37: "Support local budgets by: company; period; expense category; revenue category; brand;
 * product category; business activity." Period is not in this list because period is not a thing a
 * budget is cut by; it is the thing a budget *is*. Every budget has one, so it lives in the row's
 * own columns rather than as a scope.
 *
 * That leaves six scopes, and each one resolves to a filter the analytics engine already
 * understands. That is the whole design: a budget's actual is read by the same engine, through the
 * same dimension, as the figure on the explorer screen. There is no second definition of revenue
 * for budgets to drift away from.
 *
 * ## One of the six is not alike
 *
 * `revenue_category` shipped declared and refused by name, because expense accounts could be
 * classified and income accounts could not: §26 built the expense half of the mapping and left the
 * income half, so a revenue-category budget had nothing to be measured against. That is now built —
 * `RevenueCategory`, `revenue_account_categories` and `FactSource::INCOME_LINES` — and the refusal
 * is gone. Nothing else about the scope changed, which is the point of having declared it rather
 * than dropped it from the list.
 *
 * `business_activity` is not a property of any transaction. A company is recorded as doing trading
 * or services; a sale is not. So an activity budget is a whole-company budget whose heading names
 * the activity, which is exact for a company that does one thing and meaningless for a company that
 * does three — and the second case is refused rather than computed. `BudgetSubject` carries that
 * check, because it needs the company to make it.
 */
final class BudgetScope
{
    public const COMPANY = 'company';

    public const EXPENSE_CATEGORY = 'expense_category';

    public const REVENUE_CATEGORY = 'revenue_category';

    public const BRAND = 'brand';

    public const PRODUCT_CATEGORY = 'product_category';

    public const BUSINESS_ACTIVITY = 'business_activity';

    /** @var list<string> §37's order. */
    public const ALL = [
        self::COMPANY,
        self::EXPENSE_CATEGORY,
        self::REVENUE_CATEGORY,
        self::BRAND,
        self::PRODUCT_CATEGORY,
        self::BUSINESS_ACTIVITY,
    ];

    public const LINE = 'line';

    public const DEPARTMENT = 'department';

    public const PROJECT = 'project';

    public const COST_CATEGORY = 'cost_category';

    public const CHANNEL = 'channel';

    public const CAMPAIGN = 'campaign';

    public const SUPPLIER = 'supplier';

    public const SERVICE = 'service';

    /**
     * What else a budget with versions may be set on. Never written into `budgets`: a release that does not know a scope
     * would measure such a row against the whole company.
     *
     * A line of business and a department are made of members of another kind, because no record says whose a cost is.
     * Which they are is said in the budget and approved with it.
     *
     * @var array<string, ?string> the dimension each one is read by
     */
    public const OF_VERSIONS = [
        self::LINE => null, self::DEPARTMENT => null, self::PROJECT => 'project', self::COST_CATEGORY => 'cost_category',
        self::CHANNEL => 'store_channel', self::CAMPAIGN => 'campaign', self::SUPPLIER => 'supplier', self::SERVICE => 'service',
    ];

    /** The scopes that name their members themselves. */
    public const MADE_OF_MEMBERS = [self::LINE, self::DEPARTMENT];

    /** By which kinds of member a line of business or a department may be put together. */
    public const MEMBERS_OF = ['expense_category', 'revenue_category', 'cost_category', 'project', 'service', 'brand', 'category', 'store_channel', 'campaign', 'supplier'];

    /**
     * The analytics dimension each scope filters on.
     *
     * `business_activity` filters on the company, for the reason given above. Every other scope
     * names a dimension the engine already understands.
     *
     * @var array<string, ?string>
     */
    private const DIMENSION = [
        self::COMPANY => 'company',
        self::EXPENSE_CATEGORY => 'expense_category',
        self::REVENUE_CATEGORY => 'revenue_category',
        self::BRAND => 'brand',
        self::PRODUCT_CATEGORY => 'category',
        self::BUSINESS_ACTIVITY => 'company',
    ];

    /**
     * Why a scope cannot be budgeted, where it cannot.
     *
     * Bilingual, because the refusal reaches an owner's screen and §2 asks for both languages
     * everywhere a person reads an explanation.
     *
     * Empty today, and kept rather than removed. `revenue_category` was the one entry, and it was
     * what made the catalogue honest while the classification behind it did not exist; the next
     * scope §37's successors ask for will need the same treatment, and a table with one arm is
     * easier to read than a mechanism that has to be rebuilt. `isSupported()` and `catalogue()`
     * both derive from this, so emptying it is the whole of lifting the refusal.
     *
     * @var array<string, array{en: string, ar: string}>
     */
    private const UNSUPPORTED = [];

    public static function has(string $scope): bool
    {
        return in_array($scope, self::ALL, true);
    }

    /** Whether a budget can actually be compared against something on this scope. */
    public static function isSupported(string $scope): bool
    {
        return self::has($scope) && ! isset(self::UNSUPPORTED[$scope]);
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return array_values(array_filter(self::ALL, self::isSupported(...)));
    }

    /** @return array{en: string, ar: string}|null */
    public static function unsupportedReason(string $scope): ?array
    {
        return self::UNSUPPORTED[$scope] ?? null;
    }

    /** The analytics dimension this scope filters on, or null when it has none. */
    public static function dimension(string $scope): ?string
    {
        return self::DIMENSION[$scope] ?? null;
    }

    /**
     * Whether a budget on this scope covers the whole company rather than a slice of it.
     *
     * Both whole-company scopes filter on `company`, which every fact source carries, so a budget
     * on either can be set against any measure. A sliced scope can only be set against a measure
     * whose records carry that slice.
     */
    public static function isWholeCompany(string $scope): bool
    {
        return in_array($scope, [self::COMPANY, self::BUSINESS_ACTIVITY], true);
    }

    /**
     * Every scope, with its labels, its dimension, and why it is unsupported where it is.
     *
     * `supported` is derived from `UNSUPPORTED` rather than restated beside it. The same mistake
     * was made and caught in §36's lever catalogue: two lists of the same fact eventually
     * disagree, and the defect that follows is a budget the endpoint accepts and the engine
     * silently cannot measure.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogue(): array
    {
        $out = [];

        foreach (self::specifications() as $scope => $spec) {
            $out[$scope] = [
                'scope' => $scope,
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'description' => $spec['description'],
                'description_ar' => $spec['description_ar'],
                'dimension' => self::dimension($scope),
                'whole_company' => self::isWholeCompany($scope),
                'supported' => self::isSupported($scope),
                'reason' => self::unsupportedReason($scope)['en'] ?? null,
                'reason_ar' => self::unsupportedReason($scope)['ar'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * The members a scope offers, for the companies given.
     *
     * Read from the owner's own data and never invented: a brand list is the brands that exist,
     * an expense-category list is §26's vocabulary, and an activity list is what the company's
     * profile says it does. An empty list is an answer — it means nothing of that kind has been
     * recorded yet — and the caller says so rather than offering a blank picker.
     *
     * @param  list<int>  $companyIds
     * @return list<array{key: string, label: string, label_ar: ?string}>
     */
    public static function members(string $scope, array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        return match ($scope) {
            self::COMPANY => Company::query()
                ->whereIn('id', $companyIds)
                ->orderBy('name')
                ->get()
                ->map(fn (Company $company): array => [
                    'key' => (string) $company->id,
                    'label' => $company->displayName(),
                    'label_ar' => null,
                ])
                ->all(),

            self::EXPENSE_CATEGORY => array_values(array_map(
                static fn (string $key): array => [
                    'key' => $key,
                    'label' => ExpenseCategory::catalogue()[$key]['label'],
                    'label_ar' => ExpenseCategory::catalogue()[$key]['label_ar'],
                ],
                ExpenseCategory::all(),
            )),

            self::REVENUE_CATEGORY => array_values(array_map(
                static fn (string $key): array => [
                    'key' => $key,
                    'label' => RevenueCategory::catalogue()[$key]['label'],
                    'label_ar' => RevenueCategory::catalogue()[$key]['label_ar'],
                ],
                RevenueCategory::all(),
            )),

            self::BRAND => ProductBrand::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'name_ar'])
                ->map(fn (ProductBrand $brand): array => [
                    'key' => (string) $brand->id,
                    'label' => (string) $brand->name,
                    'label_ar' => $brand->name_ar,
                ])
                ->all(),

            // `complete_name` is Odoo's full path ("All / Medicines / Antibiotics"), which is the
            // only form that tells two categories called "Other" apart. The short name is the
            // fallback for a mirror row that predates it.
            //
            // The connection predicate is derived from the companies this catalogue was asked
            // for, rather than read from the ambient request scope, so the answer cannot depend on
            // whether a caller happened to resolve one — the same reason
            // `PartnerIdentity::connectionsOf()` derives its own. `product_categories` has no
            // `company_id` to narrow by: the Odoo account is the whole of a category's scope.
            self::PRODUCT_CATEGORY => ProductCategory::query()
                ->withoutConnectionScope()
                ->whereIn('odoo_connection_id', self::connectionsOf($companyIds))
                ->where('active', true)
                ->orderBy('complete_name')
                ->orderBy('name')
                ->get(['id', 'name', 'complete_name'])
                ->map(fn (ProductCategory $category): array => [
                    'key' => (string) $category->id,
                    'label' => (string) ($category->complete_name ?? $category->name),
                    'label_ar' => null,
                ])
                ->all(),

            self::BUSINESS_ACTIVITY => CompanyBusinessActivity::query()
                ->whereIn('company_id', $companyIds)
                ->get()
                ->pluck('activity')
                ->unique()
                ->filter(ActivityRegistry::has(...))
                ->sort()
                ->values()
                ->map(fn (string $key): array => [
                    'key' => $key,
                    'label' => (string) ActivityRegistry::get($key)?->label,
                    'label_ar' => ActivityRegistry::get($key)?->labelAr,
                ])
                ->all(),

            default => [],
        };
    }

    /**
     * @return array<string, array{label: string, label_ar: string, description: string, description_ar: string}>
     */
    private static function specifications(): array
    {
        return [
            self::COMPANY => [
                'label' => 'Company',
                'label_ar' => 'الشركة',
                'description' => 'One company as a whole.',
                'description_ar' => 'شركة واحدة ككل.',
            ],
            self::EXPENSE_CATEGORY => [
                'label' => 'Expense category',
                'label_ar' => 'تصنيف المصروف',
                'description' => 'What the money went on, as this company classified its own chart of accounts.',
                'description_ar' => 'ما أُنفق عليه المال، وفق تصنيف الشركة لدليل حساباتها.',
            ],
            self::REVENUE_CATEGORY => [
                'label' => 'Revenue category',
                'label_ar' => 'تصنيف الإيراد',
                'description' => 'Where the revenue came from, as this company classified its own chart of accounts.',
                'description_ar' => 'مصدر الإيراد، وفق تصنيف الشركة لدليل حساباتها.',
            ],
            self::BRAND => [
                'label' => 'Brand',
                'label_ar' => 'العلامة التجارية',
                'description' => 'One product brand, across every product carrying it.',
                'description_ar' => 'علامة تجارية واحدة عبر كل منتج يحملها.',
            ],
            self::PRODUCT_CATEGORY => [
                'label' => 'Product category',
                'label_ar' => 'فئة المنتج',
                'description' => 'One category of the product catalogue.',
                'description_ar' => 'فئة واحدة من دليل المنتجات.',
            ],
            self::BUSINESS_ACTIVITY => [
                'label' => 'Business activity',
                'label_ar' => 'نشاط العمل',
                'description' => 'A whole-company budget headed by the kind of business the company does. Only for a company recorded as doing one.',
                'description_ar' => 'ميزانية على مستوى الشركة كلها بعنوان نوع النشاط الذي تمارسه. وتصلح فقط لشركة مسجَّل أنها تمارس نشاطاً واحداً.',
            ],
        ];
    }

    /**
     * The Odoo accounts the given companies belong to.
     *
     * Derived from the companies rather than passed in, so no caller can widen it;
     * {@see CompanyContext::connectionIds()} derives it the same way and for
     * the same reason. An empty company list yields an empty connection list, and
     * `whereIn('odoo_connection_id', [])` matches nothing — which is the direction this should
     * fail in.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    private static function connectionsOf(array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        return Company::query()
            ->whereIn('id', $companyIds)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }
}
