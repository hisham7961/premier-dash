<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * A set of evidence, and the claim that backs it.
 *
 * The one producer and the one consumer of the envelope a `reads: set` input travels in, so that
 * the in-process path (`FactEvidence`, which gathers an entity's facts) and the JSON path
 * (`POST legal/.../simulate`, whose request validation is `['evidence' => ['sometimes', 'array']]`
 * and nothing more) are held to one shape by one piece of code.
 *
 * ## The claim is a constructor argument, not a setter and not a default
 *
 * There is no `HeldSet::of($members)`. A set cannot come into existence without somebody naming
 * what backs it, which is the whole of {@see SetCompleteness}'s argument expressed as a type.
 *
 * ## It does not throw
 *
 * {@see RuleEvaluator}'s docblock promises that malformed *evidence* does not throw, and means it:
 * evidence arrives at run time from a simulator, an import or a model-supplied figure, and the
 * honest report is that the figure could not be used. Validation therefore lives in
 * `RuleEvaluator::resolve()`, which records a named refusal. A constructor invariant here would
 * fire on the one path the module documents as never raising for evidence, and
 * `LegalRuleRegistry::simulate()`'s only catch would then report a caller's bad input to a curator
 * as `the_stored_expression_is_not_valid` — a message about the stored rule, for a mistake in the
 * request.
 *
 * ## An empty set is an absence
 *
 * `fromEvidence()` will build one, because refusing it here would throw; `resolve()` turns an empty
 * member list into `null` and records it as *missing* rather than refused. That one rule settles
 * three questions at once: `known` answers **no** for an entity nothing is recorded against (it
 * tests `=== null`, so an envelope that merely existed would always have answered yes); neither
 * operator has a vacuous branch, so `['not' => ['any_in' => X]]` and `['all_in' => X]` cannot
 * disagree about a set with no members; and the vacuous truth that `RuleExpression::walkBranch()`
 * already refuses for an empty `all` is refused here too, in the same spirit and for the same
 * reason — it is an answer nobody wrote on purpose.
 */
final readonly class HeldSet
{
    /** @param list<string> $members */
    public function __construct(
        public array $members,
        public string $completeness,
    ) {}

    /**
     * The envelope as it travels in an evidence map.
     *
     * @return array{members: list<string>, completeness: string}
     */
    public function toEvidence(): array
    {
        return ['members' => $this->members, 'completeness' => $this->completeness];
    }

    /**
     * Read an envelope back, or `null` when it is not one.
     *
     * Every malformation is one answer — `null` — because `resolve()` turns that into a single
     * named refusal for the whole input. Nothing is dropped, nothing is coerced and no key is
     * defaulted: a member list with one bad member refuses the input rather than quietly deciding
     * a rule on the rest.
     */
    public static function fromEvidence(mixed $supplied): ?self
    {
        if (! is_array($supplied)
            || ! array_key_exists('members', $supplied)
            || ! array_key_exists('completeness', $supplied)
            || array_diff(array_keys($supplied), ['members', 'completeness']) !== []) {
            return null;
        }

        $members = $supplied['members'];
        $completeness = $supplied['completeness'];

        if (! is_array($members) || ! array_is_list($members) || ! is_string($completeness)) {
            return null;
        }

        /** @var list<string> $members */
        return new self($members, $completeness);
    }
}
