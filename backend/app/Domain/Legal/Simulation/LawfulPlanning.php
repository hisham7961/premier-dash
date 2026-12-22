<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * The lawful reliefs an approved rule actually grants — V4 R20.22.
 *
 * *"Produce lawful planning options for a scenario (Legal Tax Optimization) — reliefs, exemptions,
 * elections, thresholds, treaty positions and incentives that an approved rule version actually
 * grants — each with the rule citation, the conditions required to qualify, and an explicit
 * statement that qualification requires expert verification and is not guaranteed."*
 *
 * ## "Actually grants" is the whole requirement
 *
 * R20.22's acceptance is that *"no option sourced from a draft or unapproved rule is ever
 * returned"*, and the walk this uses is the one that cannot return one: `RulesInForce` asks two
 * separate questions that both have to be answered yes — that curators activated the version, which
 * `LegalRuleRegistry` would not let them do without a cited and accepted source text, and that it
 * speaks on the date. A draft rule is not merely filtered out here; there is no path through this
 * class that reaches one.
 *
 * ## What is published, and what is deliberately not
 *
 * Published: the relief, its scope, whether it is full or partial, the rule and version it comes
 * from, the source text behind it, and every input the rule reads — because a reader deciding
 * whether to look into a relief needs to know what they would have to prove.
 *
 * Not published: whether this business qualifies. The rule's inputs are what a determination would
 * need; evaluating them against this entity's evidence would be `RuleEvaluator`'s work, and §19's
 * rule applies here verbatim — *do not guarantee eligibility, licensing or tax results*. A platform
 * that printed "you qualify" beside a relief would have made a legal determination from a rule
 * match, which §33 says in terms an AI reviewer role may not do and which a deterministic engine may
 * not do either without the evidence and the human sign-off.
 *
 * So every option carries {@see LawfulPlanning::VERIFICATION} and
 * {@see LawfulPlanning::VERIFICATION_AR}, on the option rather than once at the top of the list:
 * a client rendering one option in a card must not have to have read the list's header.
 *
 * ## And an empty list is published as an absence, not as "no options"
 *
 * A jurisdiction nobody has curated grants no reliefs through this platform and may grant a dozen
 * in law. §35: unknown is not compliant and missing is not zero. The answer therefore carries a
 * named `Metric::unavailable` rather than an empty array that reads as "there is nothing here for
 * you".
 */
final class LawfulPlanning
{
    /**
     * Rule kinds that can grant something.
     *
     * `exemption` is the only kind in `RuleOutcome` that states a relief, and that is worth saying
     * rather than leaving to be inferred from the list's length: a rate is not a relief, a filing
     * requirement is not a relief, and a registration threshold is a limit rather than something
     * granted — a business under one is not exempt, it is simply not yet required to register,
     * which `ThresholdPosition` keeps apart for the same reason.
     */
    private const GRANTING_KINDS = [RuleOutcome::EXEMPTION];

    public const VERIFICATION = 'Whether this business qualifies is not decided here. Each condition '
        .'listed is what the rule reads, not a finding that it is met, and eligibility needs a '
        .'qualified adviser to confirm on the facts. Nothing here is guaranteed.';

    public const VERIFICATION_AR = 'لا يُبَتّ هنا في استحقاق هذه المنشأة. فكل شرط مذكور هو ما تقرؤه '
        .'القاعدة لا إثباتاً لتحققه، والاستحقاق يحتاج مستشاراً مؤهَّلاً يؤكّده بحسب الوقائع. ولا شيء '
        .'هنا مضمون.';

    public function __construct(private readonly LawOfAPlace $rules = new LawOfAPlace) {}

    /**
     * The options in force for a scenario's jurisdictions on its date.
     *
     * @param  RuleSource|null  $rules  the rules a past run recorded, to reproduce it
     * @return array{options: list<array<string, mixed>>, coverage: Metric|null, verification: string, verification_ar: string, rule_versions: list<LegalRuleVersion>}
     */
    public function for(LegalScenarioDefinition $definition, ?RuleSource $rules = null): array
    {
        $rules ??= new GoverningRules($this->rules);
        $asOf = (string) $definition->asOf;
        $subjects = LegalScenarioType::subjects($definition->type);
        $options = [];
        $read = [];

        foreach ($definition->jurisdictionIds as $jurisdictionId) {
            foreach ($rules->governingOn($jurisdictionId, $asOf, self::GRANTING_KINDS)['governing'] as [$rule, $version]) {
                // A relief from tax on profit takes nothing off what a container is charged at the border.
                if ($subjects !== null && ! in_array(RuleReading::topicOf($version), $subjects, true)) {
                    continue;
                }

                $read[(int) $version->id] = $version;
                $options[] = $this->option($rule, $version, $jurisdictionId);
            }
        }

        return [
            'options' => $options,
            'coverage' => $options === [] ? SimulatedBasis::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                'No approved rule on file grants a relief from any of this in these places. Whether the law '
                    .'grants one is not known.',
                'لا قاعدة معتمدة مسجَّلة تمنح إعفاءً من شيء من هذا في هذه الأماكن. ولا يُعرف هل يمنحه القانون.',
                ['jurisdictions' => $definition->jurisdictionIds, 'as_of' => $asOf],
            ) : null,
            'verification' => self::VERIFICATION,
            'verification_ar' => self::VERIFICATION_AR,
            'rule_versions' => array_values($read),
        ];
    }

    /**
     * One relief, with what it says and what it would want proved.
     *
     * @return array<string, mixed>
     */
    private function option(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $outcome = (array) ($version->outcome ?? []);

        return [
            ...RuleCitation::of($rule, $version, $jurisdictionId),
            'scope' => isset($outcome['scope']) ? (string) $outcome['scope'] : null,

            // Full or partial, and the reduced rate where the relief is a reduction rather than a
            // removal. Published as the curator wrote them: `null` where the pack said nothing,
            // never defaulted to `false`, which would read as a decision that it is partial.
            'is_full' => array_key_exists('full', $outcome) ? (bool) $outcome['full'] : null,
            'reduced_rate_percent' => isset($outcome['rate']) ? (string) $outcome['rate'] : null,

            'conditions' => $this->conditions($version),

            // On the option, not once at the top of the list. A client rendering one relief in a
            // card must not have to have read the list's header for the caveat to travel with it.
            'verification' => self::VERIFICATION,
            'verification_ar' => self::VERIFICATION_AR,
            'is_a_qualification_finding' => false,
        ];
    }

    /**
     * What the rule reads, as the conditions somebody would have to prove.
     *
     * The inputs of the rule's own expression, published with the type and the source of each — a
     * dated fact about the entity, a figure computed from recorded ones, a property of the sale, or
     * something the caller supplies. That distinction is the useful half: "we would need to prove
     * our activity code" and "we would need twelve months of turnover" are different kinds of work,
     * and a reader deciding whether to pursue a relief is deciding between them.
     *
     * Not evaluated. An evaluation would be a determination, and this class does not make one.
     *
     * @return list<array<string, mixed>>
     */
    private function conditions(LegalRuleVersion $version): array
    {
        $inputs = is_array($version->inputs) ? $version->inputs : [];
        $conditions = [];

        foreach ($inputs as $name => $spec) {
            if (! is_array($spec)) {
                continue;
            }

            [$label, $labelAr] = SuppositionName::called((string) $name, $spec);

            $conditions[] = [
                'input' => (string) $name,
                'label' => $label,
                'label_ar' => $labelAr,
                'type' => isset($spec['type']) ? (string) $spec['type'] : null,
                'source' => isset($spec['source']) ? (string) $spec['source'] : null,
                'fact_key' => $spec['fact_key'] ?? null,
                'derived_key' => $spec['derived_key'] ?? null,
                'sale_key' => $spec['sale_key'] ?? null,
                'record_key' => $spec['record_key'] ?? null,
                'unit' => $spec['unit'] ?? null,
                'period' => $spec['period'] ?? null,

                // Said on every condition: this is what the rule asks, not an answer to it.
                'is_established' => null,
                'note' => 'This is evidence the rule reads. Whether it is met for this business is '
                    .'not decided here.',
                'note_ar' => 'هذا دليلٌ تقرؤه القاعدة. أما تحقّقه لهذه المنشأة فلا يُبَتّ هنا.',
            ];
        }

        return $conditions;
    }
}
