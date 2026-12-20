<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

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

        /** @var array<string, array{type: string, value: mixed}> $resolved */
        $resolved = [];

        foreach (RuleExpression::inputsRead($expression) as $name) {
            $resolved[$name] = [
                'type' => (string) ($declared[$name]['type'] ?? ''),
                'value' => self::resolve($name, $declared[$name], $evidence, $missing, $refused),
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

        if (is_string($unit)) {
            if (! is_array($supplied) || array_diff(array_keys($supplied), ['value', 'unit']) !== []) {
                $refused[] = 'unit_not_stated:'.$name;

                return null;
            }

            if (($supplied['unit'] ?? null) !== $unit) {
                $refused[] = 'unit_differs:'.$name;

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
                'evidence' => self::shown($held),
            ]);
        }

        $answer = match ($operator) {
            '=' => $comparison === 0,
            '!=' => $comparison !== 0,
            '<' => $comparison < 0,
            '<=' => $comparison <= 0,
            '>' => $comparison > 0,
            '>=' => $comparison >= 0,
            default => null,
        };

        return self::leaf(RuleExpression::COMPARE, $path, $answer === null ? self::UNKNOWN : ($answer ? self::YES : self::NO), [
            'reason' => $answer === null ? 'unknown_comparison' : 'compared',
            'input' => $name,
            'op' => $operator,
            'value' => self::shown($literal),
            'evidence' => self::shown($held),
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
            ]);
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
            'evidence' => self::shown($held),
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
        ]);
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
