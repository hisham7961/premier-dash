<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * What backs a set of evidence: everything we hold, or everything there is.
 *
 * ## The one principle this whole file exists to state
 *
 * A set read out of `legal_entity_facts` is **a lower bound on the true set**. Four recorded
 * shareholders and four recorded out of six are the same four rows; nothing in the table
 * distinguishes them, because `effective_to` and `superseded_by_id` close a *row* and
 * `verified_by` attests a *row*. No column anywhere attests a *list*.
 *
 * Write the held set H and the true set T. Then H ⊆ T, and that single containment decides every
 * question a rule may ask of a set:
 *
 * - A conclusion that is **monotone** in H — one that adding unseen rows can only reinforce — is
 *   sound from H alone. An existential witness is monotone: a member we hold that is in the list
 *   is in the list whatever else exists. A universal counterexample is monotone too: a member we
 *   hold that falls outside the list cannot be rescued by rows we have not seen.
 * - A conclusion that is **anti-monotone** — one an unseen row could overturn — needs H = T. That
 *   is somebody's claim that there are no rows we do not hold, and **nobody has made it**.
 *
 * §9 forbids "implicit conversion of unknown to not applicable". Answering *no, none of this
 * entity's activities is in Schedule 2* makes two claims: that the rows we hold do not match, and
 * that there are no rows we do not hold. The second is the conversion §9 names, and it is easy to
 * miss, because
 *
 * ```php
 * foreach ($held as $member) { if (in_array($member, $values, true)) { return YES; } }
 * return NO;                                      // <- fabricated
 * ```
 *
 * reads perfectly naturally. So a set does not travel as a bare list. It travels with the claim
 * that backs it, and {@see RuleEvaluator} reads the claim before it answers the direction that
 * depends on one.
 *
 * ## Why the claim is a word and not a boolean
 *
 * `complete => false` invites `?? false`, and a default is exactly what must not exist here: an
 * omitted claim has to be *refused*, not assumed in either direction. A named value cannot be
 * defaulted into, and it also says *who* closed the record, which a boolean cannot.
 *
 * ## Which source may claim what
 *
 * {@see self::CLAIMABLE_BY}, keyed in `RuleInputs::SOURCES` order. The table is read by
 * `RuleEvaluator::resolve()` from the input's **declared source**, not from whoever handed the
 * evidence over — because `LegalRuleRegistry::simulate()` passes a caller's request body straight
 * to the evaluator and never goes near `FactEvidence`. Enforcing the fact source's openness only
 * where facts are gathered would leave that route able to assert a closed record over a rule that
 * reads one, and it is a route any holder of `legal.view` may call.
 */
final class SetCompleteness
{
    /**
     * Everything this platform holds, and no claim about what it does not.
     *
     * The only claim a recorded fact can carry. It is not a defect or a degraded state: it is the
     * accurate description of a table that records what somebody entered.
     */
    public const THE_RECORD_IS_OPEN = 'the_record_is_open';

    /**
     * The caller says this is the whole list.
     *
     * Reachable only from `supplied` — a simulation, where the point is to ask "if these were all
     * of them, what would follow?". It is the caller's claim, carried as the caller's claim, and a
     * verdict resting on it says so in its own trace.
     */
    public const THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST = 'the_caller_states_it_is_the_whole_list';

    /** @var list<string> */
    public const ALL = [self::THE_RECORD_IS_OPEN, self::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST];

    /**
     * What each evidence source may claim, in `RuleInputs::SOURCES` order.
     *
     * `fact` may only ever say the record is open, for the reason in this class's docblock.
     * `derived`, `sale` and `record` may claim nothing at all, because none can produce a set: a
     * derived figure is one sum over one window, a sale attribute is one property of one line —
     * which `RateDecision` groups lines *by*, so a set read has no meaning in that grouping — and a
     * recorded row holds one value of each field. All three are refused at authoring time as well;
     * this table is the second, independent answer.
     *
     * @var array<string, list<string>>
     */
    public const CLAIMABLE_BY = [
        RuleInputs::FROM_FACT => [self::THE_RECORD_IS_OPEN],
        RuleInputs::FROM_DERIVED => [],
        RuleInputs::FROM_SUPPLIED => [self::THE_RECORD_IS_OPEN, self::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST],
        RuleInputs::FROM_SALE => [],
        RuleInputs::FROM_RECORD => [],
        RuleInputs::FROM_ENTITY => [],
    ];

    public static function exists(string $claim): bool
    {
        return in_array($claim, self::ALL, true);
    }

    /**
     * Whether this claim says the list is whole.
     *
     * The one question the Kleene tables ask. Written as a positive test of a known value rather
     * than as `!== THE_RECORD_IS_OPEN`, so that a claim added later and not thought about answers
     * "the record is open" — the safe side — instead of silently licensing a determinate answer.
     */
    public static function isClosed(string $claim): bool
    {
        return $claim === self::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST;
    }

    /** Whether an input declared from this source may carry this claim. */
    public static function claimable(string $source, string $claim): bool
    {
        return in_array($claim, self::CLAIMABLE_BY[$source] ?? [], true);
    }
}
