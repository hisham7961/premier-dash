<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf;

/**
 * The thirteen assumptions V3 §36 names, and an honest answer for each about whether this
 * platform can model it.
 *
 * §36 lists what an owner should be able to vary: selling price, discount, sales volume, purchase
 * cost, exchange rates, operating expenses, tax, inventory purchasing, subscription price,
 * subscription growth, subscription churn, customer payment delay, supplier payment changes. Five of
 * those are arithmetic over figures this ledger already measures. The rest need a source this
 * platform either does not have or does not yet read, and §58 is explicit about what to do then:
 * *"Never invent unsupported Odoo capabilities."*
 *
 * So every one of the thirteen is declared here, each with what it would multiply and the reason it
 * is or is not modelled. A lever that cannot be modelled is **refused by name** when a request asks
 * for it, and listed on every payload with its reason, rather than being accepted and quietly
 * ignored — an assumption somebody entered and the server dropped is the worst of the three possible
 * behaviours, because the number that comes back looks like an answer.
 *
 * ## Why they are all percentages
 *
 * Every lever is a relative change to a measured figure, and the figure it changes is in the
 * reporting currency over the chosen period. An absolute lever ("sell 400 more units") would need a
 * unit price to turn into money, and a period's revenue divided by its quantity is an average that
 * hides the mix. A percentage says exactly what it means against any mix: revenue up a tenth is
 * revenue up a tenth.
 */
final class Lever
{
    // Modelled: arithmetic over figures the ledger measures.

    /** Every selling price moves by this much; volume is held unless its own lever says otherwise. */
    public const SELLING_PRICE = 'selling_price';

    /** Discount given away, as a share of revenue. A rise here takes revenue down. */
    public const DISCOUNT = 'discount';

    /** How much is sold. Moves revenue and cost of sales together. */
    public const SALES_VOLUME = 'sales_volume';

    /** What the business pays for what it sells. Moves cost of sales alone. */
    public const PURCHASE_COST = 'purchase_cost';

    /** Operating expenses, the ones outside cost of sales. */
    public const OPERATING_EXPENSES = 'operating_expenses';

    // Declared and not modelled, each for a stated reason.

    /** Needs the currency mix of the period's revenue, which no figure here publishes yet. */
    public const EXCHANGE_RATE = 'exchange_rate';

    /** Charged by approved rules on one legal entity, so the legal simulator works it out. */
    public const TAX = 'tax';

    /** Changes stock and cash rather than a period's profit; the forecast is §35's, not this. */
    public const INVENTORY_PURCHASING = 'inventory_purchasing';

    /** Needs §17's subscription source, which most Odoo deployments do not expose. */
    public const SUBSCRIPTION_PRICE = 'subscription_price';

    /** The same source, and a count of active subscriptions nobody may infer from invoices. */
    public const SUBSCRIPTION_GROWTH = 'subscription_growth';

    /** The same again: churn cannot be read from a ledger that does not record a subscription. */
    public const SUBSCRIPTION_CHURN = 'subscription_churn';

    /** A timing assumption: it moves cash between buckets and leaves profit alone. §35's engine. */
    public const CUSTOMER_PAYMENT_DELAY = 'customer_payment_delay';

    /** The same, on the other side. This platform does not measure when the business pays. */
    public const SUPPLIER_PAYMENT_DELAY = 'supplier_payment_delay';

    /** Every lever §36 names, modelled or not, in the order §36 names them. */
    public const ALL = [
        self::SELLING_PRICE,
        self::DISCOUNT,
        self::SALES_VOLUME,
        self::PURCHASE_COST,
        self::EXCHANGE_RATE,
        self::OPERATING_EXPENSES,
        self::TAX,
        self::INVENTORY_PURCHASING,
        self::SUBSCRIPTION_PRICE,
        self::SUBSCRIPTION_GROWTH,
        self::SUBSCRIPTION_CHURN,
        self::CUSTOMER_PAYMENT_DELAY,
        self::SUPPLIER_PAYMENT_DELAY,
    ];

    /** The ones a request may carry, because the arithmetic behind them is real. */
    public const MODELLED = [
        self::SELLING_PRICE,
        self::DISCOUNT,
        self::SALES_VOLUME,
        self::PURCHASE_COST,
        self::OPERATING_EXPENSES,
    ];

    /** The widest a single assumption may be, either way, in per cent. */
    public const LIMIT = 500;

    public static function modelled(string $lever): bool
    {
        return in_array($lever, self::MODELLED, true);
    }

    /** What a lever touches, in the other language. */
    private const TOUCHES_AR = [
        'revenue' => 'الإيراد',
        'revenue and cost of sales' => 'الإيراد وتكلفة المبيعات',
        'cost of sales' => 'تكلفة المبيعات',
        'operating expenses' => 'المصروفات التشغيلية',
        'cash flow, not profit' => 'التدفق النقدي لا الربح',
        'nothing yet' => 'لا شيء بعد',
        'nothing here' => 'لا شيء هنا',
    ];

    /**
     * What each lever is, what it touches, and why it is or is not modelled.
     *
     * The `modelled` flag is read from {@see Lever::MODELLED} rather than repeated here. Two lists
     * that can disagree is a defect waiting for the first lever to move, and the one that would
     * follow is the worst kind: a lever the validator accepts and the arithmetic ignores.
     *
     * @return array<string, array{group: string, touches: string, touches_ar: string, en: string, ar: string, modelled: bool, reason: string|null, reason_ar: string|null}>
     */
    public static function catalogue(): array
    {
        $levers = self::specifications();

        foreach ($levers as $key => $spec) {
            $levers[$key] = ['modelled' => self::modelled($key), 'touches_ar' => self::TOUCHES_AR[$spec['touches']], ...$spec];
        }

        return $levers;
    }

    /**
     * @return array<string, array{group: string, touches: string, en: string, ar: string, reason: string|null, reason_ar: string|null}>
     */
    private static function specifications(): array
    {
        return [
            self::SELLING_PRICE => [
                'group' => 'revenue',
                'touches' => 'revenue',
                'en' => 'Selling price',
                'ar' => 'سعر البيع',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::DISCOUNT => [
                'group' => 'revenue',
                'touches' => 'revenue',
                'en' => 'Discount given',
                'ar' => 'الخصم الممنوح',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::SALES_VOLUME => [
                'group' => 'revenue',
                'touches' => 'revenue and cost of sales',
                'en' => 'Sales volume',
                'ar' => 'حجم المبيعات',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::PURCHASE_COST => [
                'group' => 'cost',
                'touches' => 'cost of sales',
                'en' => 'Purchase cost',
                'ar' => 'تكلفة الشراء',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::EXCHANGE_RATE => [
                'group' => 'currency',
                'touches' => 'nothing yet',
                'en' => 'Exchange rates',
                'ar' => 'أسعار الصرف',
                'reason' => 'A rate assumption changes only the part of a period that was invoiced '
                    .'in another currency, and no figure here publishes that split yet. Applying it '
                    .'to the whole period would move money that never left this currency.',
                'reason_ar' => 'افتراض سعر الصرف لا يغيّر إلا ما فُوتر بعملة أخرى من المدة، ولا '
                    .'يُنشر هنا بعدُ هذا التقسيم. وتطبيقه على المدة كلها يحرّك مالاً لم يغادر هذه '
                    .'العملة أصلاً.',
            ],
            self::OPERATING_EXPENSES => [
                'group' => 'expense',
                'touches' => 'operating expenses',
                'en' => 'Operating expenses',
                'ar' => 'المصروفات التشغيلية',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::TAX => [
                'group' => 'tax',
                'touches' => 'nothing yet',
                'en' => 'Tax assumptions',
                'ar' => 'افتراضات الضريبة',
                'reason' => 'Tax is charged on one legal entity under the rules in force where it is, '
                    .'and is not a percentage to be supposed here. The tax and compliance simulator '
                    .'in the legal centre works out the tax on a simulated profit from approved '
                    .'rules, and shows what would be left after it.',
                'reason_ar' => 'تُفرض الضريبة على كيان قانوني واحد بموجب القواعد النافذة حيث هو، وليست '
                    .'نسبةً تُفترض هنا. ومحاكي الضرائب والامتثال في المركز القانوني يحسب الضريبة على '
                    .'الربح المحاكى من قواعد معتمدة، ويعرض ما يبقى بعدها.',
            ],
            self::INVENTORY_PURCHASING => [
                'group' => 'inventory',
                'touches' => 'nothing here',
                'en' => 'Inventory purchasing',
                'ar' => 'مشتريات المخزون',
                'reason' => 'Buying more stock changes cash and the warehouse, not the profit of a '
                    .'period that has already happened: cost of sales follows what was sold. The '
                    .'cash side of a purchasing change belongs to the cash flow forecast, and what '
                    .'to buy belongs to Smart Reorder.',
                'reason_ar' => 'شراء مزيد من المخزون يغيّر النقد والمستودع لا ربح مدة انقضت: فتكلفة '
                    .'المبيعات تتبع ما بِيع. والجانب النقدي لتغيّر الشراء يخصّ توقّع التدفق النقدي، '
                    .'وما يُشترى يخصّ إعادة الطلب الذكية.',
            ],
            self::SUBSCRIPTION_PRICE => [
                'group' => 'subscription',
                'touches' => 'nothing yet',
                'en' => 'Subscription price',
                'ar' => 'سعر الاشتراك',
                'reason' => 'Needs a subscription source in Odoo. Where none is installed there is '
                    .'nothing to re-price, and a subscription may never be inferred from repeated '
                    .'invoices. Its invoices are already in the revenue above.',
                'reason_ar' => 'يلزمه مصدر اشتراكات في أودو. وحيث لا مصدر مثبّت فلا شيء يُعاد '
                    .'تسعيره، ولا يجوز استنتاج اشتراك من تكرار الفواتير. وفواتيره مدرجة أصلاً في '
                    .'الإيراد أعلاه.',
            ],
            self::SUBSCRIPTION_GROWTH => [
                'group' => 'subscription',
                'touches' => 'nothing yet',
                'en' => 'Subscription growth',
                'ar' => 'نمو الاشتراكات',
                'reason' => 'The same source, and a count of active subscriptions to grow. Neither '
                    .'exists unless Odoo holds one.',
                'reason_ar' => 'المصدر نفسه، مع عدد اشتراكات نشطة لينمو. ولا وجود لأيٍّ منهما ما لم '
                    .'يحتفظ أودو به.',
            ],
            self::SUBSCRIPTION_CHURN => [
                'group' => 'subscription',
                'touches' => 'nothing yet',
                'en' => 'Subscription churn',
                'ar' => 'تسرّب الاشتراكات',
                'reason' => 'Churn is a rate of subscriptions ending, and a ledger that does not '
                    .'record a subscription cannot record one ending.',
                'reason_ar' => 'التسرّب معدّل انتهاء اشتراكات، والقيود التي لا تسجّل اشتراكاً لا '
                    .'تستطيع تسجيل انتهائه.',
            ],
            self::CUSTOMER_PAYMENT_DELAY => [
                'group' => 'timing',
                'touches' => 'cash flow, not profit',
                'en' => 'Customer payment delay',
                'ar' => 'تأخّر سداد العملاء',
                'reason' => 'A timing assumption moves cash between dates and leaves profit exactly '
                    .'where it was. The cash flow forecast already answers it: ask for the expected '
                    .'basis and the optimistic or conservative scenario, which are measured from '
                    .'this company\'s own settled invoices rather than assumed.',
                'reason_ar' => 'افتراض التوقيت ينقل النقد بين التواريخ ويترك الربح كما هو. وتوقّع '
                    .'التدفق النقدي يجيب عنه أصلاً: اطلب الأساس المتوقَّع والسيناريو المتفائل أو '
                    .'المتحفّظ، وهما مقاسان من فواتير الشركة المسدَّدة لا مفترَضان.',
            ],
            self::SUPPLIER_PAYMENT_DELAY => [
                'group' => 'timing',
                'touches' => 'cash flow, not profit',
                'en' => 'Supplier payment timing',
                'ar' => 'توقيت سداد الموردين',
                'reason' => 'Also timing, and this platform does not measure when the business pays '
                    .'its own bills. The cash flow forecast dates every outflow on the day it falls '
                    .'due and says so, which is the prudent direction.',
                'reason_ar' => 'توقيت أيضاً، وهذه المنصّة لا تقيس متى تسدّد المنشأة مطالباتها. '
                    .'وتوقّع التدفق النقدي يؤرّخ كل مدفوع بيوم استحقاقه ويصرّح بذلك، وهو الاتجاه '
                    .'المتحفّظ.',
            ],
        ];
    }

    /** @return array<string, string> lever key → English label */
    public static function labels(): array
    {
        return array_map(static fn (array $spec): string => $spec['en'], self::catalogue());
    }
}
