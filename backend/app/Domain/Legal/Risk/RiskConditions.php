<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\CodedValue;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\ProtectedEvidence;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Simulation\ScenarioRun;
use App\Domain\Legal\Simulation\SupposedEvidence;
use App\Domain\Legal\Status\MissingFacts;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Whether the rule a risk names really reaches this company, one condition at a time.
 *
 * The conditions are the approved rule's own. None are typed beside it: what makes something a
 * breach is the law, and a second set written on the risk would be law nobody approved. The risk
 * keeps a copy of them, the day whose facts were read, what a person answered, and what each
 * condition came to.
 *
 * What nobody has recorded is unknown and never matched, and a risk with such a condition is not
 * confirmed until it is settled, or until an authority has decided the matter itself.
 */
final class RiskConditions
{
    public const MATCHED = 'matched';

    public const NOT_MATCHED = 'not_matched';

    public const UNKNOWN = 'unknown';

    /** What the evaluator answers, in the register's own words. */
    public const STATES = [
        RuleEvaluator::YES => self::MATCHED,
        RuleEvaluator::NO => self::NOT_MATCHED,
        RuleEvaluator::UNKNOWN => self::UNKNOWN,
    ];

    /**
     * Where a question comes from that the company's record cannot answer: one sale, one entry, or
     * something nobody keeps. A risk is about one thing that happened, so a person answers for it.
     */
    private const ASKED_OF_A_PERSON = [RuleInputs::FROM_SUPPLIED, RuleInputs::FROM_SALE, RuleInputs::FROM_RECORD];

    /** The most entries one answer may list, and the longest one of them. */
    private const MOST_ENTRIES = 100;

    private const LONGEST_ENTRY = 128;

    public function __construct(private readonly LawOfAPlace $rules = new LawOfAPlace) {}

    /**
     * The day whose law and whose facts decide this breach, and what makes it that day.
     *
     * @return array{0: CarbonImmutable, 1: string}
     */
    public static function dayOf(LegalRisk $risk, ?string $stated = null): array
    {
        if ($stated !== null && $stated !== '') {
            return [CarbonImmutable::parse($stated), 'the_date_it_was_due'];
        }

        $kept = is_array($risk->conditions) ? $risk->conditions : [];

        if (($kept['on_because'] ?? null) === 'the_day_it_happened') {
            return [CarbonImmutable::parse((string) $kept['on']), 'the_day_it_happened'];
        }

        $due = $risk->obligation?->due_on;

        if ($due !== null) {
            return [CarbonImmutable::parse($due->toDateString()), 'the_duty_it_breaches'];
        }

        return $risk->detected_on === null
            ? [(new EntityClock)->date($risk->loadMissing('legalEntity')->legalEntity), 'today']
            : [CarbonImmutable::parse($risk->detected_on->toDateString()), 'the_day_it_was_found'];
    }

    /**
     * Every approved rule of the place on the day, with what a person would have to answer.
     *
     * @return array{on: string|null, on_because: string|null, rules: list<array<string, mixed>>, contested: list<string>}
     */
    public function rulesFor(LegalRisk $risk, ?int $jurisdictionId = null, ?string $happenedOn = null): array
    {
        $place = $risk->jurisdiction_id === null ? $jurisdictionId : (int) $risk->jurisdiction_id;

        if ($place === null) {
            return ['on' => null, 'on_because' => null, 'rules' => [], 'contested' => []];
        }

        [$on, $because] = self::dayGiven($risk, $happenedOn);
        $found = $this->rules->governingOn($place, $on->toDateString(), RuleOutcome::KINDS);
        $rules = [];

        foreach ($found['governing'] as [$rule, $version]) {
            $version->loadMissing(['packVersion.pack', 'sourceVersions']);

            $rules[] = [
                ...RuleCitation::of($rule, $version, $place),
                'kind' => (string) $rule->kind,
                'asks' => self::questions($version, $place),
            ];
        }

        usort($rules, static fn (array $a, array $b): int => [$a['title'], $a['rule_version_id']] <=> [$b['title'], $b['rule_version_id']]);

        return [
            'on' => $on->toDateString(),
            'on_because' => $because,
            'rules' => $rules,
            'contested' => array_values(array_unique(array_map(static fn (array $row): string => (string) $row['rule_key'], $found['ambiguous']))),
        ];
    }

    /**
     * What to keep on a risk for the rule it names, read again from the company's record.
     *
     * @param  array<string, mixed>  $answers  as {@see self::readAnswers()} gives them
     * @return array{conditions: array<string, mixed>, condition_trace: array<string, mixed>}
     */
    public function weigh(LegalRisk $risk, LegalRuleVersion $version, ?string $happenedOn = null, array $answers = []): array
    {
        [$on, $because] = self::dayGiven($risk, $happenedOn);
        [$verdict, $gaps] = $this->ask($risk, $version, $on, $answers);

        return [
            'conditions' => [
                'rule_version_id' => (int) $version->id,
                'on' => $on->toDateString(),
                'on_because' => $because,
                'expression' => $version->expression,
                'inputs' => self::inputsOf($version),
                'answers' => $answers,
            ],
            'condition_trace' => [
                'answer' => self::STATES[$verdict->answer],
                'checked_at' => CarbonImmutable::now()->toJSON(),
                'conditions' => self::each($verdict->trace),
                'trace' => $verdict->trace,
                'missing' => $verdict->missing,
                'refused' => $verdict->refused,
                'gaps' => $gaps,
            ],
        ];
    }

    /**
     * The same for the rule a risk names already, on what it was told before. Null where it names
     * none.
     *
     * @return array{conditions: array<string, mixed>, condition_trace: array<string, mixed>}|null
     */
    public function weighAgain(LegalRisk $risk): ?array
    {
        if ($risk->legal_rule_version_id === null) {
            return null;
        }

        $version = self::version((int) $risk->legal_rule_version_id);
        $kept = is_array($risk->conditions) ? $risk->conditions : [];
        $isTheSame = (int) ($kept['rule_version_id'] ?? 0) === (int) $risk->legal_rule_version_id;

        return $version === null
            ? null
            : $this->weigh($risk, $version, null, $isTheSame && is_array($kept['answers'] ?? null) ? $kept['answers'] : []);
    }

    /** One version with what reading and citing it needs. */
    public static function version(int $id): ?LegalRuleVersion
    {
        $version = LegalRuleVersion::query()->with(['rule', 'packVersion.pack', 'sourceVersions'])->find($id);

        return $version instanceof LegalRuleVersion && $version->rule instanceof LegalRule ? $version : null;
    }

    /**
     * Why this risk may not name this rule for that day, or nothing.
     *
     * @return list<string>
     */
    public function whyNotThisRule(LegalRisk $risk, LegalRuleVersion $version, ?string $happenedOn): array
    {
        return $risk->jurisdiction_id === null
            ? ['a_rule_needs_a_jurisdiction']
            : $this->rules->whyItDoesNotGovern((int) $risk->jurisdiction_id, $version, self::dayGiven($risk, $happenedOn)[0]->toDateString());
    }

    /**
     * Why a person may not confirm this risk on what is known, or nothing.
     *
     * @param  array{conditions: array<string, mixed>, condition_trace: array<string, mixed>}|null  $weighed
     * @return list<string>
     */
    public static function problemsWithConfirming(?array $weighed): array
    {
        $trace = $weighed['condition_trace'] ?? ['answer' => self::MATCHED, 'refused' => []];

        return match (true) {
            $trace['answer'] === self::MATCHED => [],
            $trace['answer'] === self::NOT_MATCHED => ['a_condition_does_not_hold'],
            in_array(RuleVerdict::COULD_NOT_BE_EVALUATED, $trace['refused'], true) => ['the_rule_cannot_be_checked'],
            default => ['a_condition_is_not_known'],
        };
    }

    /**
     * What a person said, without the blanks, and what is wrong with it.
     *
     * An answer is taken only for what the rule asks of a person. A fact of the company is read from
     * its own record, where it has a source and a date, and is never overruled from here.
     *
     * @param  array<array-key, mixed>  $said
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function readAnswers(LegalRuleVersion $version, array $said): array
    {
        $asked = self::askedOfAPerson($version);
        $answers = [];
        $problems = [];

        foreach ($said as $name => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if (! isset($asked[$name])) {
                $problems[] = 'not_asked:'.$name;
            } elseif (! self::isAnAnswer($asked[$name], $value)) {
                $problems[] = 'not_an_answer:'.$name;
            } else {
                $answers[(string) $name] = $value;
            }
        }

        return [$answers, $problems];
    }

    /**
     * The rule, each of its conditions and what is missing, as the page of one risk shows them.
     *
     * @return array<string, mixed>
     */
    public static function shown(LegalRisk $risk, RiskDisclosure $disclosure): array
    {
        $version = $risk->legal_rule_version_id === null ? null : self::version((int) $risk->legal_rule_version_id);
        $kept = is_array($risk->conditions) ? $risk->conditions : [];
        $trace = is_array($risk->condition_trace) ? $risk->condition_trace : [];
        $isChecked = $version !== null && self::isApproved($version) && in_array($trace['answer'] ?? null, self::STATES, true);
        $answers = is_array($kept['answers'] ?? null) ? $kept['answers'] : [];
        $mayChange = (string) $risk->determination === RiskVocabulary::POSSIBLE && ! $risk->isClosed();

        return [
            'rule' => $version === null ? null : [
                ...RuleCitation::of($version->rule, $version, (int) $version->packVersion?->pack?->jurisdiction_id),
                'is_approved' => self::isApproved($version),
            ],

            // Null where nobody has checked, and where the rule was never approved and has nothing to
            // say. Neither is the same as having checked and not known.
            'answer' => $isChecked ? $trace['answer'] : null,
            'on' => $isChecked ? $kept['on'] : null,
            'on_because' => $isChecked ? $kept['on_because'] : null,
            'checked_at' => $isChecked ? $trace['checked_at'] : null,
            'trace' => $isChecked ? ConditionWords::tree($trace['trace'], self::inputsOf($version), $answers, $disclosure) : null,

            // What would settle it, while it can still be settled: once confirmed, it stays as it was.
            'missing' => $isChecked && $mayChange ? self::missing($risk, $version, $trace) : [],

            // What a person is asked, and what they have said. The words of an answer can name
            // somebody, so they are read by whoever may read the risk's own words.
            'asks' => $version === null ? [] : array_map(static fn (array $one): array => [
                ...$one,
                'value' => $disclosure->parties ? ($answers[$one['input']] ?? null) : null,
                'is_answered' => array_key_exists($one['input'], $answers),
            ], self::questions($version, (int) $risk->jurisdiction_id)),
            'may_change' => $mayChange,
        ];
    }

    // ------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $answers
     * @return array{0: RuleVerdict, 1: array<string, string>}
     */
    private function ask(LegalRisk $risk, LegalRuleVersion $version, CarbonImmutable $on, array $answers): array
    {
        $entity = $risk->legalEntity;

        if ($entity === null || ! self::isApproved($version)) {
            return [RuleVerdict::couldNotBeEvaluated(), []];
        }

        $declared = self::inputsOf($version);
        $supplied = [];

        foreach (self::askedOfAPerson($version) as $name => $spec) {
            $declared[$name] = SupposedEvidence::asSupplied($spec);

            if (array_key_exists($name, $answers)) {
                [$supplied[$name]] = SupposedEvidence::inShape($spec, $answers[$name], closed: true);
            }
        }

        [$evidence, $gaps] = FactEvidence::gather($entity, $declared, $on, $supplied, place: $version);

        try {
            return [RuleEvaluator::evaluate($version->expression, $declared, $evidence), $gaps];
        } catch (Throwable) {
            return [RuleVerdict::couldNotBeEvaluated(), $gaps];
        }
    }

    /**
     * Each condition by the name the rule gives it, and what it came to.
     *
     * @param  array<string, mixed>  $line
     * @return list<array{input: string|null, path: string, state: string, reason: string}>
     */
    private static function each(array $line): array
    {
        if (($line['children'] ?? []) !== []) {
            return array_merge(...array_map(self::each(...), $line['children']));
        }

        return [[
            'input' => isset($line['input']) ? (string) $line['input'] : null,
            'path' => (string) $line['path'],
            'state' => self::STATES[$line['answer']] ?? self::UNKNOWN,
            'reason' => (string) ($line['reason'] ?? ''),
        ]];
    }

    /**
     * @param  array<string, mixed>  $trace
     * @return list<array<string, mixed>>
     */
    private static function missing(LegalRisk $risk, LegalRuleVersion $version, array $trace): array
    {
        if ($trace['answer'] !== self::UNKNOWN) {
            return [];
        }

        // A question put to a person waits for a person, and not for another rule.
        $gaps = array_map(
            static fn (string $gap): string => $gap === 'nobody_supplied_it' ? 'nobody_answered_it' : $gap,
            is_array($trace['gaps'] ?? null) ? $trace['gaps'] : [],
        );

        return MissingFacts::forARule(
            (int) $risk->legal_entity_id,
            self::inputsOf($version),
            is_array($trace['missing'] ?? null) ? $trace['missing'] : [],
            $gaps,
            is_array($trace['refused'] ?? null) ? $trace['refused'] : [],
        );
    }

    /**
     * What a rule asks that only a person can answer for one breach.
     *
     * Not what is protected: a value typed here is kept with the risk, and a protected one is read
     * from its own record or not at all. Not a list in order of size either, which a form cannot take.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function askedOfAPerson(LegalRuleVersion $version): array
    {
        return array_filter(self::inputsOf($version), static fn (mixed $spec): bool => is_array($spec)
            && in_array($spec['source'] ?? null, self::ASKED_OF_A_PERSON, true)
            && ($spec['reads'] ?? RuleInputs::READS_ONE) !== RuleInputs::READS_ORDERED_SET
            && ! ProtectedEvidence::isProtected($spec));
    }

    /** @return list<array<string, mixed>> as a scenario puts its questions, so that one form serves both */
    private static function questions(LegalRuleVersion $version, int $jurisdictionId): array
    {
        $questions = [];

        foreach (self::askedOfAPerson($version) as $name => $spec) {
            $question = ScenarioRun::question($jurisdictionId, (string) $name, $spec, null);
            $called = RuleWords::input((string) $name, $spec);

            $questions[] = [
                ...$question,
                'label' => $called['en'],
                'label_ar' => $called['ar'],

                // What the rule itself names, where nothing closes the list, to choose from or not.
                'suggested' => $question['type'] === RuleInputs::STRING && $question['values'] === []
                    ? RuleExpression::literalsFor($version->expression, [(string) $name])
                    : [],
            ];
        }

        return $questions;
    }

    /** @param  array<string, mixed>  $spec */
    private static function isAnAnswer(array $spec, mixed $value): bool
    {
        $entries = is_array($value) ? array_values($value) : [$value];

        if (count($entries) > self::MOST_ENTRIES || (is_array($value) && ! array_is_list($value))) {
            return false;
        }

        foreach ($entries as $entry) {
            // A float is refused and not rounded: a legal limit met by a binary approximation would
            // be decided by the rounding.
            if (! is_scalar($entry) || is_float($entry) || (is_string($entry) && mb_strlen($entry) > self::LONGEST_ENTRY)) {
                return false;
            }
        }

        $closed = CodedValue::closedList($spec);

        if ($closed !== [] && array_diff(array_map(strval(...), $entries), array_map(strval(...), $closed)) !== []) {
            return false;
        }

        [$shaped, $gap] = SupposedEvidence::inShape($spec, $value, closed: true);

        // Whether it is of the kind the rule declares is the evaluator's to say, and it is asked.
        return $gap === null && RuleEvaluator::evaluate(
            [RuleExpression::KNOWN => ['input' => 'answer']],
            ['answer' => SupposedEvidence::asSupplied($spec)],
            ['answer' => $shaped],
        )->isYes();
    }

    /** @return array{0: CarbonImmutable, 1: string} */
    private static function dayGiven(LegalRisk $risk, ?string $happenedOn): array
    {
        return $happenedOn === null || $happenedOn === ''
            ? self::dayOf($risk)
            : [CarbonImmutable::parse($happenedOn), 'the_day_it_happened'];
    }

    private static function isApproved(LegalRuleVersion $version): bool
    {
        return in_array((string) $version->status, [LegalRuleVersion::ACTIVE, LegalRuleVersion::SUPERSEDED], true);
    }

    /** @return array<string, mixed> */
    private static function inputsOf(LegalRuleVersion $version): array
    {
        return is_array($version->inputs) ? $version->inputs : [];
    }
}
