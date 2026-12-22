<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a modelled §20 scenario implies — V4 R20.14, R20.18, R20.19, R20.20, R20.24.
 *
 * Four blocks, and the same discipline in each: every figure comes from an approved rule version or
 * does not come at all, every entry cites the rule and the source behind it, and a thing nobody has
 * written a rule for is published as an explicit unknown rather than as an empty list.
 *
 * That last point is the whole difficulty of this section. §35: *unknown is not compliant and
 * missing is not zero.* A scenario that came back with no obligations because nobody has curated the
 * jurisdiction reads on a screen exactly like one that came back with no obligations because there
 * are none — and the second is the reading an owner will take, because it is the one that needs no
 * action.
 *
 * ## It is not a second threshold comparator, and here is the line
 *
 * `ThresholdPosition` (in `Domain\Legal\Derived`) answers where an entity's **measured** books stand
 * against each limit in force. This answers where a **supposed** figure would stand against the same
 * limits. They share the rule walk — both go through `RulesInForce`, which exists because the
 * obligation engine and the tax engine needed the same walk and a second copy of "which rules apply"
 * is the worst thing to have two of — and they share the refusals: a limit in dirhams against a
 * figure in dinars is not converted, because a statutory limit crossed on the strength of an
 * unstated rate is a registration obligation this platform invented.
 *
 * What they do not share is where the figure comes from, and that is not a detail: one reads the
 * ledger through a permission guard and the other reads a supposition. Merging them would mean one
 * method whose answer is a fact on some code paths and a supposition on others, which is the
 * distinction §20 exists to keep.
 *
 * ## Where the supposed figure comes from
 *
 * For `threshold_crossing` it is the owner's stated input. For `sales_growth` it is the simulated
 * revenue the what-if engine produced, handed in as a decimal string by the caller — because
 * `ARCHITECTURE.md` §2 gives Legal no dependency on Intelligence and this module has no business
 * knowing what a lever is. The two cases take the same path through this class, which is the point:
 * a supposed turnover is a supposed turnover whoever supposed it.
 */
final class ScenarioOutcome
{
    /** Rule kinds that state a limit somebody can cross. */
    private const THRESHOLD_KINDS = [RuleOutcome::REGISTRATION_THRESHOLD];

    /** Rule kinds that state what must be filed once a threshold is crossed. */
    private const FILING_KINDS = [RuleOutcome::FILING_REQUIREMENT];

    /** Rule kinds that state what it costs to get it wrong. */
    private const PENALTY_KINDS = [RuleOutcome::PENALTY];

    /** Rule kinds that state a rate. */
    private const RATE_KINDS = [RuleOutcome::RATE];

    public function __construct(private readonly RulesInForce $rules = new RulesInForce) {}

    /**
     * The scenario's legal, tax, risk and cost blocks, and the rule versions they rested on.
     *
     * The `rule_versions` key is not for display. It is what the caller pins on the row, so that the
     * next reader gets a refusal rather than a quietly different answer when one of them is
     * withdrawn — `PinnedRuleVersions` argues that at length.
     *
     * @param  string|null  $supposedTurnover  exact decimal, from the owner's input or the engine's
     * @return array<string, mixed>
     */
    public function for(
        LegalScenarioDefinition $definition,
        ?string $supposedTurnover = null,
        ?string $turnoverCurrency = null,
    ): array {
        $asOf = $definition->asOf ?? '';
        $read = [];

        $answer = [
            'scenario_type' => $definition->type,
            'as_of' => $asOf,
            'basis' => SimulatedBasis::legal(),
            'basis_ar' => SimulatedBasis::legalAr(),

            // Said on the payload itself, every time, rather than once in a manual. R20.24: a
            // simulation is never an actual filing, liability or ledger change.
            'is_a_decided_outcome' => false,
            'is_a_filing' => false,
            'is_a_posted_liability' => false,
        ];

        $blocks = match ($definition->type) {
            LegalScenarioType::THRESHOLD_CROSSING, LegalScenarioType::SALES_GROWTH => $this->thresholdBlocks(
                $definition,
                $supposedTurnover ?? $definition->decimal('supposed_turnover'),
                $turnoverCurrency ?? ($definition->inputs['currency'] ?? null),
                $read,
            ),
            LegalScenarioType::DIVIDENDS => $this->dividendBlocks($definition, $read),

            // Unreachable through the library, which refuses an unmodelled type by name. Kept
            // because a `match` with no arm for a declared type would throw, and a type that stops
            // being modelled is a thing that happens.
            default => $this->unmodelledBlocks($definition),
        };

        return [...$answer, ...$blocks, 'rule_versions' => array_values($read)];
    }

    // ───────────────────────────── threshold and sales growth ────────────────────────────────

    /**
     * Where a supposed turnover would stand against each limit in force — R20.14, R20.3.
     *
     * @param  list<LegalRuleVersion>  $read
     * @return array<string, mixed>
     */
    private function thresholdBlocks(
        LegalScenarioDefinition $definition,
        ?string $supposedTurnover,
        ?string $currency,
        array &$read,
    ): array {
        $legal = [];
        $risks = [];
        $asOf = (string) $definition->asOf;

        foreach ($definition->jurisdictionIds as $jurisdictionId) {
            $inForce = $this->rules->forJurisdiction($jurisdictionId, $asOf, self::THRESHOLD_KINDS);

            if ($inForce === []) {
                /*
                 * R20.14's own acceptance: *"a jurisdiction with no approved threshold rule returns
                 * unknown rather than 'not crossed'."* Not crossed is a finding; this is the absence
                 * of one, and the two must not render alike.
                 */
                $legal[] = $this->unknownEntry(
                    $jurisdictionId,
                    'registration_threshold',
                    'No approved rule states a registration threshold for this jurisdiction on '
                        .$asOf.'. Whether this turnover would cross one is unknown, which is not the '
                        .'same as not crossing it.',
                    'لا توجد قاعدة معتمدة تنصّ على حدّ تسجيل لهذه الولاية القضائية في '.$asOf.'. '
                        .'وتجاوز هذا الإيراد لحدٍّ ما غير معروف، وهذا ليس كعدم التجاوز.',
                );

                continue;
            }

            foreach ($inForce as [$rule, $version]) {
                $read[(int) $version->id] = $version;
                [$entry, $risk] = $this->stand($rule, $version, $jurisdictionId, $supposedTurnover, $currency, $asOf);
                $legal[] = $entry;

                if ($risk !== null) {
                    $risks[] = $risk;
                }
            }

            foreach ($this->rules->forJurisdiction($jurisdictionId, $asOf, self::FILING_KINDS) as [$rule, $version]) {
                $read[(int) $version->id] = $version;
                $legal[] = $this->filingEntry($rule, $version, $jurisdictionId);
            }
        }

        return [
            'tax' => [
                /*
                 * Crossing a registration threshold is not a tax. What it changes is whether tax
                 * must be charged and filed at all, and the amount of it depends on rates, bases and
                 * exemptions this scenario has not been given — so there is no figure here rather
                 * than a figure resting on nothing.
                 */
                'liability' => SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Crossing a registration threshold is not itself a tax. What it would change is '
                        .'whether tax must be charged and filed; the amount depends on rates and '
                        .'exemptions this scenario does not state.',
                    'تجاوز حدّ التسجيل ليس ضريبةً بذاته. فالذي يتغيّر هو وجوب احتساب الضريبة '
                        .'وتقديمها؛ أما المقدار فيتوقّف على نسب وإعفاءات لا يذكرها هذا السيناريو.',
                ),
                'trace' => [],
            ],
            'legal_impact' => $legal,
            'risks' => $risks,
            'costs' => $this->costsNotResearched(),
        ];
    }

    /**
     * One limit, and where the supposed figure stands against it.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function stand(
        LegalRule $rule,
        LegalRuleVersion $version,
        int $jurisdictionId,
        ?string $supposedTurnover,
        ?string $currency,
        string $asOf,
    ): array {
        $outcome = (array) ($version->outcome ?? []);
        $unit = isset($outcome['unit']) ? (string) $outcome['unit'] : '';
        $limitCurrency = str_starts_with($unit, 'currency:') ? substr($unit, 9) : null;
        $limit = isset($outcome['amount']) ? (string) $outcome['amount'] : null;

        $entry = [
            ...$this->citation($rule, $version, $jurisdictionId),
            'kind' => 'registration_threshold',
            'limit' => $limit,
            'limit_currency' => $limitCurrency,
            'measured_over' => isset($outcome['measured_over']) ? (string) $outcome['measured_over'] : null,
            'supposed_figure' => $supposedTurnover,
            'supposed_currency' => $currency,
            'crossed' => null,
            'headroom' => null,
        ];

        if ($limit === null || $limitCurrency === null) {
            $entry['crossed'] = null;
            $entry['note'] = 'This rule states a limit this platform cannot read as an amount in a '
                .'currency, so nothing is compared against it.';
            $entry['note_ar'] = 'تنصّ هذه القاعدة على حدٍّ لا تستطيع المنصّة قراءته كمبلغ بعملة، فلا '
                .'يُقارَن به شيء.';

            return [$entry, null];
        }

        if ($supposedTurnover === null) {
            $entry['note'] = 'This scenario supposes no turnover figure, so where it would stand '
                .'against this limit is unknown.';
            $entry['note_ar'] = 'لا يفترض هذا السيناريو رقم إيراد، فموقعه من هذا الحدّ غير معروف.';

            return [$entry, null];
        }

        if ($currency === null || mb_strtoupper($currency) !== mb_strtoupper($limitCurrency)) {
            /*
             * Not converted. The conversion needs a rate, and a statutory limit crossed on the
             * strength of an unstated rate is a registration obligation this platform invented —
             * which is the refusal `ThresholdPosition` and `RuleEvaluator` both make on the same
             * comparison. Both units are named so the reader can see why.
             */
            $entry['crossed'] = null;
            $entry['unavailable'] = Metric::unavailable(
                Unavailable::UNITS_DO_NOT_CONVERT,
                'The limit is stated in '.$limitCurrency.' and this scenario supposes '
                    .($currency ?? 'no currency').'. The comparison is not made on an unstated rate.',
                ['limit_currency' => $limitCurrency, 'supposed_currency' => $currency],
                'الحدّ منصوص بعملة '.$limitCurrency.' ويفترض هذا السيناريو '
                    .($currency ?? 'بلا عملة').'. ولا تُجرى المقارنة بسعر صرف غير مذكور.',
            );

            return [$entry, null];
        }

        $supposed = BigDecimal::of($supposedTurnover);
        $limitDecimal = BigDecimal::of($limit);
        $crossed = $supposed->isGreaterThanOrEqualTo($limitDecimal);

        $entry['crossed'] = $crossed;
        $entry['headroom'] = SimulatedBasis::estimated(
            Money::of($limitDecimal->minus($supposed), mb_strtoupper($limitCurrency)),
            [
                'limit' => (string) $limitDecimal,
                'supposed' => (string) $supposed,
                'reading' => 'Positive is room below the limit; negative is the amount it is exceeded by.',
            ],
        );

        /*
         * Crossed is a fact about two numbers, not an obligation. Whether the business must register
         * depends on the rule's own applicability — residency, activity, exemptions — which the
         * obligation engine decides from evidence this class does not gather. So the entry says
         * `crossed` and never *must register*, which is `ThresholdPosition`'s own discipline.
         */
        $entry['note'] = $crossed
            ? 'This supposed figure is at or above the limit. Whether registration is then required '
                .'depends on this rule\'s applicability, which is decided from evidence this '
                .'scenario does not gather.'
            : 'This supposed figure is below the limit on '.$asOf.'.';
        $entry['note_ar'] = $crossed
            ? 'هذا الرقم المفترَض عند الحدّ أو فوقه. أما وجوب التسجيل فيتوقّف على انطباق هذه القاعدة، '
                .'ويُبَتّ من أدلة لا يجمعها هذا السيناريو.'
            : 'هذا الرقم المفترَض دون الحدّ في '.$asOf.'.';

        return [$entry, $crossed ? $this->crossingRisk($rule, $version, $jurisdictionId, $asOf) : null];
    }

    /**
     * The risk a crossing raises, with the penalty exposure an approved rule states — R20.19.
     *
     * @return array<string, mixed>
     */
    private function crossingRisk(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId, string $asOf): array
    {
        $penalties = $this->rules->forJurisdiction($jurisdictionId, $asOf, self::PENALTY_KINDS);
        $exposure = null;
        $cited = [];

        foreach ($penalties as [$penaltyRule, $penaltyVersion]) {
            $outcome = (array) ($penaltyVersion->outcome ?? []);
            $amount = $outcome['amount'] ?? null;
            $unit = isset($outcome['unit']) ? (string) $outcome['unit'] : '';
            $currency = str_starts_with($unit, 'currency:') ? substr($unit, 9) : null;

            if ($amount === null || $currency === null) {
                continue;
            }

            $exposure = SimulatedBasis::estimated(Money::of((string) $amount, $currency), [
                'rule_key' => (string) $penaltyRule->key,
                'rule_version_id' => (int) $penaltyVersion->id,
            ]);
            $cited[] = ['rule_key' => (string) $penaltyRule->key, 'rule_version_id' => (int) $penaltyVersion->id];

            break;
        }

        return [
            ...$this->citation($rule, $version, $jurisdictionId),
            'title' => 'Registration may become due and may be late',
            'title_ar' => 'قد يصير التسجيل واجباً وقد يتأخّر',

            // §21's vocabulary, read rather than restated. The matrix is explicit: build it once and
            // have the simulator read it, not a second severity enum.
            'severity' => RiskVocabulary::HIGH,
            'determination' => RiskVocabulary::POSSIBLE,

            /*
             * No likelihood. §21 asks for likelihood as its own value and R21.17 for it to be
             * independent of severity — and nothing in this scenario supports one. A band asserted
             * here would be this platform's guess about whether the owner's own plan will happen.
             */
            'likelihood' => null,
            'likelihood_reason' => 'This scenario supposes a figure rather than measuring one, so '
                .'there is nothing here from which a likelihood could be judged.',
            'likelihood_reason_ar' => 'يفترض هذا السيناريو رقماً ولا يقيسه، فلا شيء هنا يُقدَّر منه '
                .'احتمال.',

            // The money, and what it is not. §35: a potential penalty is not an imposed penalty, and
            // `Stratum::ASSUMED` is the weakest of the four claims a figure can rest on.
            'potential_penalty' => $exposure ?? SimulatedBasis::noCoverage(
                'No approved rule states a penalty for this in this jurisdiction on '.$asOf.'.',
                'لا توجد قاعدة معتمدة تنصّ على غرامة لهذا في هذه الولاية القضائية في '.$asOf.'.',
            ),
            'penalty_basis' => RiskVocabulary::ASSUMED,
            'is_imposed' => false,
            'is_determined' => false,
            'penalty_rules' => $cited,
        ];
    }

    // ──────────────────────────────────── dividends ──────────────────────────────────────────

    /**
     * Withholding on a supposed distribution — R20.12.
     *
     * @param  list<LegalRuleVersion>  $read
     * @return array<string, mixed>
     */
    private function dividendBlocks(LegalScenarioDefinition $definition, array &$read): array
    {
        $asOf = (string) $definition->asOf;
        $amount = $definition->decimal('distribution_amount');
        $currency = $definition->inputs['currency'] ?? null;
        $legal = [];
        $trace = [];
        $liability = null;

        foreach ($definition->jurisdictionIds as $jurisdictionId) {
            $rates = [];

            foreach ($this->rules->forJurisdiction($jurisdictionId, $asOf, self::RATE_KINDS) as [$rule, $version]) {
                if (TaxType::of((array) ($version->outcome ?? []), (string) $rule->key) !== TaxType::WITHHOLDING) {
                    continue;
                }

                $rates[] = [$rule, $version];
            }

            if ($rates === []) {
                /*
                 * R20.12's own acceptance: *"a missing treaty or rate returns unknown rather than a
                 * 0% withholding."* Nought per cent is a statement that the distribution is
                 * untaxed, and an owner reading it would distribute on the strength of it.
                 */
                $legal[] = $this->unknownEntry(
                    $jurisdictionId,
                    'withholding_rate',
                    'No approved rule states a withholding rate for this jurisdiction on '.$asOf.'. '
                        .'The withholding is unknown, which is not nought.',
                    'لا توجد قاعدة معتمدة تنصّ على نسبة استقطاع لهذه الولاية القضائية في '.$asOf.'. '
                        .'والاستقطاع غير معروف، وهذا ليس صفراً.',
                );

                continue;
            }

            if (count($rates) > 1) {
                /*
                 * Refused rather than picked. `RateDecision` publishes `several_rates_apply` for
                 * exactly this on a measured sale, and choosing between two approved rates is a
                 * determination about the facts of the distribution — the shareholder's residence,
                 * a treaty position — which this scenario does not hold.
                 */
                $legal[] = $this->unknownEntry(
                    $jurisdictionId,
                    'withholding_rate',
                    count($rates).' approved rules state a withholding rate for this jurisdiction on '
                        .$asOf.'. Which applies depends on facts about the recipient that this '
                        .'scenario does not state, so none is applied.',
                    'تنصّ '.count($rates).' قواعد معتمدة على نسبة استقطاع لهذه الولاية القضائية في '
                        .$asOf.'. وأيُّها ينطبق يتوقّف على وقائع عن المستفيد لا يذكرها هذا '
                        .'السيناريو، فلا يُطبَّق أيٌّ منها.',
                );

                continue;
            }

            [$rule, $version] = $rates[0];
            $read[(int) $version->id] = $version;
            $outcome = (array) ($version->outcome ?? []);
            $rate = $outcome['rate'] ?? null;

            $entry = [
                ...$this->citation($rule, $version, $jurisdictionId),
                'kind' => 'withholding_rate',
                'rate_percent' => $rate === null ? null : (string) $rate,
                'tax_type' => TaxType::WITHHOLDING,
            ];

            if ($rate === null || $amount === null || $currency === null) {
                $entry['note'] = 'The rate is in force; the amount it would apply to is not stated in '
                    .'this scenario, so no figure is produced.';
                $entry['note_ar'] = 'النسبة نافذة؛ أما المبلغ الذي تنطبق عليه فغير مذكور في هذا '
                    .'السيناريو، فلا يُنتَج رقم.';
                $legal[] = $entry;

                continue;
            }

            /*
             * Multiply first, divide once. Rounded to the currency's own scale at the end and
             * nowhere before: a withholding computed through a rounded intermediate is a figure two
             * readers could disagree about, and §36 asks for deterministic calculation.
             */
            $withheld = BigDecimal::of($amount)
                ->multipliedBy(BigDecimal::of((string) $rate))
                ->dividedBy(100, 6, RoundingMode::HalfUp);

            $liability = SimulatedBasis::estimated(Money::of($withheld, mb_strtoupper($currency)), [
                'base' => $amount,
                'rate_percent' => (string) $rate,
                'rule_key' => (string) $rule->key,
                'rule_version_id' => (int) $version->id,
            ]);

            $trace[] = [
                ...$this->citation($rule, $version, $jurisdictionId),
                'base' => $amount,
                'base_currency' => mb_strtoupper($currency),
                'rate_percent' => (string) $rate,
                'withheld' => (string) $withheld,

                // The base is the owner's assumption and the rate is not. Said on the trace, because
                // a reader weighing the figure needs to know which half of it somebody typed.
                'base_is_an_assumption' => true,
                'rate_is_from_an_approved_rule' => true,
            ];

            $entry['net_to_shareholder'] = SimulatedBasis::estimated(
                Money::of(BigDecimal::of($amount)->minus($withheld), mb_strtoupper($currency)),
                ['distribution' => $amount, 'withheld' => (string) $withheld],
            );

            $legal[] = $entry;
        }

        return [
            'tax' => [
                'liability' => $liability ?? SimulatedBasis::noCoverage(
                    'No approved withholding rate was applied, so there is no figure. An unknown '
                        .'withholding is not a withholding of nought.',
                    'لم تُطبَّق نسبة استقطاع معتمدة، فلا رقم. والاستقطاع المجهول ليس استقطاعاً '
                        .'بصفر.',
                ),
                'trace' => $trace,
            ],
            'legal_impact' => $legal,

            /*
             * R20.12 also asks for the distributable-reserve constraint. This platform mirrors no
             * reserve: retained earnings are an accounting position Odoo holds per company and the
             * distributable part of them is a company-law question about a particular entity's
             * accounts. Published as a named unknown rather than left out, so the owner sees that
             * the constraint exists and that this scenario has not tested it.
             */
            'risks' => [[
                'title' => 'Distributable reserves are not tested',
                'title_ar' => 'الاحتياطيات القابلة للتوزيع غير مختبَرة',
                'severity' => RiskVocabulary::MEDIUM,
                'determination' => RiskVocabulary::POSSIBLE,
                'likelihood' => null,
                'potential_penalty' => SimulatedBasis::unavailable(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Whether this distribution is within the distributable reserves is a company-law '
                        .'question about this entity\'s own accounts, and this platform holds no '
                        .'reserve figure to test it against.',
                    'كون هذا التوزيع ضمن الاحتياطيات القابلة للتوزيع مسألةُ قانون شركات تخصّ حسابات '
                        .'هذا الكيان، ولا تحتفظ المنصّة برقم احتياطي لاختباره به.',
                ),
                'penalty_basis' => RiskVocabulary::ASSUMED,
                'is_imposed' => false,
                'is_determined' => false,
            ]],
            'costs' => $this->costsNotResearched(),
        ];
    }

    // ──────────────────────────────────── the rest ───────────────────────────────────────────

    /** @return array<string, mixed> */
    private function unmodelledBlocks(LegalScenarioDefinition $definition): array
    {
        $refusal = LegalScenarioType::refusal($definition->type);

        return [
            'tax' => [
                'liability' => SimulatedBasis::noCoverage($refusal['en'], $refusal['ar']),
                'trace' => [],
            ],
            'legal_impact' => [],
            'risks' => [],
            'costs' => $this->costsNotResearched(),
            'refusal' => $refusal,
        ];
    }

    /**
     * The cost block, as it honestly stands — R20.20.
     *
     * R20.20 asks for amount, currency, as-of, a range where a single figure would overstate
     * precision, the source and the assumptions behind it. Every one of those is a property of a
     * cost somebody researched, and nothing in this repository holds a researched legal cost: there
     * is no formation-fee schedule, no licence tariff and no advisor rate card. `ExpansionFact`
     * holds §19's, per jurisdiction and per dimension, and §20's scenarios are not its dimensions.
     *
     * So the block is a named unknown with the shape a researched cost will take when one exists,
     * rather than an empty array that reads as "this is free". The alternative — estimating a
     * formation cost — is the figure an owner budgets a company around.
     *
     * @return array<string, mixed>
     */
    private function costsNotResearched(): array
    {
        return [
            'items' => [],
            'total' => Metric::unavailable(
                Unavailable::NOT_YET_MEASURED,
                'Nobody has researched the costs of this scenario. A cost published here would need '
                    .'an amount, a currency, the date it was read on and the official schedule it '
                    .'was read from, and this platform holds none of those for this scenario.',
                [],
                'لم يبحث أحد تكاليف هذا السيناريو. والتكلفة المنشورة هنا يلزمها مبلغ وعملة وتاريخ '
                    .'قراءتها والجدول الرسمي الذي قُرئت منه، ولا تحتفظ المنصّة بأيٍّ من ذلك لهذا '
                    .'السيناريو.',
            ),
            'as_of' => null,
            'currency' => null,
        ];
    }

    /**
     * A filing a crossing would raise — R20.18.
     *
     * @return array<string, mixed>
     */
    private function filingEntry(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $outcome = (array) ($version->outcome ?? []);

        return [
            ...$this->citation($rule, $version, $jurisdictionId),
            'kind' => 'filing_requirement',
            'form' => isset($outcome['form']) ? (string) $outcome['form'] : null,
            'frequency' => isset($outcome['frequency']) ? (string) $outcome['frequency'] : null,
            'channel' => $outcome['channel'] ?? null,

            // The rule that dates it, where the pack names one. A filing with no dating rule is an
            // obligation with no deadline, which is honest — and is published as null rather than
            // as a date this platform worked out.
            'dated_by' => $outcome['dated_by'] ?? null,
            'deadline' => null,
            'note' => 'A filing this rule would require. No deadline is computed here: a date comes '
                .'from the dating rule this filing names, applied to a period that has begun.',
            'note_ar' => 'إقرارٌ تقتضيه هذه القاعدة. ولا يُحتسب هنا موعدٌ نهائي: فالتاريخ يأتي من '
                .'قاعدة التأريخ التي يسمّيها هذا الإقرار، مطبَّقةً على مدة بدأت.',
        ];
    }

    /**
     * What every published entry carries: the jurisdiction, the rule, its version, and the source.
     *
     * R20.18 asks for all four on each entry. The source is the *version* of the text, not the
     * source itself: §8 requires a rule to cite text somebody accepted, and a citation that named
     * only the publication would resolve to whatever it says today.
     *
     * @return array<string, mixed>
     */
    private function citation(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_id' => (int) $rule->id,
            'rule_key' => (string) $rule->key,
            'rule_version_id' => (int) $version->id,
            'rule_version_label' => (string) $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'source_version_ids' => $version->sourceVersions()->pluck('legal_source_versions.id')
                ->map(intval(...))->all(),

            // Whether a model wrote the rule this entry rests on. §1 requires that a verified legal
            // fact be distinguishable from an AI interpretation, and an active version cannot be
            // `ai_proposed` — so this is false on every entry and is published to say so rather
            // than to hedge.
            'is_ai_proposed' => $version->isProposal(),
        ];
    }

    /**
     * A thing nobody has written a rule for, published as what it is.
     *
     * @return array<string, mixed>
     */
    private function unknownEntry(int $jurisdictionId, string $kind, string $en, string $ar): array
    {
        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_id' => null,
            'rule_key' => null,
            'rule_version_id' => null,
            'rule_version_label' => null,
            'effective_from' => null,
            'source_version_ids' => [],
            'is_ai_proposed' => false,
            'kind' => $kind,
            'unavailable' => SimulatedBasis::noCoverage($en, $ar),
            'note' => $en,
            'note_ar' => $ar,
        ];
    }
}
