<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a penalty rule charges, by arithmetic anybody can do again on paper.
 *
 * The rates are invented. Dinars have three places and dirhams two, so both appear.
 */
final class PenaltyScheduleTest extends TestCase
{
    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string, 3: string}>
     */
    public static function charges(): iterable
    {
        $late = ['from' => '2026-01-31', 'until' => '2026-03-12'];

        yield 'once' => [['amount' => '500', 'unit' => 'currency:KWD'], [], '500.000', '500.000'];
        yield 'forty days at ten a day' => [['amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day'], $late, '400.000', '400.000'];
        yield 'forty days, stopped at its cap' => [['amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day', 'cap' => '300'], $late, '300.000', '300.000'];

        // From the end of January, one month ended on 28 February and a second had begun.
        yield 'by the month, the rule silent on a part' => [['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month'], $late, '100.00', '200.00'];
        yield 'by the month, a part in full' => [['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month', 'part_period' => RuleOutcome::PART_IN_FULL], $late, '200.00', '200.00'];
        yield 'by the month, a part not counted' => [['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month', 'part_period' => RuleOutcome::PART_NOT_COUNTED], $late, '100.00', '100.00'];

        // 100 x 40 / 30 = 133.333…, rounded once.
        yield 'by the day over thirty' => [['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month', 'part_period' => RuleOutcome::PART_BY_THE_DAY, 'period_days' => 30], $late, '133.33', '133.33'];

        // 12% a year of 7,300.500 for 40 days of 365 = 96.0066…; dividing first would give 96.006.
        yield 'a yearly rate by the day' => [
            ['rate' => '12', 'unit' => 'percent', 'per' => 'year', 'part_period' => RuleOutcome::PART_BY_THE_DAY, 'period_days' => 365],
            [...$late, 'base' => ['7300.500', 'KWD']], '96.007', '96.007',
        ];

        // 33.350 x 7 / 100 = 2.3345 and 33.50 x 7 / 100 = 2.345: each exactly between two units.
        yield 'a percentage once, on the half of a fils' => [['rate' => '7', 'unit' => 'percent'], ['base' => ['33.350', 'KWD']], '2.335', '2.335'];
        yield 'a percentage once, on the half in two places' => [['rate' => '7', 'unit' => 'percent'], ['base' => ['33.50', 'AED']], '2.35', '2.35'];

        yield 'a percentage by the month, capped as a percentage' => [
            ['rate' => '5', 'unit' => 'percent', 'per' => 'month', 'cap' => '8'],
            [...$late, 'base' => ['1000', 'AED']], '50.00', '80.00',
        ];

        yield 'an exact number of months' => [
            ['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month'], ['from' => '2026-01-31', 'until' => '2026-02-28'], '100.00', '100.00',
        ];

        yield 'each time it happened' => [['amount' => '50', 'unit' => 'currency:KWD', 'per' => 'per_transaction'], ['times' => 7], '350.000', '350.000'];
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $given
     */
    #[Test]
    #[DataProvider('charges')]
    public function it_comes_to_what_the_rule_says(array $outcome, array $given, string $low, string $high): void
    {
        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::PENALTY, $outcome));

        [$charged, $problems] = $this->charge($outcome, $given);

        self::assertSame([], $problems);
        self::assertSame($low, $charged['low']->toResponseString());
        self::assertSame($high, $charged['high']->toResponseString());
    }

    #[Test]
    public function a_range_says_that_the_rule_is_what_left_it_open(): void
    {
        [$charged] = $this->charge(
            ['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month', 'cap' => '150'],
            ['from' => '2026-01-31', 'until' => '2026-03-12'],
        );

        self::assertSame(['fewest' => '1', 'most' => '2', 'counted' => 'the_rule_does_not_say'], $charged['working']['periods']);
        self::assertSame('at_the_top_of_the_range', $charged['working']['reached_the_cap']);
        self::assertSame(40, $charged['working']['days_late']);
    }

    #[Test]
    public function what_a_rule_needs_and_was_not_told_is_named(): void
    {
        $percentage = ['rate' => '5', 'unit' => 'percent', 'per' => 'month'];

        self::assertSame(['missing:base_amount', 'missing:late_until'], $this->charge($percentage, [])[1]);
        self::assertSame(['missing:times'], $this->charge(['amount' => '50', 'unit' => 'currency:KWD', 'per' => 'per_transaction'], [])[1]);
        self::assertSame(
            ['nothing_is_late_yet'],
            $this->charge(['amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day'], ['from' => '2026-03-01', 'until' => '2026-03-01'])[1],
        );
    }

    #[Test]
    public function one_unit_cannot_price_an_amount_and_a_percentage(): void
    {
        foreach ([
            ['amount' => '100', 'rate' => '5', 'unit' => 'percent'],
            ['amount' => '100', 'unit' => 'percent'],
            ['rate' => '5', 'unit' => 'currency:KWD'],
        ] as $outcome) {
            self::assertSame([null, ['this_rule_cannot_be_priced']], PenaltySchedule::read($outcome));
        }
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $given
     * @return array{0: array{low: Money, high: Money, working: array<string, mixed>}|null, 1: list<string>}
     */
    private function charge(array $outcome, array $given): array
    {
        [$schedule] = PenaltySchedule::read($outcome);
        self::assertNotNull($schedule);

        return $schedule->charge(
            isset($given['base']) ? Money::of(...$given['base']) : null,
            isset($given['from']) ? CarbonImmutable::parse($given['from']) : null,
            isset($given['until']) ? CarbonImmutable::parse($given['until']) : null,
            $given['times'] ?? null,
        );
    }
}
