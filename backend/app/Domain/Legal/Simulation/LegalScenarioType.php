<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

/**
 * The twelve decisions the owner wants to study before making them, and what each rests on.
 *
 * Growing sales, forming a company, opening a branch, adding an activity, entering a market, moving
 * activity between companies, importing, selling digital services abroad, hiring in a new country,
 * distributing profits, changing structure, and crossing a registration threshold.
 *
 * ## One list says which of them run
 *
 * `Lever` (in `Domain\Intelligence\WhatIf`) declares its assumptions, marks the modelled ones in one
 * list and derives every flag from it. This is the same construction for the same reason: a type the
 * validator accepts and the arithmetic ignores is the worst defect a simulator can have, and two
 * lists are how it happens. A type that is not in {@see LegalScenarioType::MODELLED} is refused by
 * name and never answered with empty blocks.
 *
 * ## Modelled does not mean covered
 *
 * Every type here evaluates the approved rules that govern a jurisdiction on a date against what the
 * author supposes. Whether there *are* any is a question about each jurisdiction, answered per
 * jurisdiction and per rule: a place nobody has curated comes back as an explicit unknown, a cost
 * nobody has researched comes back as unavailable, and a question a rule asks that the author has not
 * answered comes back as a question. The engine ships with no law in it.
 */
final class LegalScenarioType
{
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

    /** Forming a company in a chosen jurisdiction and entity form. */
    public const NEW_ENTITY = 'new_entity';

    /** Opening a branch or establishment, which is not a subsidiary. */
    public const NEW_BRANCH = 'new_branch';

    /** Adding a business activity to an entity that exists. */
    public const NEW_ACTIVITY = 'new_activity';

    /** Selling into a jurisdiction without establishing there. */
    public const NEW_MARKET = 'new_market';

    /** Moving an activity or a stream of revenue between group companies. */
    public const RELOCATION = 'relocation';

    /** Importing products: duty, import tax and an importer's registrations. */
    public const IMPORT = 'import';

    /** Supplying digital services to other countries. */
    public const CROSS_BORDER_SAAS = 'cross_border_saas';

    /** Employing people in a new country. */
    public const HIRING = 'hiring';

    /** Converting an entity form, or interposing a holding company. */
    public const STRUCTURE_CHANGE = 'structure_change';

    /**
     * Every type, modelled or not, in the order the owner named them.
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
     * The ones a request may carry.
     *
     * One list. `catalogue()` reads its `modelled` flag from here and the validator refuses from
     * here, so the two cannot disagree. All twelve, today; a type whose arithmetic is found wanting
     * is withdrawn by listing the others here and giving it a reason below.
     *
     * @var list<string>
     */
    public const MODELLED = self::ALL;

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

    /** Subjects that bear on a seller who has nobody in the country. */
    private const SELLING = ['value_added_tax', 'corporate_tax', 'withholding_tax', 'customs_and_trade', 'licensing', 'data_and_privacy', 'sector_specific'];

    /**
     * The subjects of the law a kind of scenario is about, where it is not about all of them.
     *
     * @var array<string, list<string>>
     */
    private const SUBJECTS = [
        self::NEW_MARKET => self::SELLING,
        self::CROSS_BORDER_SAAS => self::SELLING,
        self::IMPORT => ['customs_and_trade', 'value_added_tax', 'licensing', 'sector_specific'],
        self::HIRING => ['payroll_and_social', 'employment', 'corporate_tax', 'licensing'],
        self::DIVIDENDS => ['withholding_tax', 'corporate_tax'],
    ];

    /** @return list<string>|null the subjects, or null for every one */
    public static function subjects(string $type): ?array
    {
        return self::SUBJECTS[$type] ?? null;
    }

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
     * @return array<string, array{group: string, needs: string, needs_ar: string, about: string, about_ar: string, en: string, ar: string, modelled: bool, reason: string|null, reason_ar: string|null}>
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
     * Why a type cannot be run, in both languages, or null for one that can.
     *
     * @return array{code: string, en: string, ar: string}|null
     */
    public static function refusal(string $type): ?array
    {
        if (self::modelled($type)) {
            return null;
        }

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
     * @return array<string, array{needs: string, needs_ar: string, about: string, about_ar: string, en: string, ar: string, reason: string|null, reason_ar: string|null}>
     */
    private static function specifications(): array
    {
        return [
            self::SALES_GROWTH => self::type(
                'A rise in sales',
                'ارتفاع المبيعات',
                'What higher sales would do to profit, to tax on that profit, and to the registration limits.',
                'ما الذي يفعله ارتفاع المبيعات بالربح وبالضريبة على ذلك الربح وبحدود التسجيل.',
                'measured revenue, and the registration thresholds in force',
                'الإيراد المقاس، وحدود التسجيل النافذة',
            ),
            self::NEW_ENTITY => self::type(
                'Forming a new company',
                'تأسيس شركة جديدة',
                'What forming a company in a chosen legal form would require, and what it would cost.',
                'ما يتطلبه تأسيس شركة بشكل قانوني بعينه، وما يكلّفه.',
                'the entity form, and approved rules for the jurisdiction',
                'الشكل القانوني، وقواعد معتمدة للولاية القضائية',
            ),
            self::NEW_BRANCH => self::type(
                'Opening a branch or establishment',
                'فتح فرع أو منشأة',
                'What a branch would be asked for, beside what a separate company would be asked for in the same place.',
                'ما يُطلب من الفرع، إلى جانب ما يُطلب من شركة مستقلة في المكان نفسه.',
                'approved rules that say what a branch must do',
                'قواعد معتمدة تنصّ على ما يجب على الفرع',
            ),
            self::NEW_ACTIVITY => self::type(
                'Adding a business activity',
                'إضافة نشاط',
                'Which licences and duties a new activity would bring, and which rules say nothing about it.',
                'ما الرخص والالتزامات التي يجلبها نشاط جديد، وما القواعد التي لا تقول عنه شيئاً.',
                'the activity codes as the jurisdiction names them',
                'رموز الأنشطة كما تسمّيها الولاية القضائية',
            ),
            self::NEW_MARKET => self::type(
                'Entering a new market',
                'دخول سوق جديد',
                'Whether selling into a place without a company there would bring a registration, and which taxes follow.',
                'هل يستدعي البيع إلى مكان بلا شركة فيه تسجيلاً، وما الضرائب التي تتبعه.',
                'the sales expected in each destination',
                'المبيعات المتوقعة في كل وجهة',
            ),
            self::RELOCATION => self::type(
                'Moving an activity or revenue between companies',
                'نقل نشاط أو إيرادات بين الشركات',
                'What moving a share of sales from one company to another would do to both, and the documents it would call for.',
                'ما يفعله نقل حصة من المبيعات من شركة إلى أخرى بكلتيهما، وما يستدعيه من توثيق.',
                'two legal entities whose books you may read',
                'كيانان قانونيان يحقّ لك الاطلاع على دفاترهما',
            ),
            self::IMPORT => self::type(
                'Importing products',
                'استيراد المنتجات',
                'The duty and import tax an approved tariff rule states for a classified product.',
                'الرسم الجمركي وضريبة الاستيراد اللذان تنصّ عليهما قاعدة تعرفة معتمدة لمنتج مصنَّف.',
                'the customs value, and the tariff classification',
                'القيمة الجمركية، والتصنيف الجمركي',
            ),
            self::CROSS_BORDER_SAAS => self::type(
                'Supplying SaaS or digital services abroad',
                'تقديم خدمات SaaS لدول أخرى',
                'For each destination, whether the revenue would pass a registration limit and what tax would follow.',
                'لكل وجهة، هل يتجاوز الإيراد حدّ التسجيل وما الضريبة التي تتبعه.',
                'the revenue expected from each destination',
                'الإيراد المتوقع من كل وجهة',
            ),
            self::HIRING => self::type(
                'Employing people in a new country',
                'توظيف موظفين في دولة جديدة',
                'What employing people would add to their salaries, and which registrations an employer needs.',
                'ما يضيفه توظيف الأشخاص إلى رواتبهم، وما التسجيلات التي يحتاجها صاحب العمل.',
                'how many people, and what each is paid a year',
                'عدد الموظفين، وما يتقاضاه كلٌّ منهم سنوياً',
            ),
            self::DIVIDENDS => self::type(
                'Distributing profits',
                'توزيع الأرباح',
                'What would be withheld from a distribution, and what would reach the shareholder.',
                'ما يُستقطع من التوزيع، وما يصل إلى المساهم.',
                'a withholding rate rule in force, and a stated distribution amount',
                'قاعدة نسبة استقطاع نافذة، ومبلغ توزيع مذكور',
            ),
            self::STRUCTURE_CHANGE => self::type(
                'Changing the legal or tax structure',
                'تغيير الهيكل القانوني أو الضريبي',
                'Which duties a change of legal form would begin and end, and how the tax treatment would move.',
                'ما الالتزامات التي يبدأ بها تغيير الشكل القانوني وينتهي، وكيف تتغيّر المعاملة الضريبية.',
                'the form today and the form being considered',
                'الشكل القانوني اليوم، والشكل قيد الدراسة',
            ),
            self::THRESHOLD_CROSSING => self::type(
                'Crossing a tax registration threshold',
                'تجاوز حدود التسجيل الضريبي',
                'Whether a turnover would pass a registration limit, in which month, and what would then be due.',
                'هل يتجاوز إيرادٌ ما حدّ التسجيل، وفي أي شهر، وما الذي يصير واجباً حينئذ.',
                'an approved registration-threshold rule, and the entity\'s own measure',
                'قاعدة حدّ تسجيل معتمدة، وقياس الكيان نفسه',
            ),
        ];
    }

    /**
     * One modelled type's entry. A type withdrawn from {@see LegalScenarioType::MODELLED} passes the
     * reason it was withdrawn, in both languages.
     *
     * @return array{needs: string, needs_ar: string, about: string, about_ar: string, en: string, ar: string, reason: string|null, reason_ar: string|null}
     */
    private static function type(
        string $en,
        string $ar,
        string $about,
        string $aboutAr,
        string $needs,
        string $needsAr,
        ?string $reason = null,
        ?string $reasonAr = null,
    ): array {
        return [
            'en' => $en,
            'ar' => $ar,
            'about' => $about,
            'about_ar' => $aboutAr,
            'needs' => $needs,
            'needs_ar' => $needsAr,
            'reason' => $reason,
            'reason_ar' => $reasonAr,
        ];
    }
}
