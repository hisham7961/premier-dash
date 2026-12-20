<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * The grammar a legal rule is written in, and the validator that keeps it closed.
 *
 * §6: "Approved rules must use a restricted, validated declarative DSL or equivalent typed
 * structured rule representation; no arbitrary code, SQL, eval or model-generated executable
 * scripts." That sentence rules out every design where the rule is a string somebody later runs.
 * What is left is a tree of typed nodes, each of which this class recognises or refuses, and an
 * interpreter ({@see RuleEvaluator}) that can only do what the node names.
 *
 * The practical consequence is that a model may write a rule. §7 permits exactly that — "AI may
 * propose rules, parse texts, flag ambiguities and draft analyses" — and it is only safe because a
 * proposal is data in this shape rather than code: the worst a malformed or malicious proposal can
 * do is fail validation, and the worst a *valid* one can do is be wrong about the law, which is what
 * the review and the citation requirement are for.
 *
 * ## The grammar
 *
 * One node is one array with exactly one operator key.
 *
 * ```
 * ['all'     => [node, ...]]                    every child holds
 * ['any'     => [node, ...]]                    at least one child holds
 * ['not'     => node]                           the child does not hold
 * ['always'  => true]                           holds unconditionally in this jurisdiction
 * ['compare' => ['input' => name, 'op' => '>=', 'value' => '375000']]
 * ['in'      => ['input' => name, 'values' => [v, ...]]]
 * ['known'   => ['input' => name]]               this platform holds a value for it
 * ```
 *
 * There is deliberately no arithmetic. A threshold comparison is `compare`; a *computed* threshold —
 * "revenue less exempt supplies" — is a question about the evidence, and belongs in the typed input
 * that supplies it, where it can be derived from recorded figures with exact decimals and explained.
 * Putting arithmetic in the rule would make the rule the place where a number is invented.
 *
 * ## Why `known` exists, and why it is the only escape from `unknown`
 *
 * §9: "explicit applicability yes/no/unknown and reasons, with no implicit conversion of unknown to
 * not applicable." The evaluator therefore answers `unknown` whenever it reads an input nobody has
 * supplied, and `unknown` propagates. That is right, and it would also make some real rules
 * unwritable: "a company with no recorded tax residency is treated as non-resident" is a statement
 * the law does make, and it is *about* the absence.
 *
 * `known` is how a rule says that, visibly. It asks a question about this platform's evidence rather
 * than about the world, so it always answers yes or no, and a reader of the rule can see that the
 * absence was handled on purpose. The conversion §9 forbids is the silent one.
 *
 * ## Bounds
 *
 * A grammar with no depth or size limit is an denial-of-service vector the moment a rule can be
 * proposed by a model or imported from a file. Both are capped, and a rule that exceeds either is
 * refused at validation rather than at evaluation — a rule that validates must be safe to run.
 */
final class RuleExpression
{
    /** Boolean composition. */
    public const ALL = 'all';

    public const ANY = 'any';

    public const NOT = 'not';

    /** Leaves. */
    public const ALWAYS = 'always';

    public const COMPARE = 'compare';

    public const IN = 'in';

    public const KNOWN = 'known';

    /** @var list<string> */
    public const OPERATORS = [
        self::ALL, self::ANY, self::NOT, self::ALWAYS, self::COMPARE, self::IN, self::KNOWN,
    ];

    /**
     * The comparisons a rule may make.
     *
     * No `like`, no regular expression, no arithmetic. A pattern match against a legal value is a
     * taxonomy question pretending to be a string question, and the answer belongs in a declared
     * vocabulary that somebody reviewed.
     *
     * @var list<string>
     */
    public const COMPARISONS = ['=', '!=', '<', '<=', '>', '>='];

    /** Comparisons that only make sense on an ordered type. */
    private const ORDERED_COMPARISONS = ['<', '<=', '>', '>='];

    /** Deep enough for any real statutory condition; shallow enough to read. */
    public const MAX_DEPTH = 12;

    /** A rule with more nodes than this is a pack, not a rule. */
    public const MAX_NODES = 200;

    /**
     * What is wrong with this expression, or an empty list.
     *
     * Returns problems rather than throwing, for the reason `LegalFactKey::problemsWith()` does: a
     * reviewer reading a proposed rule should see everything wrong with it at once, and an import
     * should report every bad rule instead of stopping at the first.
     *
     * @param  mixed  $expression  the decoded expression, exactly as it would be stored
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $inputs  the declared inputs, from `RuleInputs`
     * @return list<string>
     */
    public static function problemsWith(mixed $expression, array $inputs): array
    {
        $problems = [];
        $nodes = 0;

        self::walk($expression, $inputs, 1, $problems, $nodes, 'expression');

        if ($nodes > self::MAX_NODES) {
            $problems[] = 'too_large:expression';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Every input name this expression reads.
     *
     * Used to check the declared input list against what the rule actually asks for — a declared
     * input nobody reads is a reviewer being shown a question the rule never puts, and §7's
     * "missing inputs" trace would name it as missing for no reason.
     *
     * @return list<string>
     */
    public static function inputsRead(mixed $expression): array
    {
        $names = [];
        self::collectInputs($expression, $names);
        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * A digest of the expression, stable under key order.
     *
     * The same role `SourceDigest` plays for a text: it is what makes §4's "changes invalidate
     * approval" mechanical. Canonicalised by sorting keys recursively, so that two encodings of the
     * same rule hash alike and a reviewer is never asked to re-approve a reordering.
     */
    public static function digest(mixed $expression): string
    {
        return hash('sha256', (string) json_encode(
            self::canonical($expression),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    /** Recursively sort object keys so the digest does not depend on encoding order. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $out = [];

        foreach ($value as $key => $item) {
            $out[$key] = self::canonical($item);
        }

        if (! array_is_list($out)) {
            ksort($out);
        }

        return $out;
    }

    /**
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $inputs
     * @param  list<string>  $problems
     */
    private static function walk(
        mixed $node,
        array $inputs,
        int $depth,
        array &$problems,
        int &$nodes,
        string $path,
    ): void {
        $nodes++;

        if ($nodes > self::MAX_NODES) {
            return;
        }

        if ($depth > self::MAX_DEPTH) {
            $problems[] = 'too_deep:'.$path;

            return;
        }

        if (! is_array($node) || $node === []) {
            $problems[] = 'not_a_node:'.$path;

            return;
        }

        $keys = array_keys($node);

        if (count($keys) !== 1 || ! is_string($keys[0])) {
            // Two operator keys in one node is the ambiguity that makes an interpreter guess. A rule
            // that has to be guessed at is not a rule a figure may be computed from.
            $problems[] = 'not_one_operator:'.$path;

            return;
        }

        $operator = $keys[0];
        $argument = $node[$operator];

        if (! in_array($operator, self::OPERATORS, true)) {
            $problems[] = 'unknown_operator:'.$operator;

            return;
        }

        match ($operator) {
            self::ALL, self::ANY => self::walkBranch($operator, $argument, $inputs, $depth, $problems, $nodes, $path),
            self::NOT => self::walk($argument, $inputs, $depth + 1, $problems, $nodes, $path.'.not'),
            self::ALWAYS => self::checkAlways($argument, $problems, $path),
            self::COMPARE => self::checkCompare($argument, $inputs, $problems, $path),
            self::IN => self::checkIn($argument, $inputs, $problems, $path),
            self::KNOWN => self::checkKnown($argument, $inputs, $problems, $path),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  list<string>  $problems
     */
    private static function walkBranch(
        string $operator,
        mixed $argument,
        array $inputs,
        int $depth,
        array &$problems,
        int &$nodes,
        string $path,
    ): void {
        if (! is_array($argument) || ! array_is_list($argument) || $argument === []) {
            // An empty `all` is vacuously true and an empty `any` is vacuously false, which are both
            // answers nobody wrote on purpose. Refused rather than given a convention.
            $problems[] = 'needs_children:'.$path.'.'.$operator;

            return;
        }

        foreach ($argument as $index => $child) {
            self::walk($child, $inputs, $depth + 1, $problems, $nodes, $path.'.'.$operator.'['.$index.']');
        }
    }

    /** @param list<string> $problems */
    private static function checkAlways(mixed $argument, array &$problems, string $path): void
    {
        if ($argument !== true) {
            // `['always' => false]` would be a rule that never applies, which is a rule nobody should
            // have written rather than a rule to evaluate. Say so instead of honouring it.
            $problems[] = 'always_is_only_true:'.$path;
        }
    }

    /**
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $inputs
     * @param  list<string>  $problems
     */
    private static function checkCompare(mixed $argument, array $inputs, array &$problems, string $path): void
    {
        if (! is_array($argument)) {
            $problems[] = 'not_a_comparison:'.$path;

            return;
        }

        $extra = array_diff(array_keys($argument), ['input', 'op', 'value']);

        if ($extra !== []) {
            $problems[] = 'unknown_keys:'.$path.'.compare';
        }

        $name = $argument['input'] ?? null;
        $operator = $argument['op'] ?? null;
        $value = $argument['value'] ?? null;

        if (! is_string($name) || $name === '') {
            $problems[] = 'missing:input:'.$path;

            return;
        }

        $declared = $inputs[$name] ?? null;

        if ($declared === null) {
            // The rule asks a question nobody declared, so nothing can supply the answer and the
            // trace would report it as permanently missing. Caught here instead.
            $problems[] = 'undeclared_input:'.$name;

            return;
        }

        if (! is_string($operator) || ! in_array($operator, self::COMPARISONS, true)) {
            $problems[] = 'unknown_comparison:'.$path;

            return;
        }

        $type = (string) ($declared['type'] ?? '');

        if (in_array($operator, self::ORDERED_COMPARISONS, true) && ! RuleInputs::isOrdered($type)) {
            // `>` on a country code is a question with no meaning, and an interpreter that answered
            // it would be inventing an ordering nobody legislated.
            $problems[] = 'not_ordered:'.$name;
        }

        $problems = array_merge($problems, RuleInputs::problemsWithValue($type, $value, $name));
    }

    /**
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $inputs
     * @param  list<string>  $problems
     */
    private static function checkIn(mixed $argument, array $inputs, array &$problems, string $path): void
    {
        if (! is_array($argument)) {
            $problems[] = 'not_a_membership:'.$path;

            return;
        }

        if (array_diff(array_keys($argument), ['input', 'values']) !== []) {
            $problems[] = 'unknown_keys:'.$path.'.in';
        }

        $name = $argument['input'] ?? null;
        $values = $argument['values'] ?? null;

        if (! is_string($name) || $name === '') {
            $problems[] = 'missing:input:'.$path;

            return;
        }

        $declared = $inputs[$name] ?? null;

        if ($declared === null) {
            $problems[] = 'undeclared_input:'.$name;

            return;
        }

        if (! is_array($values) || ! array_is_list($values) || $values === []) {
            $problems[] = 'needs_values:'.$path.'.in';

            return;
        }

        $type = (string) ($declared['type'] ?? '');

        foreach ($values as $value) {
            $problems = array_merge($problems, RuleInputs::problemsWithValue($type, $value, $name));
        }
    }

    /**
     * @param  array<string, array{type: string, unit?: string, values?: list<string>}>  $inputs
     * @param  list<string>  $problems
     */
    private static function checkKnown(mixed $argument, array $inputs, array &$problems, string $path): void
    {
        if (! is_array($argument) || array_diff(array_keys($argument), ['input']) !== []) {
            $problems[] = 'not_a_knowledge_check:'.$path;

            return;
        }

        $name = $argument['input'] ?? null;

        if (! is_string($name) || $name === '') {
            $problems[] = 'missing:input:'.$path;

            return;
        }

        if (! array_key_exists($name, $inputs)) {
            $problems[] = 'undeclared_input:'.$name;
        }
    }

    /** @param list<string> $names */
    private static function collectInputs(mixed $node, array &$names): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $argument) {
            if (in_array($key, [self::COMPARE, self::IN, self::KNOWN], true)
                && is_array($argument)
                && is_string($argument['input'] ?? null)) {
                $names[] = $argument['input'];

                continue;
            }

            if (is_array($argument)) {
                if ($key === self::NOT) {
                    self::collectInputs($argument, $names);

                    continue;
                }

                foreach ($argument as $child) {
                    self::collectInputs($child, $names);
                }
            }
        }
    }
}
