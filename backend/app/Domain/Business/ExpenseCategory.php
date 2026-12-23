<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\Permissions;
use App\Models\AccountingEntryLine;
use App\Models\User;

/**
 * What an expense was spent on.
 *
 * V3 §26's category list, which exists because an account code does not travel. "6100" is rent in
 * one company's chart and a vehicle lease in another's, and §26 is explicit: "Allow customizable
 * mappings based on actual chart of accounts and analytic classifications. Do not hardcode account
 * numbers across companies." So the category is a *local* classification an administrator applies
 * to their own chart, and this class is only the vocabulary it is applied from.
 *
 * Two of these are not opinions about spending at all.
 *
 * `direct_costs` is cost of revenue — Odoo's `expense_direct_cost` — which §26 asks to keep
 * distinct from operating expense, and which the dashboard's operating-expense figure already
 * excludes. It has an account type of its own, so it is discovered rather than mapped.
 *
 * `depreciation` is likewise Odoo's `expense_depreciation`, which §26 asks to distinguish from
 * both. Also discovered.
 *
 * Everything else is indistinguishable in the ledger. Odoo has no account type for payroll, rent or
 * marketing: they are all `expense`, and only the chart's own structure says which is which. That is
 * why the rest need a mapping and cannot be inferred, and why `discoverable()` returns two
 * categories rather than eleven. Guessing from an account's *name* was considered and rejected:
 * matching "salary" or "رواتب" in a free-text field would be a confident wrong answer in a
 * bilingual chart, and §58 forbids fabricating a classification as firmly as it forbids fabricating
 * a figure.
 *
 * ## Payroll is permitted separately
 *
 * §27 lists "View payroll-related expenses" as an independent permission, and §26 qualifies payroll
 * with "where authorized". The catalogue had no such grant until this change; `finance.view_expenses`
 * opened everything in the expense group including salaries. It now needs
 * `finance.view_payroll_expenses` as well.
 *
 * That protection is worth exactly as much as the mapping behind it, and no more. An unmapped chart
 * has no payroll accounts, so nothing is withheld — not because the salaries are not there, but
 * because nobody has said which accounts they are. The honest place for that is a data-quality
 * finding, and §30's centre is where it belongs; it is named in `docs/v3/EXPENSE_CENTER.md` as a
 * known limitation rather than papered over here.
 */
final class ExpenseCategory
{
    public const OPERATING = 'operating';

    public const ADMINISTRATIVE = 'administrative';

    /** What the legal centre keeps a budget for. Its estimates are on the legal register, never here. */
    public const LEGAL_AND_COMPLIANCE = 'legal_and_compliance';

    public const SELLING_AND_MARKETING = 'selling_and_marketing';

    public const PAYROLL = 'payroll';

    public const HOSTING_AND_SOFTWARE = 'hosting_and_software';

    public const RENT = 'rent';

    public const LOGISTICS = 'logistics';

    public const UTILITIES = 'utilities';

    public const FINANCIAL = 'financial';

    public const DIRECT_COSTS = 'direct_costs';

    public const DEPRECIATION = 'depreciation';

    public const OTHER = 'other';

    /**
     * Every category, with its labels and the permission it needs beyond `finance.view_expenses`.
     *
     * @return array<string, array{label: string, label_ar: string, permission: ?string, description: string, description_ar: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::OPERATING => [
                'label' => 'Operating expenses',
                'label_ar' => 'مصروفات تشغيلية',
                'permission' => null,
                'description' => 'Day-to-day running costs that do not fall into a narrower category here.',
                'description_ar' => 'تكاليف التشغيل اليومية التي لا تندرج تحت تصنيف أدق من هذه التصنيفات.',
            ],
            self::ADMINISTRATIVE => [
                'label' => 'Administrative expenses',
                'label_ar' => 'مصروفات إدارية',
                'permission' => null,
                'description' => 'General administration — professional fees, office costs, insurance. What lawyers, courts and authorities cost has a kind of its own.',
                'description_ar' => 'الإدارة العامة من أتعاب مهنية وتكاليف مكتبية وتأمين. ولما يُدفع للمحامين والمحاكم والجهات الرسمية تصنيف خاص به.',
            ],
            self::LEGAL_AND_COMPLIANCE => [
                'label' => 'Legal and compliance costs',
                'label_ar' => 'التكاليف القانونية وتكاليف الامتثال',
                'permission' => null,
                'description' => 'Lawyers and advisers, courts, filing and renewal fees, translation and certification, and fines.',
                'description_ar' => 'أتعاب المحامين والمستشارين، ورسوم المحاكم، ورسوم التقديم والتجديد، والترجمة والتصديق، والغرامات.',
            ],
            self::SELLING_AND_MARKETING => [
                'label' => 'Selling and marketing',
                'label_ar' => 'مصروفات بيع وتسويق',
                'permission' => null,
                'description' => 'Advertising, promotion, commission and the cost of selling.',
                'description_ar' => 'الإعلان والترويج والعمولات وتكاليف البيع.',
            ],
            self::PAYROLL => [
                'label' => 'Payroll',
                'label_ar' => 'الرواتب والأجور',
                // §27 names this permission; §26 qualifies payroll with "where authorized".
                'permission' => Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                'description' => 'Salaries, wages, end-of-service and other employment costs recognised in accounting.',
                'description_ar' => 'الرواتب والأجور ومكافأة نهاية الخدمة وغيرها من تكاليف التوظيف المثبتة محاسبياً.',
            ],
            self::HOSTING_AND_SOFTWARE => [
                'label' => 'Hosting and software',
                'label_ar' => 'الاستضافة والبرمجيات',
                'permission' => null,
                'description' => 'Subscriptions, licences, hosting and other recurring technology costs.',
                'description_ar' => 'الاشتراكات والتراخيص والاستضافة وغيرها من التكاليف التقنية المتكررة.',
            ],
            self::RENT => [
                'label' => 'Rent',
                'label_ar' => 'الإيجارات',
                'permission' => null,
                'description' => 'Premises and equipment rent.',
                'description_ar' => 'إيجار المقار والمعدات.',
            ],
            self::LOGISTICS => [
                'label' => 'Logistics',
                'label_ar' => 'الشحن والنقل',
                'permission' => null,
                'description' => 'Freight, shipping, customs and delivery costs.',
                'description_ar' => 'الشحن والنقل والتخليص الجمركي وتكاليف التوصيل.',
            ],
            self::UTILITIES => [
                'label' => 'Utilities',
                'label_ar' => 'المرافق',
                'permission' => null,
                'description' => 'Electricity, water, telephone and internet.',
                'description_ar' => 'الكهرباء والماء والهاتف والإنترنت.',
            ],
            self::FINANCIAL => [
                'label' => 'Financial expenses',
                'label_ar' => 'مصروفات تمويلية',
                'permission' => null,
                'description' => 'Bank charges, interest and financing costs.',
                'description_ar' => 'الرسوم البنكية والفوائد وتكاليف التمويل.',
            ],
            self::DIRECT_COSTS => [
                'label' => 'Direct costs',
                'label_ar' => 'التكاليف المباشرة',
                'permission' => null,
                'description' => 'Cost of revenue. Kept distinct from operating expense, and excluded from the operating-expense figure.',
                'description_ar' => 'تكلفة الإيراد. تبقى منفصلة عن المصروفات التشغيلية ولا تدخل في رقمها.',
            ],
            self::DEPRECIATION => [
                'label' => 'Depreciation',
                'label_ar' => 'الإهلاك',
                'permission' => null,
                'description' => 'Depreciation and amortisation, which are recognised costs rather than cash spent in the period.',
                'description_ar' => 'الإهلاك والاستهلاك، وهي تكاليف مثبتة محاسبياً لا نقد مدفوع خلال الفترة.',
            ],
            self::OTHER => [
                'label' => 'Other expenses',
                'label_ar' => 'مصروفات أخرى',
                'permission' => null,
                'description' => 'Expense accounts an administrator has not classified. Not a judgement about the spending — a statement that nobody has said what it is.',
                'description_ar' => 'حسابات مصروفات لم يصنّفها المسؤول بعد. وليس هذا حكماً على طبيعة الإنفاق بل إقرار بأن أحداً لم يحدّده.',
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    /**
     * The categories Odoo's own account types identify, and the type that identifies each.
     *
     * These two need no mapping, because Odoo classifies them itself and does so the same way in
     * every company and every supported version. Everything else is `expense` in the ledger and
     * cannot be told apart without the chart's own structure.
     *
     * @return array<string, list<string>> category => account types
     */
    public static function discoverable(): array
    {
        return [
            self::DIRECT_COSTS => AccountingEntryLine::COGS_TYPES,
            self::DEPRECIATION => ['expense_depreciation'],
        ];
    }

    /** Whether only an owner can say which accounts are of this kind. */
    public static function isGivenByHand(string $category): bool
    {
        return $category !== self::OTHER && ! array_key_exists($category, self::discoverable());
    }

    /** The extra permission a category needs, if any. */
    public static function permissionFor(string $category): ?string
    {
        return self::catalogue()[$category]['permission'] ?? null;
    }

    /**
     * The categories this reader may see, given they already hold `finance.view_expenses`.
     *
     * @return list<string>
     */
    public static function visibleTo(User $user): array
    {
        return array_values(array_filter(
            self::all(),
            static function (string $category) use ($user): bool {
                $permission = self::permissionFor($category);

                return $permission === null || $user->hasPermission($permission);
            },
        ));
    }

    /**
     * The categories this reader may NOT see — named, so a total can say what it leaves out.
     *
     * @return list<string>
     */
    public static function withheldFrom(User $user): array
    {
        return array_values(array_diff(self::all(), self::visibleTo($user)));
    }
}
