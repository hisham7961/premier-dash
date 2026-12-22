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

    /**
     * Questions about a set rather than about one value.
     *
     * `in` asks whether the one value we hold is in a list. These ask whether *any* or *all* of
     * what we hold is, which is a different question and not a variation on it: fourteen of the
     * seventeen fact kinds record one row per thing, so "is any of this entity's licensed
     * activities in Schedule 2?" had no expression in this grammar at all. A scalar read of such a
     * kind answers `the_entity_has_several_and_the_rule_reads_one` the moment a second row is in
     * force, which is right — the alternative is picking a row — and left the question unwritable.
     *
     * There is deliberately no `none_in`: `['not' => ['any_in' => ...]]` is exactly it, and
     * `not` maps unknown to unknown, so the composition cannot launder a withheld answer into a
     * determinate one. This grammar refuses redundancy — no arithmetic, no `like`, no regular
     * expression — and an operator another operator already expresses is the same kind of cost.
     *
     * `all_in` is *not* redundant in the same way. `all_in(X, V)` is `not(any_in(X, V̄))`, and V̄ is
     * the complement of a declared vocabulary: enumerating 249 country codes to ask one question is
     * not expressing it.
     */
    public const ANY_IN = 'any_in';

    public const ALL_IN = 'all_in';

    /**
     * Questions about a *part* of a set, named by rank.
     *
     * "The three largest shareholders", "the earliest expiry", "the two smallest holdings". A
     * statute names a part of a set as often as it names the whole of one, and `any_in` and
     * `all_in` cannot express it: they quantify over every member, and dropping the ones a rule
     * does not reach is not something a membership question can do.
     *
     * Four keys, and each of them is there because the answer is not reproducible without it —
     * `input`, the set; `from`, which end of the order ({@see Ordering::ENDS}); `take`, how many
     * places; `values`, the literals. The end is stated rather than conventional because "the
     * three largest" and "the three earliest" are the same question over opposite orders, and a
     * default would make one of them the one nobody wrote.
     *
     * {@see Ordering} holds the hard part: what happens when the order runs out at exactly the
     * place the rule cuts it, which is a tie, and which this grammar answers by refusing to pick
     * rather than by picking.
     *
     * These are **not** in {@see self::SET_OPERATORS}. A set operator forfeits one of its two
     * answers over an open record and keeps the other; an ordered one forfeits both, because an
     * unrecorded row could be larger than everything we hold and change which members are selected
     * at all — so neither direction is monotone and there is nothing to put in
     * {@see self::NEEDS_A_CLOSED_RECORD}. See {@see self::ORDERED_OPERATORS}.
     */
    public const ANY_RANKED_IN = 'any_ranked_in';

    public const ALL_RANKED_IN = 'all_ranked_in';

    /** @var list<string> */
    public const OPERATORS = [
        self::ALL, self::ANY, self::NOT, self::ALWAYS, self::COMPARE, self::IN, self::KNOWN,
        self::ANY_IN, self::ALL_IN, self::ANY_RANKED_IN, self::ALL_RANKED_IN,
    ];

    /** @var list<string> */
    public const SET_OPERATORS = [self::ANY_IN, self::ALL_IN];

    /**
     * The operators that select by rank, and the quantifier each puts over the selection.
     *
     * Keyed rather than listed, because the quantifier is what {@see Ordering::everySelectionAnswers()}
     * switches on and a second mapping of operator to quantifier would be a second place for the
     * two to disagree. The values are {@see self::ANY} and {@see self::ALL} — the same two words
     * the boolean branches use, for the same meaning over a different collection.
     *
     * Every one of these needs a closed record in **both** directions, which is why they are a
     * separate list rather than rows in {@see self::NEEDS_A_CLOSED_RECORD}: that table records
     * which single answer an operator forfeits, and an operator that forfeits both has no row to
     * write there.
     *
     * @var array<string, string>
     */
    public const ORDERED_OPERATORS = [
        self::ANY_RANKED_IN => self::ANY,
        self::ALL_RANKED_IN => self::ALL,
    ];

    /**
     * The answer each set operator may not give without a closed record.
     *
     * Read by {@see RuleEvaluator::runSetMembership()} rather than written into each arm, so that
     * which direction an operator forfeits is one stated fact a coverage test can check instead of
     * a property of two pieces of control flow. See {@see SetCompleteness} for why there is a
     * forfeit at all: what we hold is a lower bound on what there is, so `any_in` may witness a
     * match but may not rule one out, and `all_in` may produce a counterexample but may not
     * certify that none exists.
     *
     * @var array<string, string>
     */
    public const NEEDS_A_CLOSED_RECORD = [
        self::ANY_IN => RuleEvaluator::NO,
        self::ALL_IN => RuleEvaluator::YES,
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
     * Literals in one set question.
     *
     * A statutory schedule is long; a list this long is a vocabulary that belongs in the input's
     * declared `values`. Capped on the new operators only, for the reason in
     * {@see self::checkMembership()}.
     */
    public const MAX_SET_VALUES = 1000;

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
     * Every value this expression tests these inputs against.
     *
     * What a rule *names*, as distinct from what it answers: a licensing rule that lists three
     * activities says nothing about a fourth, and only the list can show that.
     *
     * @param  list<string>  $inputs
     * @return list<string>
     */
    public static function literalsFor(mixed $expression, array $inputs): array
    {
        $found = [];
        self::collectLiterals($expression, $inputs, $found);

        return array_values(array_unique($found));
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
            self::IN => self::checkMembership(self::IN, $argument, $inputs, $problems, $path),
            self::ANY_IN, self::ALL_IN => self::checkMembership($operator, $argument, $inputs, $problems, $path),
            self::ANY_RANKED_IN, self::ALL_RANKED_IN => self::checkRanked($operator, $argument, $inputs, $problems, $path),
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

        if (RuleInputs::isASetReading((string) ($declared['reads'] ?? RuleInputs::READS_ONE))) {
            // A set asked a scalar question would have to pick a member, which is the ambiguity the
            // gap `the_entity_has_several_and_the_rule_reads_one` exists to refuse. Checked here as
            // well as in `checkMembership()` because `compare` does not share that path, and a
            // reading enforced on two of the three operators that read a value is not enforced.
            //
            // An **ordered** set is the one that makes this tempting: it carries a figure per
            // member, so `compare` over it reads as if it could ask about "the largest". It cannot
            // — the comparison would have to name which member's figure it meant, and the ordered
            // operators are where that is said.
            $problems[] = 'a_set_cannot_be_read_as_one_value:'.$name;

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
     * `in`, `any_in` and `all_in`: one input, one list of literals, three different questions.
     *
     * One validator for the three, with the operator as a parameter rather than hard-coded into
     * the problem paths, because `RuleExpressionTest::the_path_in_a_problem_says_where_to_look`
     * pins that a problem names the node it is about — a set operator reporting `...in` would send
     * a reviewer to the wrong node.
     *
     * The reading cross-check is the point of the shared path. An input is read one way in one
     * rule: a `reads: set` input asked a scalar question would have to pick a member, and a
     * `reads: one` input asked a set question has no set to ask about. Both are refused here, in
     * the **expression**, which matters for a reason beyond tidiness — `expression_digest` covers
     * the expression and `LegalRuleRegistry::activationPayload()` does not carry `inputs`, so a
     * check that lives only against the declarations is a check outside §4's approval binding.
     *
     * @param  array<string, array{type: string, unit?: string, values?: list<string>, reads?: string}>  $inputs
     * @param  list<string>  $problems
     */
    private static function checkMembership(
        string $operator,
        mixed $argument,
        array $inputs,
        array &$problems,
        string $path,
    ): void {
        if (! is_array($argument)) {
            $problems[] = 'not_a_membership:'.$path;

            return;
        }

        if (array_diff(array_keys($argument), ['input', 'values']) !== []) {
            $problems[] = 'unknown_keys:'.$path.'.'.$operator;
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

        // Both set readings, because an ordered set is a set with more stated about it: asking
        // `any_in` of a `reads: ordered_set` input is a question the evidence answers, and refusing
        // it would make a curator declare the same facts twice to ask both questions of them.
        $readsASet = RuleInputs::isASetReading((string) ($declared['reads'] ?? RuleInputs::READS_ONE));
        $isASetOperator = in_array($operator, self::SET_OPERATORS, true);

        if ($readsASet && ! $isASetOperator) {
            $problems[] = 'a_set_cannot_be_read_as_one_value:'.$name;
        } elseif ($isASetOperator && ! $readsASet) {
            $problems[] = 'a_single_value_is_not_a_set:'.$name;
        }

        if (! is_array($values) || ! array_is_list($values) || $values === []) {
            $problems[] = 'needs_values:'.$path.'.'.$operator;

            return;
        }

        // Only on the new operators. `in` has had no cap since M2a, and `RuleEvaluator::evaluate()`
        // revalidates on every run while the freeze trigger forbids editing an active version's
        // expression — so tightening `in` now would turn stored active rules into uncaught
        // exceptions with no remedy available to anybody.
        if ($isASetOperator && count($values) > self::MAX_SET_VALUES) {
            $problems[] = 'too_many_values:'.$path.'.'.$operator;

            return;
        }

        $type = (string) ($declared['type'] ?? '');

        foreach ($values as $value) {
            $problems = array_merge($problems, RuleInputs::problemsWithValue($type, $value, $name));
        }
    }

    /**
     * `any_ranked_in` and `all_ranked_in`: one input, one stated end, one count of places, one list.
     *
     * Every refusal here is an **authoring-time** one, for the reason `RuleInputs` gives: the
     * evaluator revalidates and throws, `ObligationEngine` has no catch around it, and a
     * declaration that is wrong in a way only the engine notices aborts an entity's whole
     * evaluation rather than degrading one obligation to unknown.
     *
     * The reading is the load-bearing check. `reads: ordered_set` is what says a position travels
     * with each member, and an ordered question over a plain `reads: set` input has nothing to
     * order by — it would either answer over an invented order or answer `unknown` for ever with
     * nothing saying why. Refused when it is written.
     *
     * @param  array<string, array{type: string, unit?: string, values?: list<string>, reads?: string}>  $inputs
     * @param  list<string>  $problems
     */
    private static function checkRanked(
        string $operator,
        mixed $argument,
        array $inputs,
        array &$problems,
        string $path,
    ): void {
        if (! is_array($argument)) {
            $problems[] = 'not_a_ranked_question:'.$path;

            return;
        }

        if (array_diff(array_keys($argument), ['input', 'from', 'take', 'values']) !== []) {
            $problems[] = 'unknown_keys:'.$path.'.'.$operator;
        }

        $name = $argument['input'] ?? null;

        if (! is_string($name) || $name === '') {
            $problems[] = 'missing:input:'.$path;

            return;
        }

        $declared = $inputs[$name] ?? null;

        if ($declared === null) {
            $problems[] = 'undeclared_input:'.$name;

            return;
        }

        if (($declared['reads'] ?? RuleInputs::READS_ONE) !== RuleInputs::READS_ORDERED_SET) {
            $problems[] = 'the_order_is_not_declared_for_this_input:'.$name;
        }

        $from = $argument['from'] ?? null;

        if (! is_string($from) || ! in_array($from, Ordering::ENDS, true)) {
            // Never defaulted. "The three largest" and "the three earliest" are the same question
            // over opposite orders, and an omitted end would silently make one of them mean the
            // other.
            $problems[] = 'the_end_of_the_order_is_not_stated:'.$path;
        }

        $take = $argument['take'] ?? null;

        if (! is_int($take) || $take < 1) {
            // A float never: `take` counts places, and 2.5 places is not a rank. Zero places is a
            // rule that selects nothing and asks a question of it, which is the vacuous branch
            // `walkBranch()` refuses for an empty `all` and for the same reason.
            $problems[] = 'the_number_of_places_is_not_a_rank:'.$path;
        } elseif ($take > Ordering::MAX_PLACES) {
            // Past this the rule is asking about the whole set, which `any_in` and `all_in` answer
            // without needing an order — and without forfeiting the direction an order forfeits.
            $problems[] = 'too_many_places:'.$path;
        }

        $values = $argument['values'] ?? null;

        if (! is_array($values) || ! array_is_list($values) || $values === []) {
            $problems[] = 'needs_values:'.$path.'.'.$operator;

            return;
        }

        if (count($values) > self::MAX_SET_VALUES) {
            $problems[] = 'too_many_values:'.$path.'.'.$operator;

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

    /**
     * @param  list<string>  $inputs
     * @param  list<string>  $found
     */
    private static function collectLiterals(mixed $node, array $inputs, array &$found): void
    {
        if (! is_array($node)) {
            return;
        }

        if (in_array($node['input'] ?? null, $inputs, true)) {
            foreach ([$node['value'] ?? null, ...(is_array($node['values'] ?? null) ? $node['values'] : [])] as $literal) {
                if (is_string($literal) || is_int($literal)) {
                    $found[] = (string) $literal;
                }
            }

            return;
        }

        foreach ($node as $child) {
            self::collectLiterals($child, $inputs, $found);
        }
    }

    /** @param list<string> $names */
    private static function collectInputs(mixed $node, array &$names): void
    {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $argument) {
            if (in_array($key, [
                self::COMPARE, self::IN, self::KNOWN, self::ANY_IN, self::ALL_IN,
                self::ANY_RANKED_IN, self::ALL_RANKED_IN,
            ], true)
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
