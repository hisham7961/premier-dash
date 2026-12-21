<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Comparing against how many rows we hold, which is a lower bound and not a figure.
 *
 * `FactEvidence` answers an `integer` input over a multi-row fact kind with the number of rows in
 * force, because for those kinds a row is a thing: four shareholders are four rows. That number is
 * therefore **a lower bound on how many there are** — the same containment a set read has — and a
 * comparison against it may only be answered where every larger true count answers the same way.
 *
 * Before this it was answered either way. `compare(shareholders, '<', 3)` over two recorded
 * shareholders came back a determinate **yes**, which asserts that no third shareholder exists that
 * nobody recorded. That is §9's forbidden conversion of unknown to not-applicable, in shipped and
 * tested code, and it is the same defect the set operators were built to refuse — found while
 * designing them, two engine methods away.
 *
 * The tables below are driven over **every operator** at **every position** of the held count
 * relative to the literal, because the case that goes wrong is not the obvious one: `=` is false
 * both below and above the literal, so a rule of thumb like *"answer where the verdict matches the
 * unbounded one"* passes `< k` and `>= k` and quietly fabricates `= k`.
 */
final class RuleCountComparisonTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private function counted(string $key = LegalFactKey::SHAREHOLDER): array
    {
        return ['holders' => [
            'type' => RuleInputs::INTEGER,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => $key,
        ]];
    }

    private function answer(string $operator, int $literal, int $held, ?array $declared = null): string
    {
        return RuleEvaluator::evaluate(
            ['compare' => ['input' => 'holders', 'op' => $operator, 'value' => $literal]],
            $declared ?? $this->counted(),
            ['holders' => $held],
        )->answer;
    }

    /**
     * Every operator, with the held count below, at and above the literal, and what each may say.
     *
     * Worked out from the containment rather than from the implementation: with `h` rows held the
     * true count is some `n >= h`, so a verdict stands only where it is the same for every such `n`.
     *
     * @return iterable<string, array{string, int, string, string, string}>
     */
    public static function everyOperatorAtEveryPosition(): iterable
    {
        $Y = RuleEvaluator::YES;
        $N = RuleEvaluator::NO;
        $U = RuleEvaluator::UNKNOWN;

        //                             op    k   h=2 (below)  h=3 (at)  h=4 (above)
        yield 'greater than or equal' => ['>=', 3, $U, $Y, $Y];
        yield 'greater than' => ['>', 3, $U, $U, $Y];
        yield 'less than' => ['<', 3, $U, $N, $N];
        yield 'less than or equal' => ['<=', 3, $U, $U, $N];
        // The two that a rule of thumb gets wrong. `= 3` is false at two held and false at four
        // held, so a test that only compared the verdict against its unbounded value would call the
        // first of those settled — and it is not: the true count may be exactly three.
        yield 'equal' => ['=', 3, $U, $U, $N];
        yield 'not equal' => ['!=', 3, $U, $U, $Y];
    }

    #[Test]
    #[DataProvider('everyOperatorAtEveryPosition')]
    public function a_count_answers_only_where_an_unrecorded_row_could_not_change_it(
        string $operator,
        int $literal,
        string $below,
        string $at,
        string $above,
    ): void {
        self::assertSame($below, $this->answer($operator, $literal, $literal - 1), 'below the literal');
        self::assertSame($at, $this->answer($operator, $literal, $literal), 'at the literal');
        self::assertSame($above, $this->answer($operator, $literal, $literal + 1), 'above the literal');
    }

    #[Test]
    public function the_direction_a_threshold_actually_needs_is_the_one_that_still_answers(): void
    {
        // Worth stating plainly, because "a count can no longer be compared" would be the wrong
        // reading of this change. A threshold that *creates* an obligation above a number is
        // answered in full: four recorded shareholders really are at least four.
        self::assertSame(RuleEvaluator::YES, $this->answer('>=', 3, 4));
        self::assertSame(RuleEvaluator::YES, $this->answer('>', 3, 4));

        // What is withheld is the direction that would *excuse* an entity — "you have fewer than
        // three, so this does not apply to you" — on the strength of rows nobody promised were all
        // of them. That is the half §9 exists to protect.
        self::assertSame(RuleEvaluator::UNKNOWN, $this->answer('<', 3, 2));
        self::assertSame(RuleEvaluator::UNKNOWN, $this->answer('<=', 3, 2));
    }

    #[Test]
    public function the_trace_says_which_row_would_have_changed_the_answer(): void
    {
        $verdict = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'holders', 'op' => '<', 'value' => 3]],
            $this->counted(),
            ['holders' => 2],
        );

        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->answer);
        self::assertSame('an_unrecorded_row_would_change_this', $verdict->trace['reason']);

        // The count itself is **withheld**, because `shareholder` is one of §5's protected kinds and
        // a count of an entity's shareholders discloses as surely as one of their names. This test
        // asserted `'2'` until the owner's evidence-privacy decision; the assertion moved to the
        // mask rather than being dropped, because what matters is that the key is present and says
        // *withheld* rather than absent and saying nothing.
        self::assertSame(LegalFactKey::MASK, $verdict->trace['evidence']);
        self::assertTrue($verdict->trace['evidence_is_protected']);

        // And the reason is unchanged. A reader is still told exactly why the step did not settle
        // the question; what they are not told is the figure.
        self::assertSame([], $verdict->refused, 'nothing was wrong with the evidence');
        self::assertSame([], $verdict->missing, 'and nothing was absent');
    }

    #[Test]
    public function a_count_of_an_open_kind_is_still_shown(): void
    {
        // The other direction, so the mask above is read as the catalogue's judgement and not as
        // "counts are withheld". `licensed_activity` is a multi-row kind the catalogue calls open,
        // so its count is a fact about what the business does and is shown in full.
        $declared = ['holders' => [
            'type' => RuleInputs::INTEGER,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
        ]];

        $verdict = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'holders', 'op' => '<', 'value' => 3]],
            $declared,
            ['holders' => 2],
        );

        self::assertSame('2', $verdict->trace['evidence']);
        self::assertFalse($verdict->trace['evidence_is_protected']);
    }

    #[Test]
    public function a_recorded_figure_is_still_compared_exactly(): void
    {
        // `employee_count` records one state over time and carries a real `count` field, so it is a
        // figure somebody recorded rather than a number of rows. A headcount of two really is two,
        // and comparing it is not a claim about rows nobody entered.
        $recorded = ['holders' => [
            'type' => RuleInputs::INTEGER,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
        ]];

        self::assertSame(RuleEvaluator::YES, $this->answer('<', 3, 2, $recorded));
        self::assertSame(RuleEvaluator::NO, $this->answer('>=', 3, 2, $recorded));
    }

    #[Test]
    public function a_number_that_names_no_fact_kind_is_a_figure_and_is_compared_exactly(): void
    {
        // A simulator's "assume three shareholders" is a premise the caller is entitled to state
        // exactly, and a derived figure is a sum this platform computed rather than rows it counted.
        // Narrowing either would withhold answers nobody needed withheld, which is the mirror of the
        // defect being corrected and just as wrong.
        //
        // What makes the difference is the **fact kind**, not the source: `RuleInputs` refuses
        // `fact_key` on any source but `fact`, so a source test could never be what decided it. A
        // negative check found that — removing the source test from the guard changed nothing any
        // test could see, which is the signature of a condition nobody can be sure of.
        foreach ([RuleInputs::FROM_SUPPLIED, RuleInputs::FROM_DERIVED] as $source) {
            self::assertSame(
                RuleEvaluator::YES,
                $this->answer('<', 3, 2, ['holders' => ['type' => RuleInputs::INTEGER, 'source' => $source]]),
                $source,
            );
        }
    }

    #[Test]
    public function the_guard_asks_the_catalogue_rather_than_keeping_its_own_list(): void
    {
        // The partition lives on `LegalFactKey`, so a kind added to the catalogue is classified
        // once. This asserts the consequence rather than the mechanism: every multi-row kind
        // withholds the excusing direction, and every single-state kind compares exactly.
        foreach (LegalFactKey::all() as $key) {
            $expected = LegalFactKey::recordsOneStateOverTime($key)
                ? RuleEvaluator::YES
                : RuleEvaluator::UNKNOWN;

            self::assertSame($expected, $this->answer('<', 3, 2, $this->counted($key)), $key);
        }
    }
}
