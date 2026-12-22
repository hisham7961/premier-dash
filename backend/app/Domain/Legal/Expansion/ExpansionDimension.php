<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

/**
 * The sixteen things an owner compares before operating somewhere new — V4 §19 R19.2.
 *
 * The owner enumerates them, and the list is closed: formation cost, foreign ownership, permitted
 * activities, residence, taxes, reliefs, banking, payment gateways, import and export, domestic and
 * international sales, operating and renewal costs, audit requirements, warehouses and employment,
 * legal restrictions, dissolution, risks. Declared once here, with the shape each one's value takes,
 * because two lists of the same fact is the defect `Lever`'s own docblock warns about — and a dimension that exists in the engine and not in the catalogue is a
 * column no screen can name.
 *
 * ## The shape is part of the declaration
 *
 * A dimension's `shape` says what kind of answer it takes, and the answer decides what an honest
 * cell looks like. `money` takes an amount, a currency and an as-of date, and may be a range.
 * `permission` takes one of four words and never prose — R19.11 is explicit that a foreign-ownership
 * cap must come back as *permitted / capped / not permitted / unknown* rather than a sentence
 * somebody has to read and interpret. `requirement` takes a list of what must be produced and never
 * an outcome: R19.15 forbids this platform saying whether a bank would open an account.
 *
 * A screen built from the shapes draws each dimension the right way without knowing which dimension
 * it is, and — more to the point — an engine that returned prose where a `permission` was declared
 * fails a test rather than reaching a reader.
 *
 * ## What a dimension is NOT
 *
 * It is not a score, and nothing here carries a weight. §19 asks for a comparison, and a comparison
 * of sixteen incommensurable things — a formation cost against a residence rule against a list of
 * risks — has no single number behind it. A platform that published one would be publishing its own
 * opinion of what matters to this business, dressed as arithmetic.
 */
final class ExpansionDimension
{
    // ── The money dimensions ──

    /** What it costs to set the entity up: licence, registration, notarisation, agent fees. */
    public const FORMATION_COST = 'formation_cost';

    /** What it costs to keep it: licence renewal, registered office, filing fees, agent retainer. */
    public const OPERATING_AND_RENEWAL_COSTS = 'operating_and_renewal_costs';

    /** The statutory exit: the steps, what each costs, how long it takes. */
    public const DISSOLUTION = 'dissolution';

    // ── The eligibility dimensions, evaluated against the study's own profile ──

    /** How much of the entity the owner's nationalities may hold. */
    public const FOREIGN_OWNERSHIP = 'foreign_ownership';

    /** Whether the intended activities may be carried on, and under which licence. */
    public const PERMITTED_ACTIVITIES = 'permitted_activities';

    /** Whether the owner may reside, and what the entity has to be for them to. */
    public const RESIDENCE = 'residence';

    /** Whether the profile's turnover, headcount or form crosses a statutory audit threshold. */
    public const AUDIT_REQUIREMENTS = 'audit_requirements';

    // ── The tax dimensions, read from the same approved rules the Tax Center reads ──

    /** What is taxed and at what rate, from the rule versions in force. */
    public const TAXES = 'taxes';

    /** Exemptions, holidays and reduced rates, and what each is conditional on. */
    public const RELIEFS = 'reliefs';

    // ── The requirement dimensions: what must be produced, never whether it would be granted ──

    /** What a bank asks for: documents, minimum balance, residency or substance prerequisites. */
    public const BANKING = 'banking';

    /** What a payment gateway asks for, and which are licensed to operate there at all. */
    public const PAYMENT_GATEWAYS = 'payment_gateways';

    /** Licences, registrations and clearances for bringing goods in and sending them out. */
    public const IMPORT_EXPORT = 'import_export';

    /** What selling at home and abroad requires, against the study's declared markets. */
    public const DOMESTIC_AND_INTERNATIONAL_SALES = 'domestic_and_international_sales';

    /** Premises, warehousing and what employing somebody requires. */
    public const WAREHOUSES_AND_EMPLOYMENT = 'warehouses_and_employment';

    /** Prohibitions and conditions that apply to the business rather than to a transaction. */
    public const LEGAL_RESTRICTIONS = 'legal_restrictions';

    // ── The risk dimension ──

    /** What could go wrong, as potential and never as an imposed penalty. */
    public const RISKS = 'risks';

    /** @var list<string> */
    public const ALL = [
        self::FORMATION_COST,
        self::FOREIGN_OWNERSHIP,
        self::PERMITTED_ACTIVITIES,
        self::RESIDENCE,
        self::TAXES,
        self::RELIEFS,
        self::BANKING,
        self::PAYMENT_GATEWAYS,
        self::IMPORT_EXPORT,
        self::DOMESTIC_AND_INTERNATIONAL_SALES,
        self::OPERATING_AND_RENEWAL_COSTS,
        self::AUDIT_REQUIREMENTS,
        self::WAREHOUSES_AND_EMPLOYMENT,
        self::LEGAL_RESTRICTIONS,
        self::DISSOLUTION,
        self::RISKS,
    ];

    /** @var list<string> */
    private const FROM_RULES = [self::TAXES, self::RELIEFS];

    // ── The shapes a cell's value may take ──

    /** An amount in a currency, as of a date; may be a low/high range. */
    public const MONEY = 'money';

    /** A share, as a decimal percentage. */
    public const PERCENTAGE = 'percentage';

    /** One of {@see self::OUTCOMES}, never prose — R19.11. */
    public const PERMISSION = 'permission';

    /** A list of what must be produced or satisfied. Never an outcome — R19.15. */
    public const REQUIREMENT = 'requirement';

    /** A list of entries, each with a category and a severity — R19.17. */
    public const RISK_LIST = 'risk_list';

    /** @var list<string> */
    public const SHAPES = [self::MONEY, self::PERCENTAGE, self::PERMISSION, self::REQUIREMENT, self::RISK_LIST];

    // ── What an eligibility dimension may answer ──

    public const PERMITTED = 'permitted';

    /** Permitted up to a stated share or under a stated condition. */
    public const CAPPED = 'capped';

    public const NOT_PERMITTED = 'not_permitted';

    /** Nobody has researched it. Not "no restriction" — §4's rule, applied to a comparison cell. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const OUTCOMES = [self::PERMITTED, self::CAPPED, self::NOT_PERMITTED, self::UNKNOWN];

    /**
     * The catalogue a client renders the comparison from.
     *
     * `evaluated` is derived rather than restated: a dimension is evaluated against the study's own
     * profile exactly when its shape is a permission, because those are the four §19 asks be
     * answered against the profile rather than described. Restating it as a flag per entry is how
     * the flag and the shape come to disagree.
     *
     * @return array<string, array{shape: string, group: string, evaluated: bool, en: string, ar: string, note: string, note_ar: string}>
     */
    public static function catalogue(): array
    {
        $out = [];

        foreach (self::specifications() as $key => $spec) {
            $out[$key] = ['evaluated' => $spec['shape'] === self::PERMISSION, ...$spec];
        }

        return $out;
    }

    /**
     * Whether a dimension is answered by the approved rules of the place instead of by a researched
     * cell. There is one list of tax rates on this platform, and it is not the advisor's.
     */
    public static function isReadFromRules(string $key): bool
    {
        return in_array($key, self::FROM_RULES, true);
    }

    /** Whether a key is one of the sixteen. */
    public static function known(string $key): bool
    {
        return in_array($key, self::ALL, true);
    }

    /** The shape a dimension's value takes, or null for a key that is not one of the sixteen. */
    public static function shapeOf(string $key): ?string
    {
        return self::specifications()[$key]['shape'] ?? null;
    }

    /**
     * The dimensions answered against the study's own profile rather than described in general.
     *
     * @return list<string>
     */
    public static function evaluated(): array
    {
        return array_values(array_keys(array_filter(
            self::catalogue(),
            static fn (array $spec): bool => $spec['evaluated'],
        )));
    }

    /**
     * Every dimension, with its shape, its group and what it is for in both languages.
     *
     * The `note` on each is the thing a reader needs to know BEFORE reading the cell, which is
     * usually what the cell is not: that a banking requirement is not an approval, that a risk is
     * potential, that a tax rate holds under conditions the cell names.
     *
     * @return array<string, array{shape: string, group: string, en: string, ar: string, note: string, note_ar: string}>
     */
    private static function specifications(): array
    {
        return [
            self::FORMATION_COST => [
                'shape' => self::MONEY,
                'group' => 'cost',
                'en' => 'Formation cost',
                'ar' => 'تكلفة التأسيس',
                'note' => 'Itemised, with an as-of date per item. A total is only as current as its oldest item.',
                'note_ar' => 'مفصَّلة ببنودها، ولكل بند تاريخ سريان. والإجمالي لا يكون أحدث من أقدم بنوده.',
            ],
            self::FOREIGN_OWNERSHIP => [
                'shape' => self::PERMISSION,
                'group' => 'eligibility',
                'en' => 'Foreign ownership',
                'ar' => 'الملكية الأجنبية',
                'note' => 'Answered against the owner nationalities and the intended share this study declares.',
                'note_ar' => 'يُجاب عنها بحسب جنسيات المالك ونسبة الملكية المقصودة المذكورة في هذه الدراسة.',
            ],
            self::PERMITTED_ACTIVITIES => [
                'shape' => self::PERMISSION,
                'group' => 'eligibility',
                'en' => 'Permitted activities',
                'ar' => 'الأنشطة المسموح بها',
                'note' => 'Answered against the activities this study intends, not against every activity there is.',
                'note_ar' => 'يُجاب عنها بحسب الأنشطة التي تقصدها هذه الدراسة، لا بحسب كل نشاط ممكن.',
            ],
            self::RESIDENCE => [
                'shape' => self::PERMISSION,
                'group' => 'eligibility',
                'en' => 'Residence',
                'ar' => 'الإقامة',
                'note' => 'Whether residence is available through this entity form, and on what condition.',
                'note_ar' => 'هل تتاح الإقامة عبر هذا الشكل القانوني، وبأي شرط.',
            ],
            self::TAXES => [
                'shape' => self::PERCENTAGE,
                'group' => 'tax',
                'en' => 'Taxes',
                'ar' => 'الضرائب',
                'note' => 'The rates the approved rules state, as the tax pages read them. Not what this company would pay.',
                'note_ar' => 'النسب التي تنصّ عليها القواعد المعتمدة، كما تقرؤها صفحات الضريبة. وليست ما ستدفعه هذه الشركة.',
            ],
            self::RELIEFS => [
                'shape' => self::REQUIREMENT,
                'group' => 'tax',
                'en' => 'Reliefs and exemptions',
                'ar' => 'الإعفاءات والحوافز',
                'note' => 'What each relief is conditional on, which is the part that decides whether it applies here.',
                'note_ar' => 'شروط كل إعفاء، وهي الجزء الذي يقرّر هل ينطبق هنا أم لا.',
            ],
            self::BANKING => [
                'shape' => self::REQUIREMENT,
                'group' => 'operations',
                'en' => 'Banking',
                'ar' => 'الخدمات المصرفية',
                'note' => 'What a bank asks for. Never whether one would open an account: nobody here can know that.',
                'note_ar' => 'ما يطلبه البنك. وليس هل سيفتح حساباً: فلا أحد هنا يعلم ذلك.',
            ],
            self::PAYMENT_GATEWAYS => [
                'shape' => self::REQUIREMENT,
                'group' => 'operations',
                'en' => 'Payment gateways',
                'ar' => 'بوابات الدفع',
                'note' => 'Which are licensed to operate there and what each asks for. Never an approval.',
                'note_ar' => 'أيُّها مرخَّص للعمل هناك وما يطلبه كلٌّ منها. وليس قراراً بالقبول.',
            ],
            self::IMPORT_EXPORT => [
                'shape' => self::REQUIREMENT,
                'group' => 'trade',
                'en' => 'Import and export',
                'ar' => 'الاستيراد والتصدير',
                'note' => 'Worked out against the target markets this study declares, and names the market behind each item.',
                'note_ar' => 'تُحسب بحسب الأسواق المستهدفة في هذه الدراسة، وتسمّي السوق وراء كل بند.',
            ],
            self::DOMESTIC_AND_INTERNATIONAL_SALES => [
                'shape' => self::REQUIREMENT,
                'group' => 'trade',
                'en' => 'Selling at home and abroad',
                'ar' => 'البيع محلياً ودولياً',
                'note' => 'Changes when the target markets change, which is why the markets are part of the study.',
                'note_ar' => 'تتغيّر بتغيّر الأسواق المستهدفة، ولهذا كانت الأسواق جزءاً من الدراسة.',
            ],
            self::OPERATING_AND_RENEWAL_COSTS => [
                'shape' => self::MONEY,
                'group' => 'cost',
                'en' => 'Operating and renewal costs',
                'ar' => 'تكاليف التشغيل والتجديد',
                'note' => 'Per year, itemised. A figure with no as-of date is not published as current.',
                'note_ar' => 'سنوياً ومفصَّلة. والرقم بلا تاريخ سريان لا يُعرض على أنه حديث.',
            ],
            self::AUDIT_REQUIREMENTS => [
                'shape' => self::PERMISSION,
                'group' => 'eligibility',
                'en' => 'Audit requirements',
                'ar' => 'متطلبات التدقيق',
                'note' => 'Whether this study\'s own turnover, headcount or form crosses the statutory threshold.',
                'note_ar' => 'هل تتجاوز إيرادات هذه الدراسة أو عدد موظفيها أو شكلها القانوني الحدَّ النظامي.',
            ],
            self::WAREHOUSES_AND_EMPLOYMENT => [
                'shape' => self::REQUIREMENT,
                'group' => 'operations',
                'en' => 'Premises and employment',
                'ar' => 'المقار والتوظيف',
                'note' => 'What premises, warehousing and employing somebody require of the entity.',
                'note_ar' => 'ما تتطلبه المقار والتخزين وتوظيف العاملين من الكيان.',
            ],
            self::LEGAL_RESTRICTIONS => [
                'shape' => self::REQUIREMENT,
                'group' => 'eligibility',
                'en' => 'Legal restrictions',
                'ar' => 'القيود القانونية',
                'note' => 'Prohibitions and conditions on the business itself, as against on any one transaction.',
                'note_ar' => 'المحظورات والشروط على المنشأة نفسها، لا على معاملة بعينها.',
            ],
            self::DISSOLUTION => [
                'shape' => self::MONEY,
                'group' => 'cost',
                'en' => 'Dissolution',
                'ar' => 'التصفية',
                'note' => 'The statutory exit steps with their cost and expected duration. Unresearched reads as unknown.',
                'note_ar' => 'خطوات الخروج النظامية بتكلفتها ومدتها المتوقعة. وما لم يُبحث يُقرأ مجهولاً.',
            ],
            self::RISKS => [
                'shape' => self::RISK_LIST,
                'group' => 'risk',
                'en' => 'Risks',
                'ar' => 'المخاطر',
                'note' => 'Potential, always. Not an imposed penalty and not the result of any live check. An amount is given only where an approved rule states one.',
                'note_ar' => 'محتملة دائماً. وليست غرامةً مفروضة ولا نتيجة أي فحص مباشر. ولا يُذكر مبلغ إلا حيث تنصّ عليه قاعدة معتمدة.',
            ],
        ];
    }
}
