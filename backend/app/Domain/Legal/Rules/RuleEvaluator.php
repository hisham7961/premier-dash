<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\LegalFactKey;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;

/**
 * The deterministic interpreter: it can only do what a node names.
 *
 * §7: "The deterministic engine executes reviewed rules on typed evidence with exact decimal
 * arithmetic, explicit periods and units." This class is that engine. It has no `eval`, no callable
 * in a node, no string it later runs — the recursion below is the whole of what a rule can cause to
 * happen, which is what makes a model-proposed rule safe to store.
 *
 * ## Three-valued, and `unknown` is not a failure
 *
 * §9: "explicit applicability yes/no/unknown and reasons, with no implicit conversion of unknown to
 * not applicable." So the logic is Kleene's, not boolean:
 *
 * ```
 * all   no if any child is no; otherwise unknown if any child is unknown; otherwise yes
 * any   yes if any child is yes; otherwise unknown if any child is unknown; otherwise no
 * not   yes <-> no, and unknown stays unknown
 * ```
 *
 * The asymmetry is the point: `all` can answer **no** with half its evidence missing, because one
 * failed condition settles it, and `any` can answer **yes** the same way. What neither can do is
 * answer the *determinate* way round — `all` cannot say yes, and `any` cannot say no — while anything
 * it reads is unknown. A VAT registration obligation does not become inapplicable because nobody
 * recorded the turnover.
 *
 * ## No short-circuit
 *
 * Every child is evaluated even once the answer is settled, because the trace is the deliverable and
 * a reader asking "why am I registered for VAT" is owed the state of every condition, not the state
 * of the ones that happened to be visited first. `MAX_NODES` is what keeps that affordable.
 *
 * ## What is a bug and what is merely unknown
 *
 * A malformed **expression** throws. A stored rule holds an expression that passed
 * {@see RuleExpression::problemsWith()} before it was written, and the active ones are frozen by a
 * database trigger, so an expression that fails here has been corrupted or hand-edited — degrading
 * that to `unknown` would present a broken rule as an unanswered question.
 *
 * Malformed **evidence** does not throw. Evidence arrives at run time from a simulator, an import or
 * a model-supplied figure, and the honest report is that the figure could not be used and the answer
 * is therefore unknown — recorded in `refused`, never converted and never rounded into shape.
 *
 * ## Units are checked, never converted
 *
 * A decimal input declares its unit (`currency:AED`, `percent`, `days`); evidence for it must state
 * the same unit. A figure in another currency is refused rather than converted, because converting
 * it would require a rate, and a threshold test decided by an unstated rate is a figure this engine
 * invented. Conversion belongs to the Money module and to a caller who can say which rate applied on
 * which date.
 */
final class RuleEvaluator
{
    public const YES = 'yes';

    public const NO = 'no';

    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const ANSWERS = [self::YES, self::NO, self::UNKNOWN];

    /**
     * Members in one set before it is refused rather than decided.
     *
     * An entity with more recorded rows of one kind than this is a data problem, and a verdict
     * reached over a truncated set would be a verdict about a sample. Refused, never truncated.
     */
    public const MAX_SET_MEMBERS = 500;

    /**
     * Run a validated expression against supplied evidence.
     *
     * @param  mixed  $expression  the stored expression
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $declared  the rule's declared inputs
     * @param  array<string, mixed>  $evidence  name => value; a decimal's value is `['value' => ..., 'unit' => ...]`
     *
     * @throws InvalidArgumentException when the expression itself is not valid
     */
    public static function evaluate(mixed $expression, array $declared, array $evidence): RuleVerdict
    {
        // Both halves, because an expression is only as valid as the declarations it was checked
        // against: `compare` is refused on an unordered type, so a declaration whose type has been
        // corrupted would let an unorderable comparison through as valid.
        $problems = array_merge(
            RuleInputs::problemsWith($declared),
            RuleExpression::problemsWith($expression, $declared),
        );

        if ($problems !== []) {
            throw new InvalidArgumentException(
                'Refusing to evaluate an invalid rule: '.implode(', ', $problems)
                .'. A stored rule is validated before it is written, so this one has been changed '
                .'outside the registry.'
            );
        }

        $missing = [];
        $refused = [];

        /** @var array<string, array{type: string, value: mixed, may_be_more: bool, up_to: string|null}> $resolved */
        $resolved = [];

        foreach (RuleExpression::inputsRead($expression) as $name) {
            $resolved[$name] = [
                'type' => (string) ($declared[$name]['type'] ?? ''),
                'value' => self::resolve($name, $declared[$name], $evidence, $missing, $refused),
                ...self::howMuchMore($declared[$name], $evidence[$name] ?? null),
                // Decided from the declaration, once, before anything is read. See
                // {@see ProtectedEvidence}: the value is never put in the trace for anybody, which
                // is the only arrangement under which a stored trace is safe to serve, to log, to
                // export and to hand an assistant.
                'evidence_is_protected' => ProtectedEvidence::isProtected($declared[$name]),
            ];
        }

        $unused = array_values(array_diff(array_keys($evidence), array_keys($resolved)));
        sort($unused);

        $trace = self::run($expression, $resolved, 'expression');

        return new RuleVerdict(
            answer: is_string($trace['answer']) ? $trace['answer'] : self::UNKNOWN,
            trace: $trace,
            missing: $missing,
            refused: $refused,
            unused: $unused,
        );
    }

    /**
     * One comparison, or `null` when the operator is not one.
     *
     * Extracted so that {@see self::runCompare()} can ask the same question of a hypothetical count
     * as it asks of the recorded one, through the same code. Two spellings of one comparison is how
     * a bound check comes to disagree with the answer it is guarding.
     */
    private static function verdict(string $operator, ?int $comparison): ?bool
    {
        if ($comparison === null) {
            return null;
        }

        return match ($operator) {
            '=' => $comparison === 0,
            '!=' => $comparison !== 0,
            '<' => $comparison < 0,
            '<=' => $comparison <= 0,
            '>' => $comparison > 0,
            '>=' => $comparison >= 0,
            default => null,
        };
    }

    /**
     * Whether the truth may be more than the number given, and how much more.
     *
     * Two ways it can be: the number is how many rows are recorded, or it is a figure or a count that
     * came with its other end in `up_to`. An end of null says that nobody knows how much more.
     *
     * @param  array<string, mixed>  $declaration
     * @return array{may_be_more: bool, up_to: string|null}
     */
    private static function howMuchMore(array $declaration, mixed $supplied): array
    {
        if (self::countsARecordThatIsOpen($declaration)) {
            return ['may_be_more' => true, 'up_to' => null];
        }

        $isAPart = in_array($declaration['source'] ?? null, [RuleInputs::FROM_DERIVED, RuleInputs::FROM_ENTITY], true)
            && is_array($supplied) && array_key_exists('up_to', $supplied);

        return [
            'may_be_more' => $isAPart,
            'up_to' => $isAPart && is_scalar($supplied['up_to']) ? (string) $supplied['up_to'] : null,
        ];
    }

    /**
     * Whether this input's number is how many rows we hold, rather than a figure somebody recorded.
     *
     * `FactEvidence` answers an `integer` input over a multi-row fact kind with the count of rows in
     * force, because for those kinds a row really is a thing: four shareholders are four rows. The
     * count is therefore **a lower bound on how many there are**, exactly as a set read is a lower
     * bound on the set — and a comparison against a lower bound may only be answered where every
     * larger true value would answer the same way. See {@see self::runCompare()}.
     *
     * Decided from the declaration, which carries everything needed: the source, the type and the
     * fact key. `LegalFactKey` owns the partition, so this asks the catalogue rather than
     * reimplementing it — and asking the catalogue is also why no declaration had to change and no
     * stored rule means anything different than it did.
     *
     * @param  array<string, mixed>  $declaration
     */
    private static function countsARecordThatIsOpen(array $declaration): bool
    {
        if (($declaration['type'] ?? '') !== RuleInputs::INTEGER) {
            return false;
        }

        // Named by the one thing that makes the number a row count: the declaration points at a
        // fact kind whose rows are things rather than revisions. The source is not tested
        // separately, and a negative check is why — `RuleInputs` refuses `fact_key` on any source
        // but `fact`, so a `source` test could never be what decided this, and an unreachable
        // condition that a test cannot distinguish is a condition nobody can be sure of.
        //
        // It is also the answer that would stay right if `fact_key` were ever allowed on a
        // `supplied` input to simulate a fact: a caller saying "assume we hold two shareholders"
        // is stating what the *record* holds, which is a lower bound in exactly the same way. A
        // caller who means "assume there are exactly two" is stating completeness, and that is
        // said with a claim rather than by the absence of one.
        $key = $declaration['fact_key'] ?? null;

        return is_string($key)
            && LegalFactKey::exists($key)
            && ! LegalFactKey::recordsOneStateOverTime($key);
    }

    /**
     * The values a comparison must agree on before it may be answered from a lower bound.
     *
     * We hold `$held` rows and the true number is some `n >= $held`. The answer stands only if the
     * comparison gives the same verdict for **every** such `n`. Rather than reason operator by
     * operator — which is where `= k` quietly goes wrong, because `h < k` and `h > k` both make it
     * false while `h = k` makes it true — this derives the test from the shape of a comparison
     * itself.
     *
     * Every comparison in this grammar is decided by `n <=> k`, so the ray `[held, infinity)` meets
     * at most three regions, and the verdict is constant on the ray exactly when it agrees across
     * the regions the ray actually meets:
     *
     * - `n > k` — always met, because the ray is unbounded above.
     * - `n = k` — met when `held <= k`.
     * - `n < k` — met when `held < k`.
     *
     * One representative of each is enough, because the verdict cannot vary within a region.
     *
     * A figure whose other end is known is the stretch `[held, most]` instead of the ray. It meets
     * `n > k` only where `most` lies past `k`, and `n = k` only where `k` lies on it.
     *
     * @return list<string> the numbers to compare, as strings, so nothing is widened to a float
     */
    private static function pointsToAgreeOn(string $held, string $literal, ?string $most = null): array
    {
        try {
            $h = BigDecimal::of($held);
            $k = BigDecimal::of($literal);
            // One past the larger of the two: in the `n > k` region whichever way they compare.
            $m = $most === null ? $h->max($k)->plus(1) : BigDecimal::of($most);
        } catch (MathException) {
            return [];
        }

        $points = $m->isGreaterThan($k) ? [(string) $m] : [];

        if ($h->isLessThanOrEqualTo($k) && $m->isGreaterThanOrEqualTo($k)) {
            $points[] = (string) $k;
        }

        if ($h->isLessThan($k)) {
            $points[] = $held;
        }

        return $points;
    }

    /**
     * One input's evidence, reduced to a usable value or to `null` with a recorded reason.
     *
     * @param  array{type: string, unit?: string, values?: list<string>}  $declaration
     * @param  array<string, mixed>  $evidence
     * @param  list<string>  $missing
     * @param  list<string>  $refused
     */
    private static function resolve(
        string $name,
        array $declaration,
        array $evidence,
        array &$missing,
        array &$refused,
    ): mixed {
        if (! array_key_exists($name, $evidence) || $evidence[$name] === null) {
            // A JSON null is how "we hold no value" arrives, so it is an absence rather than a bad
            // value. The distinction matters: `known` answers no, and nothing is reported as refused.
            $missing[] = $name;

            return null;
        }

        $supplied = $evidence[$name];
        $type = $declaration['type'] ?? '';
        $unit = $declaration['unit'] ?? null;

        // Chosen from the DECLARATION, never from the shape of what arrived — the principle
        // `compare()`'s docblock states, for the same reason: deciding from the shape is how two
        // encodings of one thing come to mean different things.
        //
        // Placed here deliberately. It must follow the absence check above and precede the
        // `elseif (is_array($supplied))` arm below, which refuses every array as `not_a_value`. A
        // set branch written after that arm never runs, and nothing about the code would look
        // wrong.
        if (($declaration['reads'] ?? RuleInputs::READS_ONE) === RuleInputs::READS_ORDERED_SET) {
            return self::resolveOrderedSet($name, $declaration, $supplied, (string) $type, $missing, $refused);
        }

        if (($declaration['reads'] ?? RuleInputs::READS_ONE) === RuleInputs::READS_SET) {
            return self::resolveSet($name, $declaration, $supplied, (string) $type, $missing, $refused);
        }

        if (($declaration['source'] ?? null) === RuleInputs::FROM_ENTITY && is_array($supplied) && array_key_exists('value', $supplied) && array_key_exists('up_to', $supplied)) {
            // How many places are on record, where nobody has said that these are all of them.
            $supplied = $supplied['value'];
        }

        if (is_string($unit)) {
            // Only a figure this platform worked out can say that there may be more of it. Somebody
            // who supplies a number states the number.
            $stated = ($declaration['source'] ?? null) === RuleInputs::FROM_DERIVED ? ['value', 'unit', 'up_to'] : ['value', 'unit'];

            if (! is_array($supplied) || array_diff(array_keys($supplied), $stated) !== []) {
                $refused[] = 'unit_not_stated:'.$name;

                return null;
            }

            if (($supplied['unit'] ?? null) !== $unit) {
                $refused[] = 'unit_differs:'.$name;

                return null;
            }

            if (! self::isAnEndOf($supplied['value'] ?? null, $supplied['up_to'] ?? null)) {
                $refused[] = 'not_a_decimal:'.$name;

                return null;
            }

            $supplied = $supplied['value'] ?? null;

            if ($supplied === null) {
                $missing[] = $name;

                return null;
            }
        } elseif (is_array($supplied)) {
            $refused[] = 'not_a_value:'.$name;

            return null;
        }

        $problems = RuleInputs::problemsWithValue((string) $type, $supplied, $name);

        if ($problems !== []) {
            foreach ($problems as $problem) {
                $refused[] = $problem;
            }

            return null;
        }

        return $supplied;
    }

    /** Whether the other end of a figure is an exact number that is not below the figure itself. */
    private static function isAnEndOf(mixed $value, mixed $upTo): bool
    {
        if ($upTo === null) {
            return true;
        }

        $order = is_scalar($value) && ! is_float($value) && ! is_float($upTo) ? self::compareNumbers($value, $upTo) : null;

        return $order !== null && $order <= 0;
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function run(mixed $node, array $resolved, string $path): array
    {
        /** @var array<string, mixed> $node */
        $operator = (string) array_key_first($node);
        $argument = $node[$operator];

        return match ($operator) {
            RuleExpression::ALL, RuleExpression::ANY => self::runBranch($operator, $argument, $resolved, $path),
            RuleExpression::NOT => self::runNot($argument, $resolved, $path),
            RuleExpression::ALWAYS => self::leaf($operator, $path, self::YES, ['reason' => 'always']),
            RuleExpression::COMPARE => self::runCompare($argument, $resolved, $path),
            RuleExpression::IN => self::runIn($argument, $resolved, $path),
            RuleExpression::ANY_IN, RuleExpression::ALL_IN => self::runSetMembership($operator, $argument, $resolved, $path),
            RuleExpression::ANY_RANKED_IN, RuleExpression::ALL_RANKED_IN => self::runRanked($operator, $argument, $resolved, $path),
            RuleExpression::KNOWN => self::runKnown($argument, $resolved, $path),
            default => self::leaf($operator, $path, self::UNKNOWN, ['reason' => 'unknown_operator']),
        };
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runBranch(string $operator, mixed $argument, array $resolved, string $path): array
    {
        $children = [];

        /** @var list<mixed> $argument */
        foreach ($argument as $index => $child) {
            $children[] = self::run($child, $resolved, $path.'.'.$operator.'['.$index.']');
        }

        $answers = array_column($children, 'answer');

        $settling = $operator === RuleExpression::ALL ? self::NO : self::YES;
        $other = $operator === RuleExpression::ALL ? self::YES : self::NO;

        // One child can settle a branch whatever the rest say; `unknown` only decides the branch when
        // nothing settled it. This is the whole of §9's "no implicit conversion".
        $answer = match (true) {
            in_array($settling, $answers, true) => $settling,
            in_array(self::UNKNOWN, $answers, true) => self::UNKNOWN,
            default => $other,
        };

        return [
            'op' => $operator,
            'path' => $path,
            'answer' => $answer,
            'reason' => $answer === $settling ? 'settled_by_a_child' : ($answer === self::UNKNOWN ? 'a_child_is_unknown' : 'every_child_agrees'),
            'children' => $children,
        ];
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runNot(mixed $argument, array $resolved, string $path): array
    {
        $child = self::run($argument, $resolved, $path.'.not');

        $answer = match ($child['answer']) {
            self::YES => self::NO,
            self::NO => self::YES,
            default => self::UNKNOWN,
        };

        return [
            'op' => RuleExpression::NOT,
            'path' => $path,
            'answer' => $answer,
            'reason' => 'negated',
            'children' => [$child],
        ];
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runCompare(mixed $argument, array $resolved, string $path): array
    {
        /** @var array{input: string, op: string, value: mixed} $argument */
        $name = $argument['input'];
        $operator = $argument['op'];
        $literal = $argument['value'];
        $type = (string) ($resolved[$name]['type'] ?? '');
        $held = $resolved[$name]['value'] ?? null;

        if ($held === null) {
            return self::leaf(RuleExpression::COMPARE, $path, self::UNKNOWN, [
                'reason' => 'no_evidence',
                'input' => $name,
                'op' => $operator,
                'value' => self::shown($literal),
                'evidence_is_protected' => (bool) ($resolved[$name]['evidence_is_protected'] ?? false),
            ]);
        }

        $comparison = self::compare($type, $held, $literal);

        if ($comparison === null) {
            // Two values of one declared type that still cannot be ordered: unreachable while the
            // validator and `resolve()` agree, and reported rather than guessed if they ever do not.
            return self::leaf(RuleExpression::COMPARE, $path, self::UNKNOWN, [
                'reason' => 'incomparable',
                'input' => $name,
                'op' => $operator,
                'value' => self::shown($literal),
                ...self::evidenceShown($name, $resolved, $held),
            ]);
        }

        $answer = self::verdict($operator, $comparison);

        // A row count is a lower bound, so the comparison may only be answered where every larger
        // true count would answer the same way. Without this, `compare(shareholders, '<', 3)` over
        // two recorded shareholders answers a determinate **yes** — which asserts that no third
        // shareholder exists that nobody recorded, and is §9's forbidden conversion in the same
        // place, and for the same reason, as a set operator answering the direction it withholds.
        // A computed figure that came with its other end is held to the same.
        if ($answer !== null && ($resolved[$name]['may_be_more'] ?? false)) {
            foreach (self::pointsToAgreeOn((string) $held, (string) $literal, $resolved[$name]['up_to'] ?? null) as $point) {
                if (self::verdict($operator, self::compareNumbers($point, $literal)) !== $answer) {
                    return self::leaf(RuleExpression::COMPARE, $path, self::UNKNOWN, [
                        'reason' => 'an_unrecorded_row_would_change_this',
                        'input' => $name,
                        'op' => $operator,
                        'value' => self::shown($literal),
                        ...self::evidenceShown($name, $resolved, $held),
                    ]);
                }
            }
        }

        return self::leaf(RuleExpression::COMPARE, $path, $answer === null ? self::UNKNOWN : ($answer ? self::YES : self::NO), [
            'reason' => $answer === null ? 'unknown_comparison' : 'compared',
            'input' => $name,
            'op' => $operator,
            'value' => self::shown($literal),
            ...self::evidenceShown($name, $resolved, $held),
        ]);
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runIn(mixed $argument, array $resolved, string $path): array
    {
        /** @var array{input: string, values: list<mixed>} $argument */
        $name = $argument['input'];
        $values = $argument['values'];
        $type = (string) ($resolved[$name]['type'] ?? '');
        $held = $resolved[$name]['value'] ?? null;

        if ($held === null) {
            return self::leaf(RuleExpression::IN, $path, self::UNKNOWN, [
                'reason' => 'no_evidence',
                'input' => $name,
                'values' => array_map(self::shown(...), $values),
                'evidence_is_protected' => (bool) ($resolved[$name]['evidence_is_protected'] ?? false),
            ]);
        }

        // One of the values listed may be the truth where the number held is only part of it.
        foreach (($resolved[$name]['may_be_more'] ?? false) ? $values : [] as $candidate) {
            if (self::mayStillReach($held, $candidate, $resolved[$name]['up_to'] ?? null)) {
                return self::leaf(RuleExpression::IN, $path, self::UNKNOWN, [
                    'reason' => 'an_unrecorded_row_would_change_this',
                    'input' => $name,
                    'values' => array_map(self::shown(...), $values),
                    ...self::evidenceShown($name, $resolved, $held),
                ]);
            }
        }

        $found = false;

        foreach ($values as $candidate) {
            if (self::compare($type, $held, $candidate) === 0) {
                $found = true;

                break;
            }
        }

        return self::leaf(RuleExpression::IN, $path, $found ? self::YES : self::NO, [
            'reason' => 'membership',
            'input' => $name,
            'values' => array_map(self::shown(...), $values),
            ...self::evidenceShown($name, $resolved, $held),
        ]);
    }

    /** Whether a number that is only part of the truth may come to this one, or already has and may pass it. */
    private static function mayStillReach(mixed $held, mixed $candidate, ?string $most): bool
    {
        $below = self::compareNumbers($held, $candidate);

        return $below !== null && $below <= 0
            && ($most === null || (self::compareNumbers($most, $candidate) ?? -1) >= 0)
            && ! ($most !== null && self::compareNumbers($held, $most) === 0);
    }

    /**
     * One `reads: set` input's evidence, reduced to a {@see HeldSet} or to `null` with a reason.
     *
     * @param  array{type: string, unit?: string, values?: list<string>, reads?: string, source?: string}  $declaration
     * @param  list<string>  $missing
     * @param  list<string>  $refused
     */
    private static function resolveSet(
        string $name,
        array $declaration,
        mixed $supplied,
        string $type,
        array &$missing,
        array &$refused,
    ): ?HeldSet {
        $set = HeldSet::fromEvidence($supplied);

        if ($set === null) {
            // One refusal for every malformation — not an array, a bare list, a bare scalar, a
            // missing `members`, a missing `completeness`, a third key. Spelling them apart would
            // let a caller probe the shape; what matters to the trace is that the set could not be
            // used at all.
            $refused[] = 'not_a_set:'.$name;

            return null;
        }

        if ($set->members === []) {
            // An absence, not a value, and not a refusal. See {@see HeldSet} for the three things
            // this single rule settles — `known` answering no, the two operators never disagreeing
            // about a set with no members, and no vacuous branch existing in either of them.
            $missing[] = $name;

            return null;
        }

        if (! SetCompleteness::exists($set->completeness)) {
            // Never defaulted, in either direction. A default is the whole defect: `?? false`
            // withholds answers nobody needed withheld, and `?? true` fabricates the one answer
            // §9 forbids.
            $refused[] = 'completeness_not_stated:'.$name;

            return null;
        }

        if (! SetCompleteness::claimable((string) ($declaration['source'] ?? ''), $set->completeness)) {
            // The layer that closes `POST legal/.../simulate`. That route hands the request body
            // straight to `evaluate()` and never goes near `FactEvidence`, so a claim checked only
            // where facts are gathered is a claim any holder of `legal.view` can route around.
            // Keyed on the input's declared source, which is in the stored rule.
            $refused[] = 'completeness_not_available_to_this_source:'.$name;

            return null;
        }

        if (count($set->members) > self::MAX_SET_MEMBERS) {
            // Refused, never truncated. Deciding a rule on the first five hundred of an entity's
            // rows is a verdict about a sample presented as a verdict about the entity.
            $refused[] = 'the_set_is_too_large_to_decide:'.$name;

            return null;
        }

        foreach ($set->members as $member) {
            $problems = RuleInputs::problemsWithValue($type, $member, $name);

            if ($problems !== []) {
                // One bad member refuses the whole input. Dropping it would decide the rule on the
                // rest and call that the entity's position.
                foreach ($problems as $problem) {
                    $refused[] = $problem;
                }

                return null;
            }
        }

        return $set;
    }

    /**
     * One `reads: ordered_set` input's evidence, reduced to an {@see OrderedSet} or to `null`.
     *
     * Every refusal {@see self::resolveSet()} makes, plus the two an order adds: the unit the
     * positions are in must be the declared one, and every position must be an exact decimal.
     * Neither is converted and neither is dropped — a position in another unit would order the
     * members by a figure the rule did not name, and a position that cannot be read refuses the
     * whole input rather than ordering the rest and calling that the record.
     *
     * @param  array{type: string, unit?: string, values?: list<string>, reads?: string, source?: string, order_unit?: string}  $declaration
     * @param  list<string>  $missing
     * @param  list<string>  $refused
     */
    private static function resolveOrderedSet(
        string $name,
        array $declaration,
        mixed $supplied,
        string $type,
        array &$missing,
        array &$refused,
    ): ?OrderedSet {
        $set = OrderedSet::fromEvidence($supplied);

        if ($set === null) {
            // One refusal for every malformation, as the unordered path has. A member with no
            // position and a bare list of names are the same finding to a reader of the trace: the
            // set could not be used at all.
            $refused[] = 'not_an_ordered_set:'.$name;

            return null;
        }

        if ($set->entries === []) {
            // An absence rather than a refusal, for the three reasons `HeldSet` states.
            $missing[] = $name;

            return null;
        }

        if ($set->unit !== ($declaration['order_unit'] ?? null)) {
            // Refused, never converted — the rule the scalar decimal path follows, and here it also
            // decides the ORDER rather than only a comparison. A set of holdings ordered by
            // percentage and the same set ordered by paid-up capital are different orders over the
            // same members, so a unit that does not match is not a near miss.
            $refused[] = 'the_order_is_in_another_unit:'.$name;

            return null;
        }

        if (! SetCompleteness::exists($set->completeness)) {
            $refused[] = 'completeness_not_stated:'.$name;

            return null;
        }

        if (! SetCompleteness::claimable((string) ($declaration['source'] ?? ''), $set->completeness)) {
            $refused[] = 'completeness_not_available_to_this_source:'.$name;

            return null;
        }

        if (count($set->entries) > self::MAX_SET_MEMBERS) {
            $refused[] = 'the_set_is_too_large_to_decide:'.$name;

            return null;
        }

        foreach ($set->entries as $entry) {
            $problems = array_merge(
                RuleInputs::problemsWithValue($type, $entry['member'], $name),
                RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $entry['position'], $name),
            );

            if ($problems !== []) {
                foreach ($problems as $problem) {
                    $refused[] = $problem;
                }

                return null;
            }
        }

        return $set;
    }

    /**
     * `any_ranked_in` and `all_ranked_in`: a question of the part of a set the rule reaches.
     *
     * Two gates, in this order, and each withholds for a different reason.
     *
     * ## The record must be closed, in both directions
     *
     * {@see SetCompleteness} shows that what we hold is a lower bound: H ⊆ T. A set *membership*
     * question has one monotone direction out of that — a witness we hold is a witness in the
     * world — which is why `any_in` may answer yes over an open record.
     *
     * An ordered question has **neither**. The selection is "the three largest of T", and an
     * unrecorded row larger than everything in H changes which members that is. So a witness we
     * hold may not be in the true selection at all, and a counterexample we hold may not be either:
     *
     * ```
     * held: alice 40, bob 30, carol 20      rule: are the 3 largest all in {alice, bob, carol}?
     * answering yes asserts that no fourth holder exists above 20 — which nobody claimed
     * ```
     *
     * There is no arrangement of the counts that escapes this, so there is no row for these
     * operators in {@see RuleExpression::NEEDS_A_CLOSED_RECORD} and the gate is unconditional.
     * A `fact`-sourced set may only ever claim the record is open, so an ordered question over
     * recorded facts answers `unknown` until a human attestation exists to close one — which is a
     * governance act with a reviewer and a date, and not something this engine may assume.
     *
     * ## The cut must not be tied, or every selection must agree
     *
     * {@see Ordering} holds this one. Four holders at 25% each and a rule reading "the three
     * largest": there is no such three, and picking one is picking by insertion order.
     *
     * ## The trace states the tie either way
     *
     * Counts only — `certainly_selected`, `tied_at_the_cut`, `places_left_at_the_cut` and the two
     * tallies — and never a member and never a position. A tied shareholding is a shareholding,
     * and `ObligationEngine` persists this trace into `legal_obligations.applicability_reason`
     * where any holder of `legal.view` reads it.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runRanked(string $operator, mixed $argument, array $resolved, string $path): array
    {
        /** @var array{input: string, from: string, take: int, values: list<mixed>} $argument */
        $name = $argument['input'];
        $values = $argument['values'];
        $type = (string) ($resolved[$name]['type'] ?? '');
        $held = $resolved[$name]['value'] ?? null;

        $stated = [
            'input' => $name,
            'values' => array_map(self::shown(...), $values),
            'from' => $argument['from'],
            'places_asked_for' => $argument['take'],
        ];

        if (! $held instanceof OrderedSet) {
            return self::leaf($operator, $path, self::UNKNOWN, ['reason' => 'no_evidence', ...$stated]);
        }

        if (! SetCompleteness::isClosed($held->completeness)) {
            return self::leaf($operator, $path, self::UNKNOWN, [
                'reason' => 'the_order_rests_on_rows_nobody_promised_were_all_of_them',
                ...$stated,
                'completeness' => $held->completeness,
            ]);
        }

        $cut = Ordering::cut($held->entries, $argument['from'], $argument['take'], $type, $values);

        if ($cut === null) {
            // Two positions of one declared type that still cannot be ordered: unreachable while
            // `resolveOrderedSet()` and the validator agree, and reported rather than guessed at if
            // they ever do not.
            return self::leaf($operator, $path, self::UNKNOWN, [
                'reason' => 'incomparable',
                ...$stated,
                'completeness' => $held->completeness,
            ]);
        }

        $answer = Ordering::everySelectionAnswers(RuleExpression::ORDERED_OPERATORS[$operator], $cut);
        $tied = Ordering::isTied($cut);

        return self::leaf($operator, $path, $answer ?? self::UNKNOWN, [
            'reason' => match (true) {
                $answer === null => 'the_order_is_tied_where_the_rule_cuts_it',
                $tied => 'every_admissible_selection_agrees_despite_the_tie',
                default => 'the_selection_is_settled',
            },
            ...$stated,
            'places_selected' => $cut['selected'],
            'certainly_selected' => $cut['certain'],
            'certainly_selected_in_the_list' => $cut['certain_in_the_list'],
            'tied_at_the_cut' => $cut['tied'],
            'tied_at_the_cut_in_the_list' => $cut['tied_in_the_list'],
            'places_left_at_the_cut' => $cut['places'],
            'the_cut_is_tied' => $tied,
            'completeness' => $held->completeness,
        ]);
    }

    /**
     * Whether a set member equals one of a rule's literals, under the member's declared type.
     *
     * The one thing {@see Ordering} needs from this class and the only reason either is public:
     * `country_code` matches case-insensitively and `string` exactly, and a second spelling of that
     * distinction is how `ae` would come to mean one thing in a set question and another in an
     * ordered one. {@see self::compare()} stays private, because the *ordering* half of it has no
     * caller outside this class and exposing it would invite one.
     */
    public static function membersMatch(string $type, mixed $member, mixed $literal): bool
    {
        return self::compare($type, $member, $literal) === 0;
    }

    /**
     * `any_in` and `all_in`: the two questions a rule may ask of a set, and the one each forfeits.
     *
     * The asymmetry is {@see SetCompleteness}'s containment made executable, and it is the whole
     * deliverable. With H the members we hold and T the true set, H ⊆ T:
     *
     * ```
     * any_in   a member of H inside the list  -> yes, whatever the claim says
     *          no member of H inside it, record closed    -> no
     *          no member of H inside it, record open      -> UNKNOWN
     * all_in   a member of H outside the list -> no, whatever the claim says
     *          every member inside, record closed         -> yes
     *          every member inside, record open           -> UNKNOWN
     * ```
     *
     * The yes of `any_in` and the no of `all_in` are *monotone*: a witness we hold is a witness in
     * the world, and a counterexample we hold cannot be rescued by rows we have not seen. The other
     * direction asserts that no unseen row exists, which nobody claimed.
     *
     * The gate is **inside the leaf**, not applied to its answer afterwards. `not(unknown)` is
     * unknown and cannot launder anything; `not(a fabricated no)` is a fabricated yes. Withholding
     * at the leaf is the only placement `not` cannot defeat.
     *
     * Which direction each operator forfeits is read from
     * {@see RuleExpression::NEEDS_A_CLOSED_RECORD} rather than written into the arms, so it is one
     * stated fact rather than a property of two pieces of control flow.
     *
     * The trace carries the **count** of matching members and not the members. A set read is
     * restricted to kinds `LegalFactKey::isSensitive()` calls open, so no member is protected — but
     * `ObligationEngine` persists this trace into `applicability_reason` and serves it, and the
     * members of a set are the kind of thing that stops being open the moment somebody adds a kind.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runSetMembership(string $operator, mixed $argument, array $resolved, string $path): array
    {
        /** @var array{input: string, values: list<mixed>} $argument */
        $name = $argument['input'];
        $values = $argument['values'];
        $type = (string) ($resolved[$name]['type'] ?? '');
        $held = $resolved[$name]['value'] ?? null;
        $shownValues = array_map(self::shown(...), $values);

        // An ordered set answers the unordered question too, over its members alone. Normalised
        // here rather than in `resolve()` so that one input can be asked both questions without the
        // curator declaring the same facts twice — and so that the ordered envelope is still read
        // as the ordered one by `runRanked()`, which needs the positions this view drops.
        if ($held instanceof OrderedSet) {
            $held = $held->asHeldSet();
        }

        if (! $held instanceof HeldSet) {
            return self::leaf($operator, $path, self::UNKNOWN, [
                'reason' => 'no_evidence',
                'input' => $name,
                'values' => $shownValues,
            ]);
        }

        $inside = 0;

        foreach ($held->members as $member) {
            foreach ($values as $candidate) {
                if (self::compare($type, $member, $candidate) === 0) {
                    $inside++;

                    break;
                }
            }
        }

        $outside = count($held->members) - $inside;
        $closed = SetCompleteness::isClosed($held->completeness);

        // The answer each operator may give from what we hold alone, and the one it may not.
        [$monotone, $itsAnswer] = $operator === RuleExpression::ANY_IN
            ? [$inside > 0, self::YES]
            : [$outside > 0, self::NO];

        $withheld = RuleExpression::NEEDS_A_CLOSED_RECORD[$operator];

        $answer = match (true) {
            $monotone => $itsAnswer,
            $closed => $withheld,
            default => self::UNKNOWN,
        };

        return self::leaf($operator, $path, $answer, [
            'reason' => match (true) {
                $monotone && $operator === RuleExpression::ANY_IN => 'a_member_is_in_the_list',
                $monotone => 'a_member_is_outside_the_list',
                $closed && $operator === RuleExpression::ANY_IN => 'no_member_is_in_the_list_and_the_record_is_closed',
                $closed => 'every_member_is_in_the_list_and_the_record_is_closed',
                $operator === RuleExpression::ANY_IN => 'no_member_is_in_the_list_but_the_record_is_open',
                default => 'every_member_is_in_the_list_but_the_record_is_open',
            },
            'input' => $name,
            'values' => $shownValues,
            'members_in_the_list' => $inside,
            'members_outside_the_list' => $outside,
            'completeness' => $held->completeness,
        ]);
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function runKnown(mixed $argument, array $resolved, string $path): array
    {
        /** @var array{input: string} $argument */
        $name = $argument['input'];

        // The one operator that never answers unknown: it asks about this platform's evidence, not
        // about the world, and the platform always knows whether it holds a usable value.
        return self::leaf(RuleExpression::KNOWN, $path, ($resolved[$name]['value'] ?? null) === null ? self::NO : self::YES, [
            'reason' => 'knowledge',
            'input' => $name,
            // It never carried a value and still does not, but it names an input — and a reader
            // asking "what did this rule look at" is owed the same answer here as anywhere else.
            'evidence_is_protected' => (bool) ($resolved[$name]['evidence_is_protected'] ?? false),
        ]);
    }

    /**
     * What a leaf publishes about the evidence it read.
     *
     * Always both keys, for whatever the input turned out to be. `evidence_is_protected` is on
     * every leaf that names an input, true or false — {@see SetCompleteness} states the reason this
     * module keeps returning to: *"a default is exactly what must not exist here"*. A flag that
     * appeared only when it was true would be read, by the one reader who matters, as its absence
     * meaning nothing was protected.
     *
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private static function evidenceShown(string $name, array $resolved, mixed $held): array
    {
        $protected = (bool) ($resolved[$name]['evidence_is_protected'] ?? false);

        return [
            'evidence' => $protected ? ProtectedEvidence::mask() : self::shown($held),
            'evidence_is_protected' => $protected,
        ];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private static function leaf(string $operator, string $path, string $answer, array $detail): array
    {
        return ['op' => $operator, 'path' => $path, 'answer' => $answer, ...$detail, 'children' => []];
    }

    /**
     * -1, 0, 1, or null when the two cannot be compared.
     *
     * The declared type decides the semantics, never the shape of the value. Deciding from the shape
     * is how `'AE'` and a two-letter entity form would come to be compared case-insensitively while a
     * three-letter one would not — a distinction nobody wrote, visible only to whoever next had to
     * explain a verdict.
     *
     * - `decimal` and `integer` go through `BigDecimal`, so `'375000.00'` equals `375000` and nothing
     *   is ever widened to a float.
     * - `date` compares as a string: an ISO-8601 date sorts lexically by construction, which is most
     *   of why §7's clock is written that way.
     * - `country_code` compares case-insensitively. ISO-3166 is canonically upper-case, and a rule
     *   that refused `ae` while accepting `AE` would be a trap rather than a distinction.
     * - `boolean` and `string` compare exactly. An ordered comparison on either is refused at
     *   validation, so only equality reaches here, and 1 means "differs" rather than "is greater".
     */
    private static function compare(string $type, mixed $held, mixed $literal): ?int
    {
        return match ($type) {
            RuleInputs::DECIMAL, RuleInputs::INTEGER => self::compareNumbers($held, $literal),
            RuleInputs::BOOLEAN => is_bool($held) && is_bool($literal) ? ($held === $literal ? 0 : 1) : null,
            RuleInputs::COUNTRY_CODE => is_string($held) && is_string($literal)
                ? strtoupper($held) <=> strtoupper($literal)
                : null,
            RuleInputs::STRING, RuleInputs::DATE => is_string($held) && is_string($literal) ? $held <=> $literal : null,
            default => null,
        };
    }

    private static function compareNumbers(mixed $held, mixed $literal): ?int
    {
        // A float never reaches here: `RuleInputs` refuses it on the way in, and accepting one would
        // be the single place where an inexact figure could decide a threshold.
        if (is_float($held) || is_float($literal)) {
            return null;
        }

        try {
            return BigDecimal::of(is_int($held) ? $held : (string) $held)
                ->compareTo(BigDecimal::of(is_int($literal) ? $literal : (string) $literal));
        } catch (MathException) {
            return null;
        }
    }

    /** Values go into the trace as they will be read, not as PHP spells them. */
    private static function shown(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
