<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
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

    /** The record shows that every condition holds. A person still has to confirm that the business qualifies. */
    public const RECORD_MEETS_IT = 'record_meets_it';

    /** Something the conditions turn on is not on record. */
    public const NOT_ESTABLISHED = 'not_established';

    /** What is on record does not meet the conditions. */
    public const RECORD_DOES_NOT_MEET_IT = 'record_does_not_meet_it';

    /** What the record says of one condition. */
    public const MEETS = 'meets';

    public const DOES_NOT_MEET = 'does_not_meet';

    public const NOT_RECORDED = 'not_recorded';

    /** It is on record, and what decides the matter is something else. */
    public const ON_RECORD = 'on_record';

    public const REVIEW_REQUIRED = 'review_required';

    public function __construct(private readonly LawOfAPlace $rules = new LawOfAPlace) {}

    /**
     * One relief beside what a legal entity has on record, for a qualified person to look at.
     *
     * It says what the record shows of each condition and never that the business qualifies, which is
     * why every one of them asks for a review, the ones the record meets included.
     *
     * @param  array<string, string>  $record  what the record says of each input the rule reads
     * @return array<string, mixed>
     */
    public function besideTheRecord(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId, string $standing, array $record): array
    {
        $option = $this->option($rule, $version->loadMissing('sourceVersions'), $jurisdictionId);

        return [
            ...array_diff_key($option, array_flip([
                'treaty', 'would_withhold', 'is_full', 'reduced_rate_percent', 'verification', 'verification_ar', 'is_a_qualification_finding',
            ])),
            'conditions' => array_map(static fn (array $one): array => [
                'input' => $one['input'],
                'label' => $one['label'],
                'label_ar' => $one['label_ar'],
                ...self::said($record[$one['input']] ?? self::ON_RECORD),
            ], $option['conditions']),
            ...self::standing($standing),
        ];
    }

    /**
     * Where an alternative stands, and that somebody has to look at it whichever way it stands.
     *
     * @return array<string, mixed>
     */
    public static function standing(string $standing): array
    {
        [$label, $labelAr] = match ($standing) {
            self::RECORD_MEETS_IT => ['The record meets the conditions', 'السجل يستوفي الشروط'],
            self::RECORD_DOES_NOT_MEET_IT => ['The record does not meet the conditions', 'السجل لا يستوفي الشروط'],
            default => ['Not established', 'غير مثبت'],
        };

        return [
            'standing' => $standing,
            'standing_label' => $label,
            'standing_label_ar' => $labelAr,
            'review' => [
                'state' => self::REVIEW_REQUIRED,
                'label' => 'A qualified person has to review it before anybody relies on it',
                'label_ar' => 'يلزم أن يراجعه شخص مؤهَّل قبل أن يُعتمد عليه',
            ],
        ];
    }

    /** @return array{record: string, record_label: string, record_label_ar: string} */
    public static function said(string $record): array
    {
        [$label, $labelAr] = match ($record) {
            self::MEETS => ['The record meets it', 'السجل يستوفيه'],
            self::DOES_NOT_MEET => ['The record does not meet it', 'السجل لا يستوفيه'],
            self::NOT_RECORDED => ['Not recorded', 'غير مسجَّل'],
            default => ['On record', 'مسجَّل'],
        };

        return ['record' => $record, 'record_label' => $label, 'record_label_ar' => $labelAr];
    }

    /**
     * What a verdict says of each input its rule read, by name and never by value.
     *
     * Where any one of several branches settles a question, only the branch that did is read: what the
     * others say no longer matters.
     *
     * @return array<string, string>
     */
    public static function recordIn(RuleVerdict $verdict): array
    {
        $read = array_fill_keys($verdict->missing, self::NOT_RECORDED);

        return $read + self::readIn($verdict->trace, true);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, string>
     */
    private static function readIn(array $node, bool $asked): array
    {
        $answer = $node['answer'] ?? RuleEvaluator::UNKNOWN;
        $wanted = $asked ? RuleEvaluator::YES : RuleEvaluator::NO;

        if (is_string($node['input'] ?? null)) {
            return [$node['input'] => match ($answer) {
                RuleEvaluator::UNKNOWN => self::NOT_RECORDED,
                $wanted => self::MEETS,
                default => self::DOES_NOT_MEET,
            }];
        }

        $op = $node['op'] ?? null;
        $children = is_array($node['children'] ?? null) ? $node['children'] : [];
        $oneIsEnough = $op === ($asked ? RuleExpression::ANY : RuleExpression::ALL);

        if ($oneIsEnough && $answer === $wanted) {
            $children = array_filter($children, static fn (array $child): bool => ($child['answer'] ?? null) === $wanted);
        }

        $read = [];

        foreach ($children as $child) {
            foreach (self::readIn($child, $op === RuleExpression::NOT ? ! $asked : $asked) as $input => $said) {
                // Read twice, the worse answer of the two is what somebody has to look at.
                $read[$input] = in_array($read[$input] ?? null, [self::NOT_RECORDED, self::DOES_NOT_MEET], true) ? $read[$input] : $said;
            }
        }

        return $read;
    }

    /**
     * The options in force for a scenario's jurisdictions on its date.
     *
     * @param  RuleSource|null  $rules  the rules a past run recorded, to reproduce it
     * @param  list<array<string, mixed>>  $beside  what the scenario found in a treaty rather than in a rule
     * @return array{options: list<array<string, mixed>>, coverage: Metric|null, verification: string, verification_ar: string, rule_versions: list<LegalRuleVersion>}
     */
    public function for(LegalScenarioDefinition $definition, ?RuleSource $rules = null, array $beside = []): array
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

        $options = [...$options, ...$beside];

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
            'treaty' => null,
            'would_withhold' => null,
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
                'country' => $spec['country'] ?? null,
                'state' => $spec['state'] ?? null,
                'of' => $spec['of'] ?? null,
                'category' => $spec['category'] ?? null,
                'sale_key' => $spec['sale_key'] ?? null,
                'record_key' => $spec['record_key'] ?? null,
                'entity_key' => $spec['entity_key'] ?? null,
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
