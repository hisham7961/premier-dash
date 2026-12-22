<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

/**
 * The twelve decisions §20 names, and an honest answer for each about whether this platform can
 * model it — V4 R20.2.
 *
 * The owner enumerated twelve things they want to study before doing: growing sales, forming a
 * company, opening a branch, adding an activity, entering a market, moving activity or revenue
 * between companies, importing products, selling SaaS abroad, hiring in a new country, distributing
 * dividends, changing legal or tax structure, and crossing a registration threshold. Every one of
 * them is declared here. Three of them can be answered from rules and figures this platform actually
 * holds. Nine cannot, and each says why in both languages.
 *
 * ## Why this is shaped exactly like `Lever`
 *
 * `Lever` (in `Domain\Intelligence\WhatIf`) declares thirteen V3 assumptions, marks five as
 * modelled, and derives the `modelled` flag of its catalogue from that one list rather than
 * repeating it per entry. The reason is in its own docblock and it is the reason here: two lists
 * that can disagree is a defect waiting for the first entry to move, and the one that follows is
 * the worst available — a scenario type the validator accepts and the arithmetic ignores. R20.2
 * asks for the same guarantee in the same words, so it is the same construction.
 *
 * An unmodelled type is **refused by name**, with what is missing, rather than accepted and
 * quietly answered with empty blocks. §35: unknown is not compliant and missing is not zero. A
 * scenario that came back with no obligations because nobody has written the rules is
 * indistinguishable, on a screen, from one that came back with no obligations because there are
 * none.
 *
 * ## Why only three are modelled, and what it would take to move a fourth
 *
 * A type is modelled when this platform can reach its answer from **approved rule versions it holds
 * and figures it measures**, and from nothing else. The nine that are not each need a class of data
 * the repository does not contain: entity forms with formation-cost schedules, branch-versus-
 * subsidiary treatment, activity licence catalogues, nexus tests, intercompany records, HS tariff
 * taxonomies, digital-services place-of-supply rules, payroll and employer contribution tables,
 * entity-form conversion treatment. Each of those is an approved rule pack somebody has yet to
 * write, or a mirror table Odoo does not expose — not a missing function here.
 *
 * So the reasons below name the missing input rather than promising a later release, because the
 * work to move one of these is curation and sign-off, not code. §34: a country added is not a
 * country certified, and an interface implemented over absent rules is not a capability.
 */
final class LegalScenarioType
{
    // ── Modelled: answerable from approved rules this platform holds ──────────────────────────

    /**
     * Sales rise, and what that does to statutory liability and to the registration thresholds.
     *
     * The financial half is V3's `sales_volume`, `selling_price` and `discount` levers over
     * measured revenue; the legal half is where the simulated turnover lands against the
     * registration thresholds in force. Both halves are real, which is why this one is modelled.
     */
    public const SALES_GROWTH = 'sales_growth';

    /**
     * Crossing a registration threshold: the limit, the measure against it, and what follows.
     *
     * The limit comes from an approved `registration_threshold` rule and the measure from the
     * entity's own books, which is the comparison `ThresholdPosition` already makes for a measured
     * period. This supposes a different figure and asks the same question of it.
     */
    public const THRESHOLD_CROSSING = 'threshold_crossing';

    /**
     * Distributing profits: the withholding an approved rate rule states, on a supposed amount.
     *
     * The amount is the owner's assumption and is labelled as one. The rate is not: it comes from
     * a `rate` rule of tax type `withholding` in force on the date, selected through the one shared
     * walk, and where none is in force the answer is unknown rather than nought per cent.
     */
    public const DIVIDENDS = 'dividends';

    // ── Declared and not modelled, each for a stated reason ───────────────────────────────────

    /** Forming a company in a chosen jurisdiction and entity form — R20.4. */
    public const NEW_ENTITY = 'new_entity';

    /** Opening a branch or establishment, which is not a subsidiary — R20.5. */
    public const NEW_BRANCH = 'new_branch';

    /** Adding a business activity to an entity that exists — R20.6. */
    public const NEW_ACTIVITY = 'new_activity';

    /** Selling into a jurisdiction without establishing there — R20.7. */
    public const NEW_MARKET = 'new_market';

    /** Moving an activity or a stream of revenue between group companies — R20.8. */
    public const RELOCATION = 'relocation';

    /** Importing products: duty, import tax and an importer's registrations — R20.9. */
    public const IMPORT = 'import';

    /** Supplying digital services to other countries — R20.10. */
    public const CROSS_BORDER_SAAS = 'cross_border_saas';

    /** Employing people in a new country — R20.11. */
    public const HIRING = 'hiring';

    /** Converting an entity form, or interposing a holding company — R20.13. */
    public const STRUCTURE_CHANGE = 'structure_change';

    /**
     * Every type §20 names, modelled or not, in the order the owner named them.
     *
     * @var list<string>
     */
    public const ALL = [
        self::SALES_GROWTH,
        self::NEW_ENTITY,
        self::NEW_BRANCH,
        self::NEW_ACTIVITY,
        self::NEW_MARKET,
        self::RELOCATION,
        self::IMPORT,
        self::CROSS_BORDER_SAAS,
        self::HIRING,
        self::DIVIDENDS,
        self::STRUCTURE_CHANGE,
        self::THRESHOLD_CROSSING,
    ];

    /**
     * The ones a request may carry, because an approved rule can answer them.
     *
     * One list. `catalogue()` reads its `modelled` flag from here and the validator refuses from
     * here, so the two cannot disagree — which is R20.2's own acceptance criterion.
     *
     * @var list<string>
     */
    public const MODELLED = [
        self::SALES_GROWTH,
        self::DIVIDENDS,
        self::THRESHOLD_CROSSING,
    ];

    /**
     * What a scenario of this type is about, grouped as a client would group them on a form.
     *
     * @var array<string, string>
     */
    public const GROUPS = [
        self::SALES_GROWTH => 'trading',
        self::THRESHOLD_CROSSING => 'registration',
        self::DIVIDENDS => 'distribution',
        self::NEW_ENTITY => 'structure',
        self::NEW_BRANCH => 'structure',
        self::STRUCTURE_CHANGE => 'structure',
        self::NEW_ACTIVITY => 'licensing',
        self::NEW_MARKET => 'cross_border',
        self::CROSS_BORDER_SAAS => 'cross_border',
        self::IMPORT => 'cross_border',
        self::RELOCATION => 'intercompany',
        self::HIRING => 'employment',
    ];

    public static function declared(string $type): bool
    {
        return in_array($type, self::ALL, true);
    }

    public static function modelled(string $type): bool
    {
        return in_array($type, self::MODELLED, true);
    }

    /**
     * What each type is, what it needs, and why it is or is not modelled.
     *
     * The `modelled` flag is read from {@see LegalScenarioType::MODELLED} and the group from
     * {@see LegalScenarioType::GROUPS}; neither is repeated in the entries below.
     *
     * @return array<string, array{group: string, needs: string, en: string, ar: string, modelled: bool, reason: string|null, reason_ar: string|null}>
     */
    public static function catalogue(): array
    {
        $types = [];

        foreach (self::specifications() as $key => $spec) {
            $types[$key] = [
                'group' => self::GROUPS[$key],
                'modelled' => self::modelled($key),
                ...$spec,
            ];
        }

        return $types;
    }

    /** The modelled types only, for a client that renders a form from the catalogue. */
    public static function modelledTypes(): array
    {
        return array_values(array_filter(self::ALL, self::modelled(...)));
    }

    /**
     * Why a type cannot be run, in both languages, for a refusal that says what to do instead.
     *
     * @return array{code: string, en: string, ar: string}
     */
    public static function refusal(string $type): array
    {
        if (! self::declared($type)) {
            return [
                'code' => 'a_scenario_type_is_not_declared',
                'en' => 'This platform does not declare a scenario type called "'.$type.'". The '
                    .'types it declares are: '.implode(', ', self::ALL).'.',
                'ar' => 'لا تعلن هذه المنصّة نوع سيناريو باسم «'.$type.'». والأنواع المعلنة هي: '
                    .implode('، ', self::ALL).'.',
            ];
        }

        $spec = self::catalogue()[$type];

        return [
            'code' => 'a_scenario_type_is_not_modelled',
            'en' => 'This platform declares '.mb_strtolower($spec['en']).' and does not model it: '
                .($spec['reason'] ?? ''),
            'ar' => 'تعلن هذه المنصّة «'.$spec['ar'].'» ولا تنمذجه: '.($spec['reason_ar'] ?? ''),
        ];
    }

    /**
     * @return array<string, array{needs: string, en: string, ar: string, reason: string|null, reason_ar: string|null}>
     */
    private static function specifications(): array
    {
        return [
            self::SALES_GROWTH => [
                'needs' => 'measured revenue, and the registration thresholds in force',
                'en' => 'A rise in sales',
                'ar' => 'ارتفاع المبيعات',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::NEW_ENTITY => [
                'needs' => 'entity forms with formation-cost schedules per jurisdiction',
                'en' => 'Forming a new company',
                'ar' => 'تأسيس شركة جديدة',
                'reason' => 'A formation cost is a schedule of fees somebody has read off an '
                    .'official tariff and dated, and the entity forms a jurisdiction offers are a '
                    .'catalogue somebody has curated. This platform holds neither yet, and a '
                    .'formation cost it estimated would be the figure an owner budgets a company '
                    .'around.',
                'reason_ar' => 'تكلفة التأسيس جدول رسوم قرأه شخص من تعرفة رسمية وأرّخه، وأشكال '
                    .'الكيانات التي تتيحها الولاية القضائية فهرس نسّقه شخص. ولا تحتفظ هذه المنصّة '
                    .'بأيٍّ منهما بعد، وتكلفة تأسيس تقدّرها هي الرقم الذي يضع عليه المالك ميزانية '
                    .'شركة كاملة.',
            ],
            self::NEW_BRANCH => [
                'needs' => 'branch-versus-subsidiary treatment per jurisdiction, approved and signed off',
                'en' => 'Opening a branch or establishment',
                'ar' => 'فتح فرع أو منشأة',
                'reason' => 'What separates a branch from a subsidiary is the permanent-establishment '
                    .'consequence, and that is a determination a qualified adviser makes under a '
                    .'treaty and a domestic test. This platform can record what one concluded; it '
                    .'may not reach the conclusion itself.',
                'reason_ar' => 'ما يفرّق الفرع عن الشركة التابعة هو أثر المنشأة الدائمة، وذلك تقدير '
                    .'يصدره مستشار مؤهَّل بموجب معاهدة واختبار محلي. وتستطيع هذه المنصّة تسجيل ما '
                    .'خلص إليه، ولا يجوز لها أن تخلص إليه بنفسها.',
            ],
            self::NEW_ACTIVITY => [
                'needs' => 'an activity vocabulary with its licence and permit requirements',
                'en' => 'Adding a business activity',
                'ar' => 'إضافة نشاط',
                'reason' => 'An activity engages a regulator and a licence, and which activity '
                    .'engages which is a classification each jurisdiction publishes under its own '
                    .'names. Until a reviewed activity catalogue exists, a licence list here would '
                    .'be a guess at what somebody must hold before they may trade.',
                'reason_ar' => 'النشاط يُشرك جهة تنظيمية ورخصة، وأيُّ نشاط يُشرك أيَّها تصنيفٌ تنشره '
                    .'كل ولاية قضائية بأسمائها. وما لم يوجد فهرس أنشطة مراجَع، فإن قائمة الرخص هنا '
                    .'تخمينٌ لما يجب أن يحمله المرء قبل أن يُتاجر.',
            ],
            self::NEW_MARKET => [
                'needs' => 'nexus and registration tests for the destination, as approved rules',
                'en' => 'Entering a new market',
                'ar' => 'دخول سوق جديد',
                'reason' => 'Whether selling into a place creates an obligation there is a nexus '
                    .'test, decided from facts about the sale that this platform does not gather '
                    .'and rules no pack has yet recorded. A verdict without them would be a '
                    .'registration obligation invented in a jurisdiction nobody has studied.',
                'reason_ar' => 'ما إذا كان البيع إلى مكان يُنشئ التزاماً فيه هو اختبار ارتباط، '
                    .'يُبَتّ من وقائع عن البيع لا تجمعها هذه المنصّة وقواعد لم تسجّلها حزمة بعد. '
                    .'والحكم بدونهما التزامُ تسجيلٍ مُختلَقٌ في ولاية قضائية لم يدرسها أحد.',
            ],
            self::RELOCATION => [
                'needs' => 'intercompany and transfer-pricing records across two entities',
                'en' => 'Moving an activity or revenue between companies',
                'ar' => 'نقل نشاط أو إيرادات بين الشركات',
                'reason' => 'A two-sided move needs both sides\' figures and the transfer-pricing '
                    .'documentation the move would raise. The figures are each behind their own '
                    .'company isolation and the documentation obligations are rules nobody has '
                    .'written, so neither side of the answer exists yet.',
                'reason_ar' => 'النقل ذو الجانبين يلزمه أرقام الجانبين والتوثيق السعري الذي يستدعيه '
                    .'النقل. والأرقام خلف عزل شركة كلٍّ منهما، والتزامات التوثيق قواعد لم يكتبها '
                    .'أحد، فلا وجود لأيٍّ من جانبي الجواب بعد.',
            ],
            self::IMPORT => [
                'needs' => 'an official customs tariff and the duty schedule behind a classification',
                'en' => 'Importing products',
                'ar' => 'استيراد المنتجات',
                'reason' => 'A duty is a rate against a tariff classification, and the classification '
                    .'taxonomy is an official publication this platform does not hold and may not '
                    .'buy. Without it there is no line to read a rate from, and a duty estimated '
                    .'from no classification is a landed cost an importer would price goods against.',
                'reason_ar' => 'الرسم نسبةٌ مقابل تصنيف جمركي، وفهرس التصنيف منشور رسمي لا تحتفظ به '
                    .'هذه المنصّة ولا يجوز لها شراؤه. وبدونه لا سطر تُقرأ منه نسبة، والرسم المقدَّر '
                    .'بلا تصنيف تكلفةُ وصولٍ يسعّر المستورد بضاعته عليها.',
            ],
            self::CROSS_BORDER_SAAS => [
                'needs' => 'place-of-supply and digital-services registration rules per destination',
                'en' => 'Supplying SaaS or digital services abroad',
                'ar' => 'تقديم خدمات SaaS لدول أخرى',
                'reason' => 'Place of supply for a digital service is a rule per destination, and '
                    .'the revenue split across destinations would have to come from a subscription '
                    .'source most Odoo deployments do not expose. Neither is on file, so the '
                    .'per-destination verdict has nothing behind it.',
                'reason_ar' => 'مكان التوريد لخدمة رقمية قاعدةٌ لكل وجهة، وتقسيم الإيراد بين الوجهات '
                    .'يلزمه مصدر اشتراكات لا تتيحه أغلب تنصيبات أودو. ولا شيء منهما مسجَّل، فلا يقوم '
                    .'خلف حكم كل وجهة شيء.',
            ],
            self::HIRING => [
                'needs' => 'employer registration, payroll and social-contribution tables',
                'en' => 'Employing people in a new country',
                'ar' => 'توظيف موظفين في دولة جديدة',
                'reason' => 'Employer cost is a contribution table per jurisdiction and salary band, '
                    .'and this platform mirrors no employee, payroll or contribution record at all. '
                    .'A recurring employer cost it produced would rest entirely on figures somebody '
                    .'typed into a form.',
                'reason_ar' => 'تكلفة صاحب العمل جدول اشتراكات لكل ولاية قضائية وشريحة راتب، وهذه '
                    .'المنصّة لا تعكس أي سجل موظف أو رواتب أو اشتراكات إطلاقاً. وتكلفةٌ دورية '
                    .'تُنتجها تقوم كلها على أرقام كتبها شخص في نموذج.',
            ],
            self::DIVIDENDS => [
                'needs' => 'a withholding rate rule in force, and a stated distribution amount',
                'en' => 'Distributing profits',
                'ar' => 'توزيع الأرباح',
                'reason' => null,
                'reason_ar' => null,
            ],
            self::STRUCTURE_CHANGE => [
                'needs' => 'entity-form conversion and group-regime treatment, approved per jurisdiction',
                'en' => 'Changing the legal or tax structure',
                'ar' => 'تغيير الهيكل القانوني أو الضريبي',
                'reason' => 'The obligations a conversion creates and ends, and the change in rate '
                    .'and base it brings, are per-jurisdiction treatment nobody has recorded as '
                    .'approved rules. §20 also forbids this becoming a migration tool: the owner '
                    .'asked to study the change, not to make it.',
                'reason_ar' => 'الالتزامات التي يُنشئها التحويل ويُنهيها، وما يجلبه من تغيّر في النسبة '
                    .'والوعاء، معاملةٌ خاصة بكل ولاية قضائية لم يسجّلها أحد كقواعد معتمدة. كما يمنع '
                    .'البند 20 أن يصير هذا أداة تحويل: طلب المالك دراسة التغيير لا إحداثه.',
            ],
            self::THRESHOLD_CROSSING => [
                'needs' => 'an approved registration-threshold rule, and the entity\'s own measure',
                'en' => 'Crossing a tax registration threshold',
                'ar' => 'تجاوز حدود التسجيل الضريبي',
                'reason' => null,
                'reason_ar' => null,
            ],
        ];
    }
}
