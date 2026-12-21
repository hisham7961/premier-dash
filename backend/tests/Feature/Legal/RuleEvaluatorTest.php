<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleVerdict;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The deterministic engine, held against the one mistake §9 names.
 *
 * "No implicit conversion of unknown to not applicable" is easy to agree with and easy to break: a
 * boolean interpreter breaks it on its first line, because `false` is what a missing value becomes
 * the moment anything coerces it. So the truth tables below are not decoration — they are the
 * assertion that an obligation does not quietly disappear when nobody recorded the turnover.
 */
final class RuleEvaluatorTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private function inputs(): array
    {
        return [
            'turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'rolling_12_months',
            ],
            'employees' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
            'registered_on' => ['type' => RuleInputs::DATE, 'source' => RuleInputs::FROM_SUPPLIED],
            'activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED],
            'market' => ['type' => RuleInputs::COUNTRY_CODE, 'source' => RuleInputs::FROM_SUPPLIED],
            'resident' => ['type' => RuleInputs::BOOLEAN, 'source' => RuleInputs::FROM_SUPPLIED],
        ];
    }

    /** @param array<string, mixed> $evidence */
    private function answer(mixed $expression, array $evidence): string
    {
        return RuleEvaluator::evaluate($expression, $this->inputs(), $evidence)->answer;
    }

    /** @param array<string, mixed> $evidence */
    private function verdict(mixed $expression, array $evidence): RuleVerdict
    {
        return RuleEvaluator::evaluate($expression, $this->inputs(), $evidence);
    }

    /** A node that answers whatever is asked of it, for the truth tables. */
    private function node(string $answer): array
    {
        return match ($answer) {
            RuleEvaluator::YES => ['always' => true],
            RuleEvaluator::NO => ['not' => ['always' => true]],
            // Nothing supplies `employees` in the truth-table cases, so this reads unknown.
            default => ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
        };
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function allTable(): iterable
    {
        yield 'yes and yes' => ['yes', 'yes', 'yes'];
        yield 'yes and no' => ['yes', 'no', 'no'];
        yield 'yes and unknown' => ['yes', 'unknown', 'unknown'];
        yield 'no and no' => ['no', 'no', 'no'];
        // The asymmetry that matters: one failed condition settles an `all` whatever else is missing.
        yield 'no and unknown' => ['no', 'unknown', 'no'];
        yield 'unknown and unknown' => ['unknown', 'unknown', 'unknown'];
    }

    #[Test]
    #[DataProvider('allTable')]
    public function all_follows_kleene(string $left, string $right, string $expected): void
    {
        self::assertSame($expected, $this->answer(
            ['all' => [$this->node($left), $this->node($right)]],
            [],
        ));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function anyTable(): iterable
    {
        yield 'yes or yes' => ['yes', 'yes', 'yes'];
        yield 'yes or no' => ['yes', 'no', 'yes'];
        // The mirror: one satisfied condition settles an `any`.
        yield 'yes or unknown' => ['yes', 'unknown', 'yes'];
        yield 'no or no' => ['no', 'no', 'no'];
        yield 'no or unknown' => ['no', 'unknown', 'unknown'];
        yield 'unknown or unknown' => ['unknown', 'unknown', 'unknown'];
    }

    #[Test]
    #[DataProvider('anyTable')]
    public function any_follows_kleene(string $left, string $right, string $expected): void
    {
        self::assertSame($expected, $this->answer(
            ['any' => [$this->node($left), $this->node($right)]],
            [],
        ));
    }

    #[Test]
    public function negating_the_unknown_leaves_it_unknown(): void
    {
        // The single line this whole module turns on. "We do not know whether it applies" negated is
        // still "we do not know", and any interpreter that answers `yes` here has just invented an
        // exemption.
        self::assertSame(RuleEvaluator::YES, $this->answer(['not' => $this->node('no')], []));
        self::assertSame(RuleEvaluator::NO, $this->answer(['not' => $this->node('yes')], []));
        self::assertSame(RuleEvaluator::UNKNOWN, $this->answer(['not' => $this->node('unknown')], []));
    }

    #[Test]
    public function an_all_cannot_answer_yes_while_anything_it_reads_is_missing(): void
    {
        $rule = ['all' => [
            ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            ['compare' => ['input' => 'employees', 'op' => '>=', 'value' => 1]],
        ]];

        $verdict = $this->verdict($rule, [
            'turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED'],
        ]);

        self::assertTrue($verdict->isUnknown(), 'a satisfied condition beside a missing one is not a yes');
        self::assertSame(['employees'], $verdict->missing);
        self::assertTrue($verdict->hasGaps());

        // Supply it and the same rule settles.
        self::assertSame(RuleEvaluator::YES, $this->answer($rule, [
            'turnover_12m' => ['value' => '400000', 'unit' => 'currency:AED'],
            'employees' => 3,
        ]));
    }

    #[Test]
    public function a_determinate_answer_can_still_carry_a_gap(): void
    {
        // A yes or a no is not a claim that everything was known — only that what was known settled it.
        $verdict = $this->verdict(['any' => [
            ['always' => true],
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
        ]], []);

        self::assertTrue($verdict->isYes());
        self::assertSame(['employees'], $verdict->missing);
        self::assertTrue($verdict->hasGaps(), 'the gap is still reported beside the answer');
    }

    #[Test]
    public function known_is_the_only_operator_that_answers_about_absence(): void
    {
        // §9 forbids the *implicit* conversion. This is the explicit one: a rule that says, in the
        // open, that a company with no recorded residency is treated as non-resident.
        $rule = ['all' => [
            ['known' => ['input' => 'resident']],
            ['compare' => ['input' => 'resident', 'op' => '=', 'value' => true]],
        ]];

        self::assertSame(RuleEvaluator::NO, $this->answer($rule, []), 'absence makes `known` a no, not an unknown');
        self::assertSame(RuleEvaluator::YES, $this->answer($rule, ['resident' => true]));
        self::assertSame(RuleEvaluator::NO, $this->answer($rule, ['resident' => false]));

        // An explicit null is an absence, not a value.
        self::assertSame(RuleEvaluator::NO, $this->answer(['known' => ['input' => 'resident']], ['resident' => null]));
        self::assertSame([], $this->verdict(['known' => ['input' => 'resident']], ['resident' => null])->refused);
    }

    #[Test]
    public function a_decimal_threshold_is_compared_exactly(): void
    {
        $atThreshold = ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']];

        // Trailing zeros are not a different number, and a company exactly on the threshold is over it.
        self::assertSame(RuleEvaluator::YES, $this->answer($atThreshold, [
            'turnover_12m' => ['value' => '375000.00', 'unit' => 'currency:AED'],
        ]));

        self::assertSame(RuleEvaluator::NO, $this->answer($atThreshold, [
            'turnover_12m' => ['value' => '374999.99', 'unit' => 'currency:AED'],
        ]));

        // The figure a float would have got wrong: 0.1 + 0.2 is not 0.3 in binary, and a rate
        // comparison is exactly where that shows up.
        $rate = ['compare' => ['input' => 'turnover_12m', 'op' => '=', 'value' => '0.3']];

        self::assertSame(RuleEvaluator::YES, $this->answer($rate, [
            'turnover_12m' => ['value' => '0.30', 'unit' => 'currency:AED'],
        ]));
    }

    #[Test]
    public function a_float_figure_is_refused_rather_than_rounded(): void
    {
        $verdict = $this->verdict(
            ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            ['turnover_12m' => ['value' => 400000.0, 'unit' => 'currency:AED']],
        );

        self::assertTrue($verdict->isUnknown(), 'an inexact figure does not get to decide a threshold');
        self::assertSame(['float_is_not_exact:turnover_12m'], $verdict->refused);
        self::assertSame([], $verdict->missing, 'it was supplied — it was just unusable');
    }

    #[Test]
    public function a_figure_in_another_currency_is_refused_and_never_converted(): void
    {
        // Converting would need a rate, and a threshold decided by an unstated rate is a figure this
        // engine invented. §35 forbids exactly that, so the answer is unknown and the reason is named.
        $verdict = $this->verdict(
            ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            ['turnover_12m' => ['value' => '400000', 'unit' => 'currency:SAR']],
        );

        self::assertTrue($verdict->isUnknown());
        self::assertSame(['unit_differs:turnover_12m'], $verdict->refused);
    }

    #[Test]
    public function a_figure_with_no_unit_stated_is_refused(): void
    {
        // A bare number is a number whose meaning depends on who is reading it.
        $verdict = $this->verdict(
            ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            ['turnover_12m' => '400000'],
        );

        self::assertTrue($verdict->isUnknown());
        self::assertSame(['unit_not_stated:turnover_12m'], $verdict->refused);
    }

    #[Test]
    public function an_array_supplied_for_a_type_that_has_no_unit_is_refused(): void
    {
        $verdict = $this->verdict(
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
            ['employees' => ['value' => 5]],
        );

        self::assertSame(['not_a_value:employees'], $verdict->refused);
    }

    #[Test]
    public function a_value_of_the_wrong_type_is_refused_with_its_reason(): void
    {
        $verdict = $this->verdict(
            ['compare' => ['input' => 'registered_on', 'op' => '<', 'value' => '2026-01-01']],
            ['registered_on' => '01/01/2026'],
        );

        self::assertTrue($verdict->isUnknown());
        self::assertSame(['not_a_date:registered_on'], $verdict->refused);
    }

    #[Test]
    public function a_country_code_compares_case_insensitively_and_a_string_does_not(): void
    {
        // ISO-3166 is canonically upper-case; a rule refusing `ae` while accepting `AE` would be a
        // trap. The semantics come from the declared type, never from the value's shape — which is why
        // a two-letter *string* still compares exactly.
        self::assertSame(RuleEvaluator::YES, $this->answer(
            ['compare' => ['input' => 'market', 'op' => '=', 'value' => 'AE']],
            ['market' => 'ae'],
        ));

        self::assertSame(RuleEvaluator::YES, $this->answer(
            ['in' => ['input' => 'market', 'values' => ['AE', 'SA']]],
            ['market' => 'sa'],
        ));

        self::assertSame(RuleEvaluator::NO, $this->answer(
            ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'FZ']],
            ['activity' => 'fz'],
        ));
    }

    #[Test]
    public function dates_compare_on_the_legal_clock(): void
    {
        $before = ['compare' => ['input' => 'registered_on', 'op' => '<', 'value' => '2026-06-01']];

        self::assertSame(RuleEvaluator::YES, $this->answer($before, ['registered_on' => '2026-05-31']));
        self::assertSame(RuleEvaluator::NO, $this->answer($before, ['registered_on' => '2026-06-01']));
        self::assertSame(RuleEvaluator::NO, $this->answer($before, ['registered_on' => '2027-01-01']));
    }

    #[Test]
    public function an_integer_may_arrive_as_a_digit_string(): void
    {
        // JSON and form input both deliver integers as strings often enough that refusing them would
        // report a gap where the evidence is actually present.
        self::assertSame(RuleEvaluator::YES, $this->answer(
            ['compare' => ['input' => 'employees', 'op' => '>=', 'value' => 50]],
            ['employees' => '50'],
        ));
    }

    #[Test]
    public function membership_answers_no_rather_than_unknown_when_the_value_is_simply_absent_from_the_list(): void
    {
        $verdict = $this->verdict(
            ['in' => ['input' => 'activity', 'values' => ['exempt_financial', 'bare_land']]],
            ['activity' => 'retail'],
        );

        self::assertTrue($verdict->isNo());
        self::assertFalse($verdict->hasGaps(), 'a value that is not in the list is an answer, not a gap');
    }

    #[Test]
    public function evidence_nothing_reads_is_reported_rather_than_ignored(): void
    {
        // The cheap catch for a caller that supplied `turnover` where the rule reads `turnover_12m`,
        // which would otherwise be silently unknown with no indication why.
        $verdict = $this->verdict(
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
            ['employees' => 5, 'turnover_12m' => ['value' => '1', 'unit' => 'currency:AED'], 'profit' => '9'],
        );

        self::assertTrue($verdict->isYes());
        self::assertSame(['profit', 'turnover_12m'], $verdict->unused);
    }

    #[Test]
    public function the_trace_holds_every_child_even_once_the_answer_is_settled(): void
    {
        // A reader asking "why am I registered for VAT" is owed the state of every condition, not the
        // ones that happened to be visited before the answer was decided.
        $verdict = $this->verdict(['all' => [
            ['not' => ['always' => true]],
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
            ['known' => ['input' => 'market']],
        ]], ['employees' => 5]);

        self::assertTrue($verdict->isNo());
        self::assertCount(3, $verdict->trace['children']);
        self::assertSame('expression.all[2]', $verdict->trace['children'][2]['path']);
        self::assertSame(RuleEvaluator::NO, $verdict->trace['children'][2]['answer']);

        // The settled condition reports what it compared, as data rather than as a sentence: the same
        // trace has to read in Arabic.
        $compared = $verdict->trace['children'][1];
        self::assertSame('compared', $compared['reason']);
        self::assertSame('employees', $compared['input']);
        self::assertSame('>', $compared['op']);
        self::assertSame('1', $compared['value']);
        self::assertSame('5', $compared['evidence']);
        self::assertSame(RuleEvaluator::YES, $compared['answer']);
    }

    #[Test]
    public function a_node_that_could_not_be_read_says_so_in_the_trace(): void
    {
        $verdict = $this->verdict(['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]], []);

        self::assertSame('no_evidence', $verdict->trace['reason']);
        self::assertSame(RuleEvaluator::UNKNOWN, $verdict->trace['answer']);
        self::assertArrayNotHasKey('evidence', $verdict->trace, 'there was none to show');
    }

    #[Test]
    public function an_invalid_expression_throws_rather_than_answering_unknown(): void
    {
        // A stored rule was validated before it was written and frozen once active, so an expression
        // that fails here has been corrupted — and presenting a broken rule as an unanswered question
        // would hide that.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown_operator:eval');

        RuleEvaluator::evaluate(['eval' => '1'], $this->inputs(), []);
    }

    #[Test]
    public function a_corrupted_declaration_throws_too(): void
    {
        // An expression is only as valid as the declarations it was checked against: `>` is refused on
        // an unordered type, so a type that has been corrupted would let an unorderable comparison
        // through as valid.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown_type:employees');

        RuleEvaluator::evaluate(
            ['compare' => ['input' => 'employees', 'op' => '>', 'value' => 1]],
            ['employees' => ['type' => 'number', 'source' => RuleInputs::FROM_SUPPLIED]],
            ['employees' => 5],
        );
    }

    #[Test]
    public function a_rule_that_applies_unconditionally_says_so(): void
    {
        $verdict = $this->verdict(['always' => true], []);

        self::assertTrue($verdict->isYes());
        self::assertSame('always', $verdict->trace['reason']);
        self::assertFalse($verdict->hasGaps());
    }

    #[Test]
    public function a_whole_real_rule_runs_end_to_end(): void
    {
        // Mandatory VAT registration as a rule of this shape would be written: over the threshold,
        // not wholly exempt, and either resident or selling into the country. The figures here are
        // fixture values and not a claim about anybody's law — that claim lives in a pack version with
        // a citation.
        $rule = ['all' => [
            ['compare' => ['input' => 'turnover_12m', 'op' => '>=', 'value' => '375000']],
            ['not' => ['in' => ['input' => 'activity', 'values' => ['exempt_financial', 'bare_land']]]],
            ['any' => [
                ['compare' => ['input' => 'resident', 'op' => '=', 'value' => true]],
                ['compare' => ['input' => 'market', 'op' => '=', 'value' => 'AE']],
            ]],
        ]];

        self::assertSame(RuleEvaluator::YES, $this->answer($rule, [
            'turnover_12m' => ['value' => '412500.50', 'unit' => 'currency:AED'],
            'activity' => 'retail',
            'resident' => true,
            'market' => 'AE',
        ]));

        // Exempt activity: a no, and a no that does not need the rest of the evidence.
        $exempt = $this->verdict($rule, [
            'turnover_12m' => ['value' => '412500.50', 'unit' => 'currency:AED'],
            'activity' => 'bare_land',
        ]);

        self::assertTrue($exempt->isNo());
        self::assertSame(['market', 'resident'], $exempt->missing);

        // Nothing recorded at all: unknown, with every gap named. Not "not registered".
        $nothing = $this->verdict($rule, []);

        self::assertTrue($nothing->isUnknown());
        self::assertSame(['activity', 'market', 'resident', 'turnover_12m'], $nothing->missing);
    }

    #[Test]
    public function the_verdict_serialises_for_the_api(): void
    {
        $verdict = $this->verdict(['always' => true], ['employees' => 1]);

        self::assertSame(
            ['answer', 'trace', 'missing', 'refused', 'unused'],
            array_keys($verdict->toArray()),
        );
        self::assertSame(['employees'], $verdict->toArray()['unused']);
    }
}
