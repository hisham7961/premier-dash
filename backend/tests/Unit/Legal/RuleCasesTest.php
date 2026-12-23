<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Packs\RuleCases;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRuleVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * Whether the cases written for a rule pass one that answers rightly and catch one that does not.
 *
 * A rule is put in force on the strength of these, so a case that is right must not fail and a case
 * that tried nothing must not pass. Every limit, rate and day is invented, and what is expected was
 * worked out by hand beside it.
 */
final class RuleCasesTest extends TestCase
{
    use DecidesWithoutADatabase;

    private const TURNOVER = ['turnover' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_SUPPLIED, 'unit' => 'currency:KWD']];

    /** @return iterable<string, array{0: string, 1: string, 2: bool}> what 7% is taken of, what the case says it comes to, whether that is so */
    public static function charges(): iterable
    {
        // 33.350 x 7 / 100 = 2.3345, exactly between two thousandths.
        yield 'three places, on the half, upwards' => ['33.350', '2.335', true];
        yield 'three places, on the half, not downwards' => ['33.350', '2.334', false];
        // 33.349 x 7 / 100 = 2.33443.
        yield 'three places, a thousandth less was taxed' => ['33.349', '2.334', true];
        // 33.50 x 7 / 100 = 2.345, exactly between two hundredths.
        yield 'two places, on the half, upwards' => ['33.50', '2.35', true];
        yield 'two places, on the half, not downwards' => ['33.50', '2.34', false];
        // 708 x 7 / 100 = 49.56. Left out of a case, the decimals are not forgiven.
        yield 'a whole number that is only nearly right' => ['708', '50', false];
        // 700 x 7 / 100 = 49.
        yield 'a whole number that is right' => ['700', '49', true];
    }

    #[Test]
    #[DataProvider('charges')]
    public function a_tax_is_held_to_the_places_its_case_is_written_in(string $of, string $comesTo, bool $isSo): void
    {
        $outcome = ['rate' => '7', 'unit' => 'percent'];
        $cases = [self::itApplies(['of' => $of, 'comes_to' => $comesTo])];

        self::assertSame([], RuleCases::problemsWith($cases, RuleOutcome::RATE, ['always' => true], [], $outcome), 'the case is one somebody may write');
        self::assertSame([$isSo], $this->passed(self::inventedRule(RuleOutcome::RATE, $outcome, $cases)));
    }

    /** A rate on a band is tried out on what of the sum falls inside the band. */
    #[Test]
    public function a_band_of_the_profit_is_charged_on_its_own_part_of_it(): void
    {
        $outcome = ['rate' => '9', 'unit' => 'percent', 'tax' => 'corporate_income', 'basis' => 'taxable_profit:10000-20000:KWD'];

        foreach (['25000' => '900', '15000' => '450', '10000' => '0'] as $of => $comesTo) {
            self::assertSame([true], $this->passed(self::inventedRule(RuleOutcome::RATE, $outcome, [self::itApplies(['of' => (string) $of, 'comes_to' => $comesTo])])), (string) $of);
        }

        self::assertSame([false], $this->passed(self::inventedRule(RuleOutcome::RATE, $outcome, [self::itApplies(['of' => '25000', 'comes_to' => '2250'])])));
    }

    /** @return iterable<string, array{0: string, 1: string|null, 2: string}> */
    public static function roundALimit(): iterable
    {
        yield 'from the limit on, a thousandth below it' => ['>=', '12344.999', RuleEvaluator::NO];
        yield 'from the limit on, exactly on it' => ['>=', '12345.000', RuleEvaluator::YES];
        yield 'from the limit on, a thousandth above it' => ['>=', '12345.001', RuleEvaluator::YES];
        yield 'above the limit, a thousandth below it' => ['>', '12344.999', RuleEvaluator::NO];
        yield 'above the limit, exactly on it' => ['>', '12345.000', RuleEvaluator::NO];
        yield 'above the limit, a thousandth above it' => ['>', '12345.001', RuleEvaluator::YES];
        yield 'a turnover nobody recorded' => ['>=', null, RuleEvaluator::UNKNOWN];
    }

    #[Test]
    #[DataProvider('roundALimit')]
    public function of_three_cases_only_the_one_with_the_right_answer_passes(string $operator, ?string $turnover, string $answer): void
    {
        $evidence = $turnover === null ? [] : ['turnover' => ['value' => $turnover, 'unit' => 'currency:KWD']];

        $ran = $this->tried(self::inventedRule(
            RuleOutcome::APPLICABILITY, [],
            array_map(static fn (string $expects): array => ['name' => $expects, 'evidence' => $evidence, 'expects' => $expects], RuleEvaluator::ANSWERS),
            ['compare' => ['input' => 'turnover', 'op' => $operator, 'value' => '12345']],
            self::TURNOVER,
        ));

        self::assertSame([1, 2], [$ran['passed'], $ran['failed']]);
        self::assertSame([$answer], array_column(array_filter($ran['cases'], static fn (array $case): bool => $case['passed']), 'expects'));
    }

    #[Test]
    public function a_rule_typed_without_its_exception_is_caught_by_the_case_for_it(): void
    {
        $inputs = self::TURNOVER + ['activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED]];
        $sold = ['value' => '12345', 'unit' => 'currency:KWD'];
        $limit = ['compare' => ['input' => 'turnover', 'op' => '>=', 'value' => '12345']];
        $exception = ['not' => ['in' => ['input' => 'activity', 'values' => ['kite_repair']]]];

        $cases = [
            ['name' => 'At the limit', 'evidence' => ['turnover' => $sold, 'activity' => 'bell_making'], 'expects' => RuleEvaluator::YES],
            ['name' => 'At the limit, and let go', 'evidence' => ['turnover' => $sold, 'activity' => 'kite_repair'], 'expects' => RuleEvaluator::NO],
            // It may be one that is let go, so nobody can say that the rule reaches it.
            ['name' => 'At the limit, activity not recorded', 'evidence' => ['turnover' => $sold], 'expects' => RuleEvaluator::UNKNOWN],
        ];

        self::assertSame([true, true, true], $this->passed(self::inventedRule(RuleOutcome::APPLICABILITY, [], $cases, ['all' => [$limit, $exception]], $inputs)));
        self::assertSame([true, false, false], $this->passed(self::inventedRule(RuleOutcome::APPLICABILITY, [], $cases, $limit, $inputs)));
    }

    #[Test]
    public function a_last_day_is_held_to_where_the_rule_moves_it_and_the_difference_is_said(): void
    {
        // Twenty-five days after the end of June is Saturday the 25th, and that Monday is a holiday.
        $outcome = ['anchor' => 'period_end', 'offset_days' => 25, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY];
        $cases = [
            self::itApplies(['from' => '2026-06-30', 'date' => '2026-07-28']),
            ['name' => 'Left on the Saturday'] + self::itApplies(['from' => '2026-06-30', 'date' => '2026-07-25']),
        ];

        self::assertSame([], RuleCases::problemsWith($cases, RuleOutcome::DUE_DATE, ['always' => true], [], $outcome));

        $ran = $this->tried(self::inventedRule(RuleOutcome::DUE_DATE, $outcome, $cases), self::daysOffOf2026(['2026-07-27']));

        self::assertSame([true, false], array_column($ran['cases'], 'passed'));
        self::assertSame('Last day counted from 30 June 2026: expected 25 July 2026, came out 28 July 2026', $ran['cases'][1]['why'][0]['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $ran['cases'][1]['why'][0]['ar']);
    }

    #[Test]
    public function what_a_rule_states_is_compared_as_a_figure_and_what_it_leaves_out_is_not_guessed(): void
    {
        $version = self::inventedRule(RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent'], [
            self::itApplies(['rate' => '7.00']),
            ['name' => 'Another rate'] + self::itApplies(['rate' => '8']),
            ['name' => 'A ceiling it does not have'] + self::itApplies(['tax_currency' => 'KWD']),
        ]);

        self::assertSame([true, false, false], $this->passed($version));
    }

    /** Evidence the rule could not read is a case that tried nothing, and it would "pass" as an unknown. */
    #[Test]
    public function a_case_whose_evidence_cannot_be_used_has_tried_nothing_and_does_not_pass(): void
    {
        $ran = $this->tried(self::inventedRule(
            RuleOutcome::APPLICABILITY, [],
            [['name' => 'In another currency', 'evidence' => ['turnover' => ['value' => '99999', 'unit' => 'currency:AED']], 'expects' => RuleEvaluator::UNKNOWN]],
            ['compare' => ['input' => 'turnover', 'op' => '>=', 'value' => '12345']],
            self::TURNOVER,
        ));

        self::assertSame([0, 1, RuleEvaluator::UNKNOWN], [$ran['passed'], $ran['failed'], $ran['cases'][0]['answered']]);
        self::assertSame('What the case supplies cannot be used by the rule as it is written.', $ran['cases'][0]['why'][0]['en']);
    }

    /** @param  array<string, mixed>  $gives */
    private static function itApplies(array $gives): array
    {
        return ['name' => 'It applies', 'evidence' => [], 'expects' => RuleEvaluator::YES, 'gives' => $gives];
    }

    /** @return list<bool> */
    private function passed(LegalRuleVersion $version): array
    {
        return array_column($this->tried($version)['cases'], 'passed');
    }

    /** @return array{passed: int, failed: int, cases: list<array<string, mixed>>} */
    private function tried(LegalRuleVersion $version, ?WorkingDays $days = null): array
    {
        return (new RuleCases(new DeadlineResolver($days ?? self::daysOffOf2026())))->run($version, self::inventedPlace());
    }
}
