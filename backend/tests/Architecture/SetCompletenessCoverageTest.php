<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\SetCompleteness;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The two tables that decide when a set question may answer determinately, held from the outside.
 *
 * A set read from the record is a **lower bound** on the true set, so each set operator may give
 * one of its two answers from what we hold and must withhold the other until somebody has claimed
 * the list is whole. Which claim each source may make, and which answer each operator forfeits, are
 * written as tables rather than as control flow precisely so that they can be checked here — and
 * the failure mode they guard against is silent in both directions:
 *
 * - A **source** added to `RuleInputs::SOURCES` and not to `CLAIMABLE_BY` reads as `[]` through
 *   `claimable()`, which refuses every claim and makes every set from that source unusable — a
 *   whole input source that validates, stores and then answers `unknown` for ever.
 * - A **claim** added to `ALL` and left out of `isClosed()`'s one positive test falls to the safe
 *   side, which is why the test is written positively; this file is what says that out loud, so
 *   the next contributor does not "tidy" it into `!== THE_RECORD_IS_OPEN`.
 * - An **operator** added to `SET_OPERATORS` with no row in `NEEDS_A_CLOSED_RECORD` would raise an
 *   undefined-index error inside the evaluator at run time, on a stored rule, rather than when it
 *   was written.
 */
final class SetCompletenessCoverageTest extends TestCase
{
    #[Test]
    public function every_evidence_source_says_what_it_may_claim(): void
    {
        self::assertSame(
            RuleInputs::SOURCES,
            array_keys(SetCompleteness::CLAIMABLE_BY),
            'a source missing from the table silently refuses every set read from it, and a source '
            .'in a different order makes the table harder to read against its own docblock',
        );
    }

    #[Test]
    public function no_source_may_claim_something_that_is_not_a_claim(): void
    {
        foreach (SetCompleteness::CLAIMABLE_BY as $source => $claims) {
            self::assertSame(array_values(array_unique($claims)), $claims, $source);

            foreach ($claims as $claim) {
                self::assertTrue(SetCompleteness::exists($claim), $source.' => '.$claim);
            }
        }
    }

    #[Test]
    public function only_the_caller_may_say_a_list_is_whole(): void
    {
        // The product decision this file exists to hold: **no recorded fact can close a record.**
        // Nothing in `legal_entity_facts` attests a list — `effective_to` and `superseded_by_id`
        // close a row, `verified_by` and `verified_at` attest a row — so an entity with four
        // recorded shareholders and an entity with four recorded out of six are the same four rows.
        // The day this assertion is changed is the day a human attestation exists to back it, and
        // that is a governance act with a reviewer and a date, not a constant.
        self::assertSame(
            [SetCompleteness::THE_RECORD_IS_OPEN],
            SetCompleteness::CLAIMABLE_BY[RuleInputs::FROM_FACT],
        );

        self::assertSame([], SetCompleteness::CLAIMABLE_BY[RuleInputs::FROM_DERIVED]);
        self::assertSame([], SetCompleteness::CLAIMABLE_BY[RuleInputs::FROM_SALE]);
        self::assertSame([], SetCompleteness::CLAIMABLE_BY[RuleInputs::FROM_RECORD]);
    }

    #[Test]
    public function a_claim_nobody_has_thought_about_leaves_the_record_open(): void
    {
        // `isClosed()` tests for the one value that licenses a determinate answer rather than
        // testing against the one that does not, so a claim added later and not reasoned about
        // withholds answers instead of fabricating them.
        $closed = array_values(array_filter(SetCompleteness::ALL, SetCompleteness::isClosed(...)));

        self::assertSame([SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST], $closed);
        self::assertFalse(SetCompleteness::isClosed('a_claim_added_without_reading_this_file'));
    }

    #[Test]
    public function every_set_operator_names_the_answer_it_may_not_give(): void
    {
        self::assertSame(
            RuleExpression::SET_OPERATORS,
            array_keys(RuleExpression::NEEDS_A_CLOSED_RECORD),
            'an operator with no row here raises an undefined index inside the evaluator, at run '
            .'time, on a stored rule',
        );

        foreach (RuleExpression::NEEDS_A_CLOSED_RECORD as $operator => $withheld) {
            // Never `unknown`: the withheld answer is the determinate one an open record cannot
            // support, and an operator that forfeited `unknown` would be forfeiting nothing.
            self::assertContains($withheld, [RuleEvaluator::YES, RuleEvaluator::NO], $operator);
        }

        // And the two forfeits are opposite, because the operators are duals: `any_in` may witness
        // a match and not rule one out, `all_in` may produce a counterexample and not certify that
        // none exists. Two operators forfeiting the same answer would mean one of them is wrong.
        self::assertSame(
            [RuleEvaluator::NO, RuleEvaluator::YES],
            array_values(RuleExpression::NEEDS_A_CLOSED_RECORD),
        );
    }

    #[Test]
    public function every_set_operator_is_an_operator(): void
    {
        foreach (RuleExpression::SET_OPERATORS as $operator) {
            self::assertContains($operator, RuleExpression::OPERATORS, $operator);
        }
    }
}
