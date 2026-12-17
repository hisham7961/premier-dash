<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\Profiles\ActivityRegistry;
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
 * ## Two of the six are not alike
 *
 * `revenue_category` has no classification behind it yet. Expense accounts can be classified —
 * §26's centre does it, and `expense_category` is a real dimension over real rows — but no
 * equivalent exists for income accounts, so there is nothing for a revenue-category budget to be
 * compared against. It is declared here and refused by name with that reason, rather than quietly
 * dropped from the list: §37 asked for it, and an owner who sends it deserves to be told why it
 * cannot be answered instead of discovering later that their budget was never saved.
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

    /**
     * The analytics dimension each scope filters on.
     *
     * `business_activity` filters on the company, for the reason given above. `revenue_category`
     * has no dimension at all, which is what makes it unsupported.
     *
     * @var array<string, ?string>
     */
    private const DIMENSION = [
        self::COMPANY => 'company',
        self::EXPENSE_CATEGORY => 'expense_category',
        self::REVENUE_CATEGORY => null,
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
     * @var array<string, array{en: string, ar: string}>
     */
    private const UNSUPPORTED = [
        self::REVENUE_CATEGORY => [
            'en' => 'Income accounts are not classified yet, so there is nothing to measure a revenue-category budget against. Budget revenue by brand or product category, or by the company as a whole.',
            'ar' => 'حسابات الإيراد غير مصنَّفة بعد، فلا يوجد ما تُقاس عليه ميزانية فئة الإيراد. ضع ميزانية الإيراد حسب العلامة التجارية أو فئة المنتج أو على مستوى الشركة كلها.',
        ],
    ];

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
            self::PRODUCT_CATEGORY => ProductCategory::query()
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
                'label_ar' => 'فئة الإيراد',
                'description' => 'A classification of income accounts. Not yet available.',
                'description_ar' => 'تصنيف لحسابات الإيراد. غير متاح بعد.',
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
}
