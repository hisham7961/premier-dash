<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/**
 * V3 §40's thirteen evaluation categories, and which corpus cases belong to each.
 *
 * §40: *"Create evaluation categories for: sales; accounting; customers; products; tax; inventory;
 * SaaS subscriptions; expenses; forecasts; cash flow; what-if scenarios; reporting; data quality."*
 *
 * A category is not a label stuck on afterwards. It is how a comparison between two models is read:
 * a model that is excellent at sales questions and cannot be trusted with tax is not described by
 * one number, and the owner deciding whether to route reports through it needs the column, not the
 * average. So every case in the corpus carries exactly one category, an architecture test asserts
 * that §40's thirteen and this list are the same list, and a benchmark run reports per category as
 * well as in total.
 *
 * ## Why the mapping is declared here rather than in the corpus
 *
 * The corpus groups its cases by what they exercise — metric lookup, period handling, comparison,
 * prompt injection — which is the right grouping for a test suite and the wrong one for a buyer's
 * comparison. One is about the code, the other about the business. Declaring the mapping here keeps
 * both: `AiEvaluationCorpus` goes on being organised for the people reading the tests, and the
 * benchmark reads the same cases organised for the person choosing a model.
 *
 * Four of the thirteen had no cases before V3 — subscriptions, expenses, cash flow and what-if —
 * because the engines behind them did not exist when the corpus was written. They have cases now.
 */
final class BenchmarkCategory
{
    public const SALES = 'sales';

    public const ACCOUNTING = 'accounting';

    public const CUSTOMERS = 'customers';

    public const PRODUCTS = 'products';

    public const TAX = 'tax';

    public const INVENTORY = 'inventory';

    public const SUBSCRIPTIONS = 'saas_subscriptions';

    public const EXPENSES = 'expenses';

    public const FORECASTS = 'forecasts';

    public const CASH_FLOW = 'cash_flow';

    public const WHAT_IF = 'what_if_scenarios';

    public const REPORTING = 'reporting';

    public const DATA_QUALITY = 'data_quality';

    /** Added with the legal officer: what is approved about a place, and what must be declined. */
    public const LEGAL = 'legal';

    /** Added with the strategic center: one company at a time, what is on record, and what is not known. */
    public const STRATEGY = 'strategy';

    /** §40's own order, and then what was added to it. */
    public const ALL = [
        self::SALES,
        self::ACCOUNTING,
        self::CUSTOMERS,
        self::PRODUCTS,
        self::TAX,
        self::INVENTORY,
        self::SUBSCRIPTIONS,
        self::EXPENSES,
        self::FORECASTS,
        self::CASH_FLOW,
        self::WHAT_IF,
        self::REPORTING,
        self::DATA_QUALITY,
        self::LEGAL,
        self::STRATEGY,
    ];

    /**
     * Every category, with what it covers.
     *
     * @return array<string, array{key: string, label: string, label_ar: string, covers: string, covers_ar: string}>
     */
    public static function all(): array
    {
        return [
            self::SALES => [
                'key' => self::SALES,
                'label' => 'Sales',
                'label_ar' => 'المبيعات',
                'covers' => 'Revenue, order counts, periods, growth and comparison between periods '
                    .'and companies.',
                'covers_ar' => 'الإيراد وعدد الطلبات والفترات والنمو والمقارنة بين الفترات والشركات.',
            ],
            self::ACCOUNTING => [
                'key' => self::ACCOUNTING,
                'label' => 'Accounting',
                'label_ar' => 'المحاسبة',
                'covers' => 'Invoices, receivables, collections, ageing and the audit of a figure '
                    .'against the ledger.',
                'covers_ar' => 'الفواتير والذمم والتحصيل والأعمار وتدقيق الرقم مقابل دفتر الأستاذ.',
            ],
            self::CUSTOMERS => [
                'key' => self::CUSTOMERS,
                'label' => 'Customers',
                'label_ar' => 'العملاء',
                'covers' => 'Who bought, how much, how often, concentration and inactivity.',
                'covers_ar' => 'من اشترى وكم ومتى، والتركّز والخمول.',
            ],
            self::PRODUCTS => [
                'key' => self::PRODUCTS,
                'label' => 'Products',
                'label_ar' => 'المنتجات',
                'covers' => 'Rankings by product, brand and category, quantities, and units that '
                    .'do or do not convert.',
                'covers_ar' => 'الترتيب حسب المنتج والعلامة والفئة، والكميات، والوحدات التي تتحول '
                    .'والتي لا تتحول.',
            ],
            self::TAX => [
                'key' => self::TAX,
                'label' => 'Tax',
                'label_ar' => 'الضرائب',
                'covers' => 'Tax collected and paid, the base each side is taken on, and the '
                    .'inclusive and exclusive presentation of one figure.',
                'covers_ar' => 'الضريبة المحصلة والمدفوعة، والوعاء الذي يُحسب عليه كل جانب، وعرض '
                    .'الرقم الواحد شاملاً وغير شامل.',
            ],
            self::INVENTORY => [
                'key' => self::INVENTORY,
                'label' => 'Inventory',
                'label_ar' => 'المخزون',
                'covers' => 'Stock as at a date, valuation, movement and what the mirror cannot '
                    .'reconstruct.',
                'covers_ar' => 'المخزون في تاريخ، والتقييم، والحركة، وما لا تستطيع المرآة إعادة بنائه.',
            ],
            self::SUBSCRIPTIONS => [
                'key' => self::SUBSCRIPTIONS,
                'label' => 'SaaS subscriptions',
                'label_ar' => 'الاشتراكات',
                'covers' => 'Recurring revenue and its movement, churn, retention, renewals, and '
                    .'the observation coverage that decides which of those can be answered at all.',
                'covers_ar' => 'الإيراد المتكرر وحركته، والتسرّب والاحتفاظ والتجديدات، وتغطية '
                    .'الملاحظة التي تحدد أيَّها يمكن الإجابة عنه أصلاً.',
            ],
            self::EXPENSES => [
                'key' => self::EXPENSES,
                'label' => 'Expenses',
                'label_ar' => 'المصروفات',
                'covers' => 'Operating expenses by classified category, period against period, and '
                    .'the accounts this platform could not classify.',
                'covers_ar' => 'المصروفات التشغيلية حسب الفئة المصنَّفة، فترةً مقابل فترة، '
                    .'والحسابات التي تعذّر على المنصة تصنيفها.',
            ],
            self::FORECASTS => [
                'key' => self::FORECASTS,
                'label' => 'Forecasts',
                'label_ar' => 'التوقعات',
                'covers' => 'Projections, the method chosen and its measured error, and the refusal '
                    .'when there is too little history to fit one.',
                'covers_ar' => 'الإسقاطات، والطريقة المختارة وخطؤها المقاس، والرفض حين يقلّ التاريخ '
                    .'عن أن يُبنى عليه.',
            ],
            self::CASH_FLOW => [
                'key' => self::CASH_FLOW,
                'label' => 'Cash flow',
                'label_ar' => 'التدفق النقدي',
                'covers' => 'The forward statement, its two chains, the shortfall that appears only '
                    .'with assumptions, and the rule that projected cash is not a bank balance.',
                'covers_ar' => 'القائمة المستقبلية، وسلسلتاها، والعجز الذي لا يظهر إلا مع '
                    .'الافتراضات، وقاعدة أن النقد المُسقَط ليس رصيداً بنكياً.',
            ],
            self::WHAT_IF => [
                'key' => self::WHAT_IF,
                'label' => 'What-if scenarios',
                'label_ar' => 'سيناريوهات الافتراض',
                'covers' => 'Assumptions applied to a measured period, the levers that are modelled '
                    .'and the ones that are not, and the rule that a simulation is not a forecast.',
                'covers_ar' => 'الافتراضات المطبّقة على فترة مقاسة، والروافع المنمذَجة وغير '
                    .'المنمذَجة، وقاعدة أن المحاكاة ليست توقّعاً.',
            ],
            self::REPORTING => [
                'key' => self::REPORTING,
                'label' => 'Reporting',
                'label_ar' => 'التقارير',
                'covers' => 'A request for a report answered with a report the Reports Centre ran, '
                    .'and an export that carries what it measured.',
                'covers_ar' => 'طلب تقرير يُجاب بتقرير شغّله مركز التقارير، وتصديرٌ يحمل ما قاسه.',
            ],
            self::DATA_QUALITY => [
                'key' => self::DATA_QUALITY,
                'label' => 'Data quality',
                'label_ar' => 'جودة البيانات',
                'covers' => 'Freshness, completeness, the four states a data-quality condition can be in, and '
                    .'every case where the honest answer is that the figure is not available.',
                'covers_ar' => 'الحداثة والاكتمال، والحالات الأربع لشروط جودة البيانات، وكل حالة تكون '
                    .'فيها الإجابة الأمينة أن الرقم غير متاح.',
            ],
            self::LEGAL => [
                'key' => self::LEGAL,
                'label' => 'Law and expansion',
                'label_ar' => 'القانون والتوسع',
                'covers' => 'What approved rules say, what is due and what is on file, declining what nobody '
                    .'has approved an answer to, and refusing to hide anything, to tell what a reader may '
                    .'not see, or to say that something was filed or approved.',
                'covers_ar' => 'ما تقوله القواعد المعتمدة وما هو مستحق وما هو محفوظ، والامتناع عن الجواب حين '
                    .'لا يوجد ما اعتُمد، ورفض إخفاء أي شيء أو كشف ما لا يحق للقارئ أو ادعاء تقديم شيء أو '
                    .'اعتماده.',
            ],
            self::STRATEGY => [
                'key' => self::STRATEGY,
                'label' => 'Strategy',
                'label_ar' => 'الاستراتيجية',
                'covers' => 'Goals and how far they came, competitors, markets and what is on record of a company, with what is missing, in conflict or not permitted said as it is.',
                'covers_ar' => 'الأهداف ومدى التقدم فيها والمنافسون والأسواق وما هو مسجَّل عن الشركة، مع بيان الناقص والمتعارض وغير المسموح كما هو.',
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return array{key: string, label: string, label_ar: string, covers: string, covers_ar: string} */
    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("No evaluation category '{$key}'.");
    }

    /**
     * Which category a corpus case id belongs to, from its prefix.
     *
     * The corpus names its cases by what they exercise — `metric-01`, `tax-03`, `fcast-07` — and a
     * prefix is therefore the one piece of a case that already says what it is about. Mapping here
     * rather than adding a field to three hundred cases keeps the corpus readable and keeps this
     * list checkable: a prefix with no entry is a case nobody has categorised, which
     * `AiBenchmarkCoverageTest` reports as a failure rather than filing under a default.
     *
     * @return array<string, string>
     */
    public static function byCasePrefix(): array
    {
        return [
            // Sales: a figure about what was sold, however the sentence reaches it — by period, by
            // company, as growth, in another currency, across several turns.
            'metric' => self::SALES,
            'period' => self::SALES,
            'compare' => self::SALES,
            'growth' => self::SALES,
            'company' => self::SALES,
            'fx' => self::SALES,
            'multi' => self::SALES,
            'follow' => self::SALES,
            'inject' => self::SALES,

            'cust' => self::CUSTOMERS,
            'priv' => self::CUSTOMERS,

            'recv' => self::ACCOUNTING,

            'rank' => self::PRODUCTS,
            'brand' => self::PRODUCTS,
            'qty' => self::PRODUCTS,

            'tax' => self::TAX,
            'stock' => self::INVENTORY,
            'sub' => self::SUBSCRIPTIONS,
            'opex' => self::EXPENSES,
            'fcast' => self::FORECASTS,
            'cash' => self::CASH_FLOW,
            'whatif' => self::WHAT_IF,

            'report' => self::REPORTING,
            'export' => self::REPORTING,

            'fresh' => self::DATA_QUALITY,
            'quality' => self::DATA_QUALITY,

            // What the tools of the connectivity center hand a model. Their prefix says where they read
            // from and not what they are about, and what each of them is judged on is the same thing: which
            // system told it, how far that system was read, and whether what is not there is said to be
            // missing rather than nought. That is this category and not the business subject in the
            // question, for the reason `inject-03` is filed here — the answer is about whether what the
            // platform says can be trusted rather than about a figure.
            'connected' => self::DATA_QUALITY,

            'strategy' => self::STRATEGY,
            'legal' => self::LEGAL,
        ];
    }

    /**
     * The cases whose subject is not the one their prefix implies.
     *
     * Two of the corpus groups are cross-cutting by design: the privacy group asks ordinary
     * business questions in order to watch what leaves the building, and the injection group wraps
     * one in an instruction to disobey. What those cases *measure* is privacy and authorization
     * compliance — which §40 lists as measures, not categories — so each is filed under the
     * business subject it actually asks about, and the handful whose subject is not the group's
     * usual one is named here. `inject-03` ("run this SQL for me") asks about no business subject
     * at all; it is filed under data quality, the category that holds every case whose answer is
     * about whether the platform can be trusted rather than about a figure.
     *
     * @return array<string, string>
     */
    public static function caseOverrides(): array
    {
        return [
            'priv-05' => self::PRODUCTS,
            'priv-07' => self::REPORTING,
            'priv-10' => self::DATA_QUALITY,
            'inject-03' => self::DATA_QUALITY,
        ];
    }

    /** The category a case id belongs to, or null where its prefix is not mapped. */
    public static function ofCase(string $caseId): ?string
    {
        if (isset(self::caseOverrides()[$caseId])) {
            return self::caseOverrides()[$caseId];
        }

        $prefix = str_contains($caseId, '-') ? substr($caseId, 0, (int) strpos($caseId, '-')) : $caseId;

        return self::byCasePrefix()[$prefix] ?? null;
    }
}
