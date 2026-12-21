<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\HeldSet;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\SetCompleteness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `any_in` and `all_in`: the two questions a rule may ask of a set, and the one each forfeits.
 *
 * The Kleene tables below are the deliverable, so they are driven exhaustively rather than
 * sampled: both operators, against a set that matches wholly, partly and not at all, under both
 * completeness claims. The single property every row of every table serves is that **a determinate
 * answer is never given on the strength of rows nobody promised were all of them**.
 */
final class RuleSetQuestionTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private function inputs(string $source = RuleInputs::FROM_SUPPLIED): array
    {
        return [
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => $source,
                'reads' => RuleInputs::READS_SET,
            ] + ($source === RuleInputs::FROM_FACT
                ? ['fact_key' => LegalFactKey::LICENSED_ACTIVITY]
                : []),
        ];
    }

    /** @param array<string, mixed> $evidence */
    private function answer(string $operator, array $values, array $evidence, string $source = RuleInputs::FROM_SUPPLIED): RuleEvaluator|string
    {
        return RuleEvaluator::evaluate(
            [$operator => ['input' => 'activities', 'values' => $values]],
            $this->inputs($source),
            $evidence,
        )->answer;
    }

    /** @param list<string> $members */
    private function held(array $members, string $claim = SetCompleteness::THE_RECORD_IS_OPEN): array
    {
        return ['activities' => (new HeldSet($members, $claim))->toEvidence()];
    }

    // ------------------------------------------------------------------ the two tables

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function anyInTable(): iterable
    {
        $open = SetCompleteness::THE_RECORD_IS_OPEN;
        $closed = SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST;

        // A witness we hold is a witness in the world. The claim is irrelevant to this direction,
        // and that is the point: an open record cannot take a match away.
        yield 'a match, record open' => [['retail'], $open, RuleEvaluator::YES];
        yield 'a match, record closed' => [['retail'], $closed, RuleEvaluator::YES];
        yield 'one of several matches, record open' => [['farming', 'retail'], $open, RuleEvaluator::YES];

        // THE WHOLE DELIVERABLE. No member we hold is in the list — but saying `no` would also
        // assert that no member exists that we do not hold, and nobody made that claim.
        yield 'no match and the record is open' => [['farming'], $open, RuleEvaluator::UNKNOWN];
        yield 'nothing matches and the record is open' => [['farming', 'fishing'], $open, RuleEvaluator::UNKNOWN];

        // Only once somebody has said this is the whole list may it answer no.
        yield 'no match and the record is closed' => [['farming'], $closed, RuleEvaluator::NO];
    }

    #[Test]
    #[DataProvider('anyInTable')]
    public function any_in_withholds_the_no_until_the_record_is_closed(array $members, string $claim, string $expected): void
    {
        self::assertSame($expected, $this->answer(
            RuleExpression::ANY_IN,
            ['retail', 'logistics'],
            $this->held($members, $claim),
        ));
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function allInTable(): iterable
    {
        $open = SetCompleteness::THE_RECORD_IS_OPEN;
        $closed = SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST;

        // A counterexample we hold cannot be rescued by rows we have not seen.
        yield 'one outside, record open' => [['farming'], $open, RuleEvaluator::NO];
        yield 'one outside, record closed' => [['farming'], $closed, RuleEvaluator::NO];
        yield 'one of several outside, record open' => [['retail', 'farming'], $open, RuleEvaluator::NO];

        // The mirror of any_in's risk, and the more dangerous of the two in practice: the code
        // reads as a clean pass, and an entity would take a preferential regime on the strength of
        // rows nobody promised were all of them.
        yield 'every member inside and the record is open' => [['retail'], $open, RuleEvaluator::UNKNOWN];
        yield 'all of several inside and the record is open' => [['retail', 'logistics'], $open, RuleEvaluator::UNKNOWN];

        yield 'every member inside and the record is closed' => [['retail'], $closed, RuleEvaluator::YES];
    }

    #[Test]
    #[DataProvider('allInTable')]
    public function all_in_withholds_the_yes_until_the_record_is_closed(array $members, string $claim, string $expected): void
    {
        self::assertSame($expected, $this->answer(
            RuleExpression::ALL_IN,
            ['retail', 'logistics'],
            $this->held($members, $claim),
        ));
    }

    // ------------------------------------------------------------------ what `not` cannot do

    #[Test]
    public function negation_cannot_launder_a_withheld_answer_into_a_determinate_one(): void
    {
        // The reason the completeness gate lives INSIDE the leaf rather than being applied to its
        // answer afterwards: `not(unknown)` is unknown and carries nothing, but `not(a fabricated
        // no)` is a fabricated yes — and `not` is the one operator a pack author reaches for to
        // write "none of ours is in the list".
        $evidence = $this->held(['farming']);

        self::assertSame(RuleEvaluator::UNKNOWN, RuleEvaluator::evaluate(
            ['not' => [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['retail']]]],
            $this->inputs(),
            $evidence,
        )->answer);

        // And with the record closed it is the `none_in` this grammar deliberately does not have.
        self::assertSame(RuleEvaluator::YES, RuleEvaluator::evaluate(
            ['not' => [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['retail']]]],
            $this->inputs(),
            $this->held(['farming'], SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST),
        )->answer);
    }

    #[Test]
    public function the_two_operators_never_disagree_about_a_set_with_no_members(): void
    {
        // An empty member list is an absence rather than a value, which is what stops `all_in` from
        // answering a vacuous yes while `not any_in` answers a vacuous no about the same set —
        // `RuleExpression::walkBranch()` refuses the same vacuity for an empty `all` and an empty
        // `any`, and refusing it here too is the same judgement.
        $empty = $this->held([]);

        self::assertSame(RuleEvaluator::UNKNOWN, $this->answer(RuleExpression::ANY_IN, ['retail'], $empty));
        self::assertSame(RuleEvaluator::UNKNOWN, $this->answer(RuleExpression::ALL_IN, ['retail'], $empty));

        // And it is recorded as missing, not refused: nothing was wrong with what arrived.
        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ALL_IN => ['input' => 'activities', 'values' => ['retail']]],
            $this->inputs(),
            $empty,
        );

        self::assertSame(['activities'], $verdict->missing);
        self::assertSame([], $verdict->refused);
    }

    #[Test]
    public function an_empty_set_is_not_known(): void
    {
        // `known` tests `=== null`, so an envelope that merely existed would have answered yes for
        // an entity nothing is recorded against — which is the question `known` exists to answer
        // honestly.
        self::assertSame(RuleEvaluator::NO, RuleEvaluator::evaluate(
            ['known' => ['input' => 'activities']],
            $this->inputs(),
            $this->held([]),
        )->answer);

        self::assertSame(RuleEvaluator::YES, RuleEvaluator::evaluate(
            ['known' => ['input' => 'activities']],
            $this->inputs(),
            $this->held(['retail']),
        )->answer);
    }

    // ------------------------------------------------------------------ the source gate

    #[Test]
    public function a_fact_sourced_set_cannot_be_claimed_whole_however_it_arrives(): void
    {
        // The defect this closes is not hypothetical: `LegalRuleRegistry::simulate()` hands the
        // request body straight to `RuleEvaluator::evaluate()` and never goes near `FactEvidence`,
        // and its route sits behind `legal.view`. A restriction enforced only where facts are
        // gathered is a restriction that route walks around, so the evaluator asks the question
        // again from the input's own declared source.
        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ALL_IN => ['input' => 'activities', 'values' => ['retail']]],
            $this->inputs(RuleInputs::FROM_FACT),
            $this->held(['retail'], SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['completeness_not_available_to_this_source:activities'], $verdict->refused);

        // The same evidence with the claim a fact may actually make is read, and answers unknown
        // for the honest reason rather than the refused one.
        $honest = RuleEvaluator::evaluate(
            [RuleExpression::ALL_IN => ['input' => 'activities', 'values' => ['retail']]],
            $this->inputs(RuleInputs::FROM_FACT),
            $this->held(['retail']),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $honest->answer);
        self::assertSame([], $honest->refused);
        self::assertSame(
            'every_member_is_in_the_list_but_the_record_is_open',
            $honest->trace['reason'],
        );
    }

    #[Test]
    public function the_claim_is_never_defaulted_in_either_direction(): void
    {
        // `?? false` withholds answers nobody needed withheld; `?? true` fabricates the one answer
        // §9 forbids. There is no default, so an unstated claim is refused.
        foreach ([
            'missing the claim' => ['members' => ['retail']],
            'an unknown claim' => ['members' => ['retail'], 'completeness' => 'probably_all_of_them'],
            'the claim as a boolean' => ['members' => ['retail'], 'completeness' => true],
        ] as $label => $envelope) {
            $verdict = RuleEvaluator::evaluate(
                [RuleExpression::ALL_IN => ['input' => 'activities', 'values' => ['retail']]],
                $this->inputs(),
                ['activities' => $envelope],
            );

            self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer, $label);
            self::assertNotSame([], $verdict->refused, $label);
        }
    }

    // ------------------------------------------------------------------ what a set must be

    /** @return iterable<string, array{mixed}> */
    public static function notASetTable(): iterable
    {
        yield 'a bare scalar' => ['retail'];
        yield 'a bare list' => [['retail', 'logistics']];
        yield 'a keyed map' => [['first' => 'retail']];
        yield 'the scalar unit envelope' => [['value' => 'retail', 'unit' => 'percent']];
        yield 'members but no claim' => [['members' => ['retail']]];
        yield 'a third key' => [['members' => ['retail'], 'completeness' => SetCompleteness::THE_RECORD_IS_OPEN, 'as_of' => '2026-01-01']];
        yield 'members that are not a list' => [['members' => ['a' => 'retail'], 'completeness' => SetCompleteness::THE_RECORD_IS_OPEN]];
    }

    #[Test]
    #[DataProvider('notASetTable')]
    public function anything_that_is_not_the_envelope_is_refused_rather_than_read(mixed $supplied): void
    {
        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['retail']]],
            $this->inputs(),
            ['activities' => $supplied],
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertNotSame([], $verdict->refused);
    }

    #[Test]
    public function one_unusable_member_refuses_the_whole_set(): void
    {
        // Dropping it would decide the rule on the rest and call that the entity's position.
        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['retail']]],
            $this->inputs(),
            ['activities' => ['members' => ['retail', 7], 'completeness' => SetCompleteness::THE_RECORD_IS_OPEN]],
        );

        // Not `yes`, even though a usable member matched: an input that could not be read whole
        // was not read.
        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['not_a_string:activities'], $verdict->refused);
    }

    #[Test]
    public function a_set_past_the_cap_is_refused_and_never_truncated(): void
    {
        $tooMany = array_map(static fn (int $i): string => 'activity_'.$i, range(1, RuleEvaluator::MAX_SET_MEMBERS + 1));

        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['activity_1']]],
            $this->inputs(),
            $this->held($tooMany),
        );

        // `activity_1` is in there. A truncating implementation would have answered yes and been
        // right by accident; one that sampled the tail would have answered unknown and been wrong
        // for the wrong reason. Neither is a verdict about this entity.
        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['the_set_is_too_large_to_decide:activities'], $verdict->refused);
    }

    // ------------------------------------------------------------------ the trace

    #[Test]
    public function the_trace_says_how_many_matched_and_what_backed_the_answer(): void
    {
        $verdict = RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'activities', 'values' => ['retail', 'logistics']]],
            $this->inputs(),
            $this->held(['retail', 'logistics', 'farming']),
        );

        self::assertSame(RuleEvaluator::YES, $verdict->answer);
        self::assertSame(2, $verdict->trace['members_in_the_list']);
        self::assertSame(1, $verdict->trace['members_outside_the_list']);
        // The claim is in the trace, because a verdict resting on somebody's assertion that a list
        // was whole has to say so where the verdict is read.
        self::assertSame(SetCompleteness::THE_RECORD_IS_OPEN, $verdict->trace['completeness']);

        // And no member of the set is in it. A set read is restricted to kinds the catalogue calls
        // open, so nothing here is protected today — but `ObligationEngine` persists this trace and
        // serves it, so the counts are what travels.
        $json = (string) json_encode($verdict->trace);
        self::assertStringNotContainsString('farming', $json);
        self::assertStringContainsString('retail', $json, 'the literals the rule names are the rule, and are shown');
    }

    #[Test]
    public function a_country_code_set_matches_the_way_the_scalar_read_does(): void
    {
        // ISO-3166 is canonically upper-case and `in` already compares case-insensitively, so a set
        // that refused `ae` while accepting `AE` would be a trap rather than a distinction.
        $inputs = [
            'markets' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_SUPPLIED,
                'reads' => RuleInputs::READS_SET,
            ],
        ];

        self::assertSame(RuleEvaluator::YES, RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'markets', 'values' => ['AE']]],
            $inputs,
            ['markets' => (new HeldSet(['ae', 'sa'], SetCompleteness::THE_RECORD_IS_OPEN))->toEvidence()],
        )->answer);
    }
}
