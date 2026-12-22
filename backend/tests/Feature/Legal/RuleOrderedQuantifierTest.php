<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\HeldSet;
use App\Domain\Legal\Rules\OrderedSet;
use App\Domain\Legal\Rules\Ordering;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\SetCompleteness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "The three largest shareholders" — and the four holding 25% each that there is no such three of.
 *
 * The deliverable is one sentence: **this engine does not invent an order.** Everything below is
 * that sentence met from a different direction.
 *
 * - A rule that selects by rank over an open record is unknown in **both** directions, because an
 *   unrecorded row could rank above anything we hold and change which members the rule reaches.
 * - A tie at exactly the place the rule cuts leaves several admissible selections, and the answer
 *   is given only where every one of them agrees. The four-at-25% case is the one that matters,
 *   and it is driven over both operators and several lists rather than asserted once.
 * - The trace states the tie whether or not the tie changed the answer, in counts only.
 *
 * The tie arithmetic is checked here rather than against `Ordering` alone on purpose: the closed
 * form in `everySelectionAnswers()` is the kind of reasoning that is easy to get subtly wrong and
 * impossible to see wrong, so every case below is also checkable by hand from the fixture.
 */
final class RuleOrderedQuantifierTest extends TestCase
{
    /**
     * Four holders at 25%, and a fifth fixture at 40/30/20/10 for the untied cases.
     *
     * Synthetic throughout. These are not anybody's shareholders.
     *
     * @return array<string, array<string, mixed>>
     */
    private function inputs(
        string $source = RuleInputs::FROM_SUPPLIED,
        string $orderUnit = 'percent',
    ): array {
        return [
            'holders' => [
                'type' => RuleInputs::STRING,
                'source' => $source,
                'reads' => RuleInputs::READS_ORDERED_SET,
                'order_unit' => $orderUnit,
            ] + ($source === RuleInputs::FROM_FACT
                ? ['fact_key' => LegalFactKey::LICENSED_ACTIVITY]
                : []),
        ];
    }

    /**
     * @param  array<string, string>  $positions  member => position
     * @return array<string, mixed>
     */
    private function held(
        array $positions,
        string $claim = SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST,
        string $unit = 'percent',
    ): array {
        $entries = [];

        foreach ($positions as $member => $position) {
            $entries[] = ['member' => (string) $member, 'position' => $position];
        }

        return ['holders' => (new OrderedSet($entries, $claim, $unit))->toEvidence()];
    }

    /**
     * @param  list<string>  $values
     * @param  array<string, mixed>  $evidence
     * @param  array<string, array<string, mixed>>|null  $inputs
     */
    private function verdict(
        string $operator,
        int $take,
        array $values,
        array $evidence,
        string $from = Ordering::FROM_HIGHEST,
        ?array $inputs = null,
    ): RuleVerdict {
        return RuleEvaluator::evaluate(
            [$operator => ['input' => 'holders', 'from' => $from, 'take' => $take, 'values' => $values]],
            $inputs ?? $this->inputs(),
            $evidence,
        );
    }

    /** Four members, all on 25. The record is closed, so only the tie is in question. */
    private const ALL_TIED = ['alpha' => '25', 'bravo' => '25', 'charlie' => '25', 'delta' => '25'];

    /** No two alike, so the cut is never tied. */
    private const UNTIED = ['alpha' => '40', 'bravo' => '30', 'charlie' => '20', 'delta' => '10'];

    // ---------------------------------------------------------------- the tie

    /** @return iterable<string, array{string, int, list<string>, string}> */
    public static function tieTable(): iterable
    {
        $any = RuleExpression::ANY_RANKED_IN;
        $all = RuleExpression::ALL_RANKED_IN;

        /*
         * Four at 25%, three places. Nothing is certainly selected (nothing is above the cut) and
         * all four are tied, so a selection is any three of the four.
         *
         * THE CASE THE WHOLE FILE EXISTS FOR. One named holder: a selection containing them exists
         * and so does a selection without them, so "is any of the three largest alpha" has no
         * answer that does not come from picking.
         */
        yield 'any of three, one name, four tied' => [$any, 3, ['alpha'], RuleEvaluator::UNKNOWN];

        /*
         * Two names out of four tied, three places: only one of the three may come from outside the
         * pair, so every selection contains at least one of them. Answerable DESPITE the tie, which
         * is the half a blanket refusal would get wrong — and the reason the gate is an agreement
         * test rather than a tie test.
         */
        yield 'any of three, two names, four tied' => [$any, 3, ['alpha', 'bravo'], RuleEvaluator::YES];

        // None of the four is named, so no selection can contain one. The tie cannot rescue it.
        yield 'any of three, no names, four tied' => [$any, 3, ['echo'], RuleEvaluator::NO];

        /*
         * `all` over three names and three places: the all-named selection exists and so does one
         * containing delta, so the two disagree.
         */
        yield 'all of three, three names, four tied' => [$all, 3, ['alpha', 'bravo', 'charlie'], RuleEvaluator::UNKNOWN];

        // Every member is named, so every selection is inside the list whichever three it is.
        yield 'all of three, all four named, four tied' => [
            $all, 3, ['alpha', 'bravo', 'charlie', 'delta'], RuleEvaluator::YES,
        ];

        /*
         * One name, three places: no selection of three can be drawn from one named member, so
         * every selection contains somebody outside the list. A counterexample is forced.
         */
        yield 'all of three, one name, four tied' => [$all, 3, ['alpha'], RuleEvaluator::NO];

        /*
         * Four places over four tied members: `take` meets the whole record, the places equal the
         * tied members, and the tie stops being a tie at all.
         */
        yield 'any of four, one name, four tied' => [$any, 4, ['alpha'], RuleEvaluator::YES];
        yield 'all of four, three names, four tied' => [$all, 4, ['alpha', 'bravo', 'charlie'], RuleEvaluator::NO];
    }

    /**
     * @param  list<string>  $values
     */
    #[Test]
    #[DataProvider('tieTable')]
    public function a_tie_at_the_cut_is_answered_only_where_every_selection_agrees(
        string $operator,
        int $take,
        array $values,
        string $expected,
    ): void {
        self::assertSame($expected, $this->verdict($operator, $take, $values, $this->held(self::ALL_TIED))->answer);
    }

    #[Test]
    public function the_three_largest_of_four_equal_holders_is_never_three_particular_holders(): void
    {
        // The same property as the table's first row, stated as the thing a reader would check by
        // hand: whichever single holder is named, the answer is the same unknown, so nothing about
        // the stored order of the rows can be leaking into it.
        foreach (array_keys(self::ALL_TIED) as $holder) {
            $verdict = $this->verdict(RuleExpression::ANY_RANKED_IN, 3, [(string) $holder], $this->held(self::ALL_TIED));

            self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer, (string) $holder);
            self::assertSame('the_order_is_tied_where_the_rule_cuts_it', $verdict->trace['reason']);
        }

        // And reversing the rows changes nothing, which is the mechanical form of "no insertion
        // order is read". A comparator that broke the tie on anything at all would answer here.
        $reversed = array_reverse(self::ALL_TIED, true);

        self::assertSame(
            RuleEvaluator::UNKNOWN,
            $this->verdict(RuleExpression::ANY_RANKED_IN, 3, ['alpha'], $this->held($reversed))->answer,
        );
    }

    #[Test]
    public function the_trace_states_the_tie_even_when_the_answer_survives_it(): void
    {
        $verdict = $this->verdict(RuleExpression::ANY_RANKED_IN, 3, ['alpha', 'bravo'], $this->held(self::ALL_TIED));

        self::assertSame(RuleEvaluator::YES, $verdict->answer);
        self::assertSame('every_admissible_selection_agrees_despite_the_tie', $verdict->trace['reason']);
        self::assertTrue($verdict->trace['the_cut_is_tied']);
        self::assertSame(0, $verdict->trace['certainly_selected']);
        self::assertSame(4, $verdict->trace['tied_at_the_cut']);
        self::assertSame(2, $verdict->trace['tied_at_the_cut_in_the_list']);
        self::assertSame(3, $verdict->trace['places_left_at_the_cut']);
        self::assertSame(3, $verdict->trace['places_selected']);
    }

    #[Test]
    public function the_trace_never_carries_a_member_or_a_position(): void
    {
        // A tied shareholding is a shareholding, and `ObligationEngine` persists this trace into
        // `legal_obligations.applicability_reason`, which ordinary API responses serve. The rule's
        // own literals stay — they are the rule — but nothing the evidence said may appear.
        $verdict = $this->verdict(RuleExpression::ALL_RANKED_IN, 2, ['alpha'], $this->held(self::UNTIED));
        $encoded = (string) json_encode($verdict->trace);

        foreach (['bravo', 'charlie', 'delta', '40', '30', '20', '10'] as $secret) {
            self::assertStringNotContainsString($secret, $encoded, $secret);
        }

        // `alpha` is in the list the rule states, so it is in the trace as a literal of the rule and
        // not as something read off the evidence. Asserted so the loop above cannot be read as
        // proving more than it does.
        self::assertStringContainsString('alpha', $encoded);
    }

    // ---------------------------------------------------- the open record, in both directions

    /** @return iterable<string, array{string, int, list<string>}> */
    public static function bothDirectionsTable(): iterable
    {
        // Every one of these is determinate over a CLOSED record — see `untiedTable()` — and every
        // one of them is unknown over an open one. That is the whole asymmetry with `any_in`, which
        // may answer yes over an open record because a witness it holds is a witness in the world.
        // A witness inside a *selection* is not: an unrecorded holder above 40 pushes it out.
        yield 'any, a witness we hold' => [RuleExpression::ANY_RANKED_IN, 2, ['alpha']];
        yield 'any, no witness we hold' => [RuleExpression::ANY_RANKED_IN, 2, ['echo']];
        yield 'all, every selected member inside' => [RuleExpression::ALL_RANKED_IN, 2, ['alpha', 'bravo']];
        yield 'all, a counterexample we hold' => [RuleExpression::ALL_RANKED_IN, 2, ['alpha']];
    }

    /** @param list<string> $values */
    #[Test]
    #[DataProvider('bothDirectionsTable')]
    public function an_order_over_an_open_record_is_unknown_in_both_directions(
        string $operator,
        int $take,
        array $values,
    ): void {
        $verdict = $this->verdict(
            $operator,
            $take,
            $values,
            $this->held(self::UNTIED, SetCompleteness::THE_RECORD_IS_OPEN),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame('the_order_rests_on_rows_nobody_promised_were_all_of_them', $verdict->trace['reason']);
    }

    #[Test]
    public function negation_cannot_launder_a_withheld_ordered_answer(): void
    {
        // The gate is inside the leaf, where `not` cannot reach it. `not(unknown)` is unknown;
        // `not(a fabricated no)` would be a fabricated yes.
        $verdict = RuleEvaluator::evaluate(
            ['not' => [RuleExpression::ANY_RANKED_IN => [
                'input' => 'holders', 'from' => Ordering::FROM_HIGHEST, 'take' => 2, 'values' => ['echo'],
            ]]],
            $this->inputs(),
            $this->held(self::UNTIED, SetCompleteness::THE_RECORD_IS_OPEN),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
    }

    #[Test]
    public function a_recorded_fact_can_never_close_an_order(): void
    {
        // `SetCompleteness` permits `fact` only `the_record_is_open`, so an ordered question over
        // recorded facts answers unknown until a human attestation exists to close a record — which
        // is a governance act with a reviewer and a date, not a constant. Asserted on the route
        // that bypasses `FactEvidence` entirely, which is the one a caller can reach.
        $verdict = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            2,
            ['alpha'],
            $this->held(self::UNTIED, SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST),
            Ordering::FROM_HIGHEST,
            $this->inputs(RuleInputs::FROM_FACT),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertContains('completeness_not_available_to_this_source:holders', $verdict->refused);
    }

    // ---------------------------------------------------------------- the untied readings

    /** @return iterable<string, array{string, int, string, list<string>, string}> */
    public static function untiedTable(): iterable
    {
        $any = RuleExpression::ANY_RANKED_IN;
        $all = RuleExpression::ALL_RANKED_IN;
        $high = Ordering::FROM_HIGHEST;
        $low = Ordering::FROM_LOWEST;

        // 40 / 30 / 20 / 10. The two largest are alpha and bravo; the two smallest delta and
        // charlie. Both ends are driven, because an engine that ordered one way and called it the
        // other would pass every test written from one end only.
        yield 'any of the two largest' => [$any, 2, $high, ['alpha'], RuleEvaluator::YES];
        yield 'any of the two largest, a name outside them' => [$any, 2, $high, ['charlie'], RuleEvaluator::NO];
        yield 'all of the two largest' => [$all, 2, $high, ['alpha', 'bravo'], RuleEvaluator::YES];
        yield 'all of the two largest, one missing' => [$all, 2, $high, ['alpha'], RuleEvaluator::NO];

        yield 'any of the two smallest' => [$any, 2, $low, ['delta'], RuleEvaluator::YES];
        yield 'any of the two smallest, a name outside them' => [$any, 2, $low, ['alpha'], RuleEvaluator::NO];
        yield 'all of the two smallest' => [$all, 2, $low, ['charlie', 'delta'], RuleEvaluator::YES];

        // The boundary. `take: 1` from each end is the single largest and the single smallest, and
        // an off-by-one in the cut shows up here before it shows up anywhere else.
        yield 'the largest alone' => [$any, 1, $high, ['alpha'], RuleEvaluator::YES];
        yield 'the largest alone is not the second' => [$any, 1, $high, ['bravo'], RuleEvaluator::NO];
        yield 'the smallest alone' => [$any, 1, $low, ['delta'], RuleEvaluator::YES];
        yield 'the smallest alone is not the second smallest' => [$any, 1, $low, ['charlie'], RuleEvaluator::NO];

        // Three places over four members: charlie is in, delta is out, from the high end.
        yield 'the three largest exclude the smallest' => [$any, 3, $high, ['delta'], RuleEvaluator::NO];
        yield 'the three largest include the third' => [$any, 3, $high, ['charlie'], RuleEvaluator::YES];

        // More places than members: the record is short, not ambiguous, and every member is
        // selected. Not a refusal — no order had to be invented to say so.
        yield 'more places than members' => [$all, 9, $high, ['alpha', 'bravo', 'charlie', 'delta'], RuleEvaluator::YES];
        yield 'more places than members, one outside' => [$all, 9, $high, ['alpha'], RuleEvaluator::NO];
    }

    /** @param list<string> $values */
    #[Test]
    #[DataProvider('untiedTable')]
    public function an_untied_order_is_settled_from_the_stated_end(
        string $operator,
        int $take,
        string $from,
        array $values,
        string $expected,
    ): void {
        $verdict = $this->verdict($operator, $take, $values, $this->held(self::UNTIED), $from);

        self::assertSame($expected, $verdict->answer);
        self::assertFalse($verdict->trace['the_cut_is_tied']);
        self::assertSame('the_selection_is_settled', $verdict->trace['reason']);
    }

    #[Test]
    public function a_position_is_compared_as_a_decimal_and_not_as_a_string(): void
    {
        // '9' > '10' as strings and 9 < 10 as numbers, so a string comparison would call the holder
        // on 9% the largest. Exact decimals throughout, through `BigDecimal`, which is also why
        // '25.0' and '25' tie below rather than ordering.
        $verdict = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            1,
            ['bravo'],
            $this->held(['alpha' => '9', 'bravo' => '10']),
        );

        self::assertSame(RuleEvaluator::YES, $verdict->answer);

        $tied = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            1,
            ['alpha'],
            $this->held(['alpha' => '25.0', 'bravo' => '25.000']),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $tied->answer);
        self::assertSame('the_order_is_tied_where_the_rule_cuts_it', $tied->trace['reason']);
    }

    // ---------------------------------------------------------------- the envelope

    /** @return iterable<string, array{mixed}> */
    public static function malformedEnvelopes(): iterable
    {
        yield 'a bare list of names' => [['alpha', 'bravo']];
        yield 'an unordered envelope' => [['members' => ['alpha'], 'completeness' => 'the_record_is_open']];
        yield 'a member with no position' => [[
            'members' => [['member' => 'alpha']], 'completeness' => 'the_record_is_open', 'unit' => 'percent',
        ]];
        yield 'a position that is a float' => [[
            'members' => [['member' => 'alpha', 'position' => 25.5]],
            'completeness' => 'the_record_is_open',
            'unit' => 'percent',
        ]];
        yield 'a member that is not a name' => [[
            'members' => [['member' => 7, 'position' => '25']],
            'completeness' => 'the_record_is_open',
            'unit' => 'percent',
        ]];
        yield 'an extra key' => [[
            'members' => [['member' => 'alpha', 'position' => '25']],
            'completeness' => 'the_record_is_open',
            'unit' => 'percent',
            'order' => 'highest',
        ]];
        yield 'a scalar' => ['alpha'];
    }

    #[Test]
    #[DataProvider('malformedEnvelopes')]
    public function anything_that_is_not_the_ordered_envelope_is_refused(mixed $supplied): void
    {
        $verdict = $this->verdict(RuleExpression::ANY_RANKED_IN, 1, ['alpha'], ['holders' => $supplied]);

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['not_an_ordered_set:holders'], $verdict->refused);
    }

    #[Test]
    public function a_position_in_another_unit_is_refused_and_never_converted(): void
    {
        // Refused rather than converted, as the scalar decimal path refuses: a conversion needs a
        // rate, and here it would also decide the ORDER. Holders ranked by percentage and the same
        // holders ranked by paid-up capital are different orders over the same members.
        $verdict = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            1,
            ['alpha'],
            $this->held(self::UNTIED, SetCompleteness::THE_CALLER_STATES_IT_IS_THE_WHOLE_LIST, 'currency:AED'),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['the_order_is_in_another_unit:holders'], $verdict->refused);
    }

    #[Test]
    public function an_unreadable_position_refuses_the_whole_input(): void
    {
        // One bad position refuses the input. Dropping it would order the rest and call that the
        // record — the same rule one bad member follows in `resolveSet()`.
        $verdict = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            1,
            ['alpha'],
            $this->held(['alpha' => '40', 'bravo' => 'the largest']),
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['not_a_decimal:holders'], $verdict->refused);
    }

    #[Test]
    public function an_empty_ordered_set_is_an_absence_and_is_not_known(): void
    {
        $verdict = $this->verdict(RuleExpression::ANY_RANKED_IN, 1, ['alpha'], $this->held([]));

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['holders'], $verdict->missing);
        self::assertSame([], $verdict->refused);

        self::assertSame(
            RuleEvaluator::NO,
            RuleEvaluator::evaluate(['known' => ['input' => 'holders']], $this->inputs(), $this->held([]))->answer,
        );
    }

    #[Test]
    public function an_ordered_set_answers_the_unordered_question_too(): void
    {
        // One declaration, both questions. An ordered set is a set with more stated about it, and
        // `any_in` over it reads its members and ignores the positions.
        foreach ([
            [RuleExpression::ANY_IN, ['alpha'], RuleEvaluator::YES],
            [RuleExpression::ALL_IN, ['alpha'], RuleEvaluator::NO],
            [RuleExpression::ALL_IN, ['alpha', 'bravo', 'charlie', 'delta'], RuleEvaluator::YES],
        ] as [$operator, $values, $expected]) {
            self::assertSame($expected, RuleEvaluator::evaluate(
                [$operator => ['input' => 'holders', 'values' => $values]],
                $this->inputs(),
                $this->held(self::UNTIED),
            )->answer, $operator);
        }

        // And the unordered envelope still cannot be read as the ordered one, because the reading
        // comes from the declaration: a `reads: ordered_set` input handed a `HeldSet` is refused.
        $verdict = $this->verdict(
            RuleExpression::ANY_RANKED_IN,
            1,
            ['alpha'],
            ['holders' => (new HeldSet(['alpha'], SetCompleteness::THE_RECORD_IS_OPEN))->toEvidence()],
        );

        self::assertSame(['not_an_ordered_set:holders'], $verdict->refused);
    }

    #[Test]
    public function a_set_past_the_cap_is_refused_and_never_truncated(): void
    {
        $positions = [];

        for ($i = 0; $i <= RuleEvaluator::MAX_SET_MEMBERS; $i++) {
            $positions['holder_'.$i] = (string) $i;
        }

        $verdict = $this->verdict(RuleExpression::ANY_RANKED_IN, 3, ['holder_1'], $this->held($positions));

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame(['the_set_is_too_large_to_decide:holders'], $verdict->refused);
    }

    // ---------------------------------------------------------------- authoring-time refusals

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function malformedNodes(): iterable
    {
        yield 'no end stated' => [
            ['input' => 'holders', 'take' => 3, 'values' => ['alpha']],
            'the_end_of_the_order_is_not_stated:expression',
        ];
        yield 'an end nobody declared' => [
            ['input' => 'holders', 'from' => 'biggest', 'take' => 3, 'values' => ['alpha']],
            'the_end_of_the_order_is_not_stated:expression',
        ];
        yield 'no places' => [
            ['input' => 'holders', 'from' => 'highest', 'values' => ['alpha']],
            'the_number_of_places_is_not_a_rank:expression',
        ];
        yield 'zero places' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => 0, 'values' => ['alpha']],
            'the_number_of_places_is_not_a_rank:expression',
        ];
        yield 'a fractional rank' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => 2.5, 'values' => ['alpha']],
            'the_number_of_places_is_not_a_rank:expression',
        ];
        yield 'a rank as a string' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => '3', 'values' => ['alpha']],
            'the_number_of_places_is_not_a_rank:expression',
        ];
        yield 'more places than a statute names' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => Ordering::MAX_PLACES + 1, 'values' => ['alpha']],
            'too_many_places:expression',
        ];
        yield 'no values' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => 3, 'values' => []],
            'needs_values:expression.any_ranked_in',
        ];
        yield 'an extra key' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => 3, 'values' => ['alpha'], 'ties' => 'first'],
            'unknown_keys:expression.any_ranked_in',
        ];
        yield 'an undeclared input' => [
            ['input' => 'owners', 'from' => 'highest', 'take' => 3, 'values' => ['alpha']],
            'undeclared_input:owners',
        ];
        yield 'a literal of the wrong type' => [
            ['input' => 'holders', 'from' => 'highest', 'take' => 3, 'values' => [7]],
            'not_a_string:holders',
        ];
    }

    /** @param array<string, mixed> $node */
    #[Test]
    #[DataProvider('malformedNodes')]
    public function a_ranked_question_that_is_not_reproducible_is_refused_when_it_is_written(
        array $node,
        string $problem,
    ): void {
        self::assertContains(
            $problem,
            RuleExpression::problemsWith([RuleExpression::ANY_RANKED_IN => $node], $this->inputs()),
        );
    }

    #[Test]
    public function an_ordered_question_needs_an_input_that_declares_an_order(): void
    {
        // A plain `reads: set` has no positions, so an ordered question over it would either invent
        // an order or answer unknown for ever with nothing saying why. Refused at authoring time.
        $problems = RuleExpression::problemsWith(
            [RuleExpression::ANY_RANKED_IN => [
                'input' => 'activities', 'from' => 'highest', 'take' => 2, 'values' => ['retail'],
            ]],
            ['activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_SUPPLIED,
                'reads' => RuleInputs::READS_SET,
            ]],
        );

        self::assertContains('the_order_is_not_declared_for_this_input:activities', $problems);
    }

    #[Test]
    public function an_ordered_set_states_the_unit_its_order_is_taken_in(): void
    {
        $withoutAUnit = $this->inputs();
        unset($withoutAUnit['holders']['order_unit']);

        self::assertContains(
            'the_unit_of_the_order_is_not_stated:holders',
            RuleInputs::problemsWith($withoutAUnit),
        );

        $nonsense = $this->inputs(RuleInputs::FROM_SUPPLIED, 'biggest');

        self::assertContains('the_unit_of_the_order_is_not_stated:holders', RuleInputs::problemsWith($nonsense));

        // And the key is meaningless anywhere else: an input with no positions cannot have a unit
        // for them, and a curator who wrote one believes they declared an order.
        self::assertContains('order_unit_without_an_ordered_set:turnover', RuleInputs::problemsWith([
            'turnover' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_SUPPLIED,
                'unit' => 'currency:AED',
                'order_unit' => 'percent',
            ],
        ]));
    }

    #[Test]
    public function an_ordered_set_cannot_be_read_as_one_value(): void
    {
        self::assertContains(
            'a_set_cannot_be_read_as_one_value:holders',
            RuleExpression::problemsWith(
                ['compare' => ['input' => 'holders', 'op' => '=', 'value' => 'alpha']],
                $this->inputs(),
            ),
        );
    }

    #[Test]
    public function an_ordered_set_is_refused_from_a_source_that_has_no_set(): void
    {
        foreach ([
            RuleInputs::FROM_DERIVED => 'a_derived_figure_is_not_a_set:holders',
            RuleInputs::FROM_SALE => 'a_sale_attribute_is_not_a_set:holders',
            RuleInputs::FROM_RECORD => 'a_recorded_field_is_not_a_set:holders',
        ] as $source => $problem) {
            $spec = $this->inputs();
            $spec['holders']['source'] = $source;

            self::assertContains($problem, RuleInputs::problemsWith($spec), $source);
        }
    }

    #[Test]
    public function an_ordered_set_is_never_read_from_a_sensitive_fact_kind(): void
    {
        // §5's protected kinds, and the one this requirement is most tempted by: shareholders are
        // exactly what "the three largest" asks about, and exactly what may not reach a stored
        // trace. The ordered reading inherits the refusal rather than carving an exception.
        $sensitive = null;

        foreach (LegalFactKey::all() as $key) {
            if (LegalFactKey::isSensitive($key) && ! LegalFactKey::recordsOneStateOverTime($key)) {
                $sensitive = $key;
                break;
            }
        }

        self::assertNotNull($sensitive, 'no sensitive multi-row fact kind — this guard would be vacuous');

        self::assertContains('a_set_is_not_read_from_a_sensitive_kind:holders', RuleInputs::problemsWith([
            'holders' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => $sensitive,
                'reads' => RuleInputs::READS_ORDERED_SET,
                'order_unit' => 'percent',
            ],
        ]));
    }

    #[Test]
    public function every_ordered_operator_names_the_quantifier_it_puts_over_the_selection(): void
    {
        // A missing row raises an undefined index inside the evaluator, at run time, on a stored
        // rule — the same failure `NEEDS_A_CLOSED_RECORD` is held against in its own coverage test.
        foreach (array_keys(RuleExpression::ORDERED_OPERATORS) as $operator) {
            self::assertContains($operator, RuleExpression::OPERATORS, (string) $operator);
            self::assertNotContains($operator, RuleExpression::SET_OPERATORS, (string) $operator);
            self::assertArrayNotHasKey($operator, RuleExpression::NEEDS_A_CLOSED_RECORD, (string) $operator);
        }

        self::assertSame(
            [RuleExpression::ANY, RuleExpression::ALL],
            array_values(RuleExpression::ORDERED_OPERATORS),
            'the two ordered operators are duals; both naming one quantifier means one is wrong',
        );
    }
}
