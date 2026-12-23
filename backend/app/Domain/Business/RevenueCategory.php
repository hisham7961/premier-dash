<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Models\User;

/**
 * What a revenue was earned from.
 *
 * The income half of §26's mapping, built for V3 §37, which asks for budgets by revenue category.
 * Until this existed, §37's revenue-category scope was declared and refused by name: there was no
 * classification of income accounts and no fact source over them, so a revenue-category budget had
 * nothing to be measured against.
 *
 * Everything §26 says about expense accounts is true of income accounts for the same reason. "4000"
 * is product sales in one company's chart and rental income in another's, Odoo files both under
 * `internal_group = 'income'`, and nothing upstream says which is which. So this is a vocabulary an
 * administrator applies to their own chart, never a rule, never derived from an account's name, and
 * never written back to Odoo.
 *
 * ## One category is discovered and nine are not
 *
 * Odoo types income two ways: `income`, which is trading revenue, and `income_other`, which is the
 * gain that is not trading revenue. The second is `other_income` here and needs no administrator,
 * because Odoo classifies it itself in every company and every supported version.
 *
 * Everything an owner actually asks about — whether the money came from goods, services, rent,
 * commission or subscriptions — is `income` in the ledger and indistinguishable there. That is why
 * `discoverable()` returns one category rather than ten.
 *
 * ## Why these ten and not others
 *
 * §37 names the subject and not the vocabulary, so the list is chosen rather than quoted, and it is
 * chosen to be a classification of a chart rather than an opinion about a business. Each entry is a
 * line an owner would recognise in their own profit and loss, and each one is something a chart of
 * accounts actually separates: goods, services, subscriptions (§17's recurring revenue), rent,
 * commission, delivery charged on to customers, other operating income, financial income, Odoo's
 * own other income, and the honest default for an account nobody has classified yet.
 *
 * ## No revenue category is a disclosure boundary
 *
 * §27 names payroll as a permission of its own, which is why `ExpenseCategory::PAYROLL` carries one.
 * Nothing in §26, §27 or §37 asks for the same on the income side, and inventing one would withhold
 * a figure from a reader entitled to it. So every category here declares `permission => null`, and
 * `visibleTo()` returns all ten — written the same way as the expense side so that the day a
 * category does acquire a permission, the figure, the grouped report and the budget all withhold it
 * because the catalogue says so, rather than because somebody remembered three call sites.
 */
final class RevenueCategory
{
    public const PRODUCT_SALES = 'product_sales';

    public const SERVICE_REVENUE = 'service_revenue';

    public const SUBSCRIPTION_REVENUE = 'subscription_revenue';

    public const RENTAL_INCOME = 'rental_income';

    public const COMMISSION = 'commission';

    public const SHIPPING_AND_HANDLING = 'shipping_and_handling';

    public const OTHER_OPERATING_INCOME = 'other_operating_income';

    public const FINANCIAL_INCOME = 'financial_income';

    public const OTHER_INCOME = 'other_income';

    public const OTHER = 'other';

    /**
     * Every category, with its labels and the permission it needs beyond `finance.view`.
     *
     * @return array<string, array{label: string, label_ar: string, permission: ?string, description: string, description_ar: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::PRODUCT_SALES => [
                'label' => 'Product sales',
                'label_ar' => 'مبيعات بضائع',
                'permission' => null,
                'description' => 'Revenue from selling goods.',
                'description_ar' => 'الإيراد الناتج عن بيع البضائع.',
            ],
            self::SERVICE_REVENUE => [
                'label' => 'Service revenue',
                'label_ar' => 'إيرادات خدمات',
                'permission' => null,
                'description' => 'Revenue from work performed rather than goods delivered.',
                'description_ar' => 'الإيراد الناتج عن أعمال مؤدّاة لا بضائع مسلَّمة.',
            ],
            self::SUBSCRIPTION_REVENUE => [
                'label' => 'Subscription revenue',
                'label_ar' => 'إيرادات اشتراكات',
                'permission' => null,
                'description' => 'Revenue recognised from subscriptions and other recurring agreements.',
                'description_ar' => 'الإيراد المثبت من الاشتراكات والاتفاقيات المتكررة الأخرى.',
            ],
            self::RENTAL_INCOME => [
                'label' => 'Rental income',
                'label_ar' => 'إيرادات إيجار',
                'permission' => null,
                'description' => 'Rent charged for premises or equipment.',
                'description_ar' => 'الإيجار المحصَّل على المقار أو المعدات.',
            ],
            self::COMMISSION => [
                'label' => 'Commission',
                'label_ar' => 'عمولات',
                'permission' => null,
                'description' => 'Commission and agency income earned on another party\'s sale.',
                'description_ar' => 'العمولات وإيرادات الوكالة المكتسبة على بيع طرف آخر.',
            ],
            self::SHIPPING_AND_HANDLING => [
                'label' => 'Shipping and handling',
                'label_ar' => 'إيرادات شحن ومناولة',
                'permission' => null,
                'description' => 'Delivery and handling charged on to the customer.',
                'description_ar' => 'رسوم التوصيل والمناولة المحمَّلة على العميل.',
            ],
            self::OTHER_OPERATING_INCOME => [
                'label' => 'Other operating income',
                'label_ar' => 'إيرادات تشغيلية أخرى',
                'permission' => null,
                'description' => 'Trading income that does not fall into a narrower category here.',
                'description_ar' => 'إيراد تشغيلي لا يندرج تحت تصنيف أدق من هذه التصنيفات.',
            ],
            self::FINANCIAL_INCOME => [
                'label' => 'Financial income',
                'label_ar' => 'إيرادات تمويلية',
                'permission' => null,
                'description' => 'Interest earned, exchange gains and other financing income.',
                'description_ar' => 'الفوائد المكتسبة وأرباح الصرف وغيرها من إيرادات التمويل.',
            ],
            self::OTHER_INCOME => [
                'label' => 'Other income',
                'label_ar' => 'إيرادات غير تشغيلية',
                'permission' => null,
                'description' => 'Income Odoo types as other income — gains outside trading, such as the sale of an asset. Odoo classifies these accounts itself, so they need no mapping.',
                'description_ar' => 'الإيراد الذي يصنّفه أودو إيراداً آخر، أي المكاسب خارج النشاط التجاري كبيع أصل. وأودو يصنّف هذه الحسابات بنفسه فلا تحتاج تصنيفاً.',
            ],
            self::OTHER => [
                'label' => 'Unclassified revenue',
                'label_ar' => 'إيرادات غير مصنَّفة',
                'permission' => null,
                'description' => 'Income accounts an administrator has not classified. Not a judgement about the revenue — a statement that nobody has said where it came from.',
                'description_ar' => 'حسابات إيراد لم يصنّفها المسؤول بعد. وليس هذا حكماً على طبيعة الإيراد بل إقرار بأن أحداً لم يحدّد مصدره.',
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
     * One, and that is the point: `income_other` is Odoo's own distinction between trading revenue
     * and everything else, drawn the same way in every company. What the money was actually earned
     * from is not in the ledger at all.
     *
     * @return array<string, list<string>> category => account types
     */
    public static function discoverable(): array
    {
        return [
            self::OTHER_INCOME => ['income_other'],
        ];
    }

    /** Whether only an owner can say which accounts are of this kind. */
    public static function isGivenByHand(string $category): bool
    {
        return $category !== self::OTHER && ! array_key_exists($category, self::discoverable());
    }

    /** The extra permission a category needs, if any. None does today. */
    public static function permissionFor(string $category): ?string
    {
        return self::catalogue()[$category]['permission'] ?? null;
    }

    /**
     * The categories this reader may see, given they already hold `finance.view`.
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
     * Empty today, and not therefore pointless: it is what `FactSource` asks before building the
     * income source, so a category given a permission tomorrow is withheld from a grouped report
     * without anyone editing the source.
     *
     * @return list<string>
     */
    public static function withheldFrom(User $user): array
    {
        return array_values(array_diff(self::all(), self::visibleTo($user)));
    }
}
