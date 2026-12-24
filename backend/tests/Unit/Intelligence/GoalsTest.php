<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Goals\GoalForecast;
use App\Domain\Intelligence\Goals\GoalProgress;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Intelligence\Goals\SumOfBudgets;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** How far a goal has come, in numbers worked out by hand. */
final class GoalsTest extends TestCase
{
    #[Test]
    public function halfway_in_time_and_a_quarter_of_the_way_is_behind_and_says_by_how_much(): void
    {
        // From 100 to 200 in a hundred days. After fifty of them an even way stands at 150, and it is at 125.
        $told = $this->progress('100', '200', '125', '110');

        $this->assertSame([GoalProgress::BEHIND, '150', '-25', '75', '25.0', '15'], [$told->state, ...self::values($told->expectedNow, $told->variance, $told->left, $told->reachedPercent, $told->trend)]);
        $this->assertTrue($told->isGettingBetter);
        $this->assertFalse($told->forecastAgainstTarget->isAvailable());
    }

    #[Test]
    public function less_can_be_what_is_wanted(): void
    {
        $told = GoalProgress::of(self::known('40'), self::day('2026-01-01'), '20', self::day('2026-04-11'), self::known('28'), self::known('33'), self::none(), self::day('2026-02-20'), false);

        $this->assertSame([GoalProgress::ON_TRACK, '30'], [$told->state, ...self::values($told->expectedNow)]);
        $this->assertTrue($told->isGettingBetter);
        $this->assertSame(GoalProgress::REACHED, GoalProgress::of(self::known('40'), self::day('2026-01-01'), '20', self::day('2026-04-11'), self::known('19'), self::none(), self::none(), self::day('2026-02-20'), false)->state);
    }

    #[Test]
    public function what_nobody_measured_is_not_nought_and_past_its_day_it_is_missed(): void
    {
        $this->assertSame(GoalProgress::NOT_KNOWN, GoalProgress::of(self::known('100'), self::day('2026-01-01'), '200', self::day('2026-04-11'), self::none(), self::none(), self::none(), self::day('2026-02-20'), true)->state);
        $this->assertSame(GoalProgress::MISSED, GoalProgress::of(self::known('100'), self::day('2026-01-01'), '200', self::day('2026-04-11'), self::known('199'), self::none(), self::none(), self::day('2026-04-12'), true)->state);
    }

    #[Test]
    public function what_is_wanted_and_the_even_way_there_are_exact(): void
    {
        $this->assertSame(['200', '120', '7'], [GoalProgress::wanted('100', 'times', '2'), GoalProgress::wanted('100', 'percent', '20'), GoalProgress::wanted('100', 'value', '7')]);
        $this->assertSame([['on' => '2026-02-20', 'value' => '150'], ['on' => '2026-04-11', 'value' => '200']], GoalProgress::evenWay('100', self::day('2026-01-01'), '200', self::day('2026-04-11'), [self::day('2026-02-20'), self::day('2026-04-11')]));
        $this->assertSame(['25.0', '-20.0', null], [GoalProgress::changePercent('80', '100'), GoalProgress::changePercent('100', '80'), GoalProgress::changePercent('0', '80')]);
        $this->assertSame(['33.334', null], [GoalProgress::perMonth('100', self::day('2026-01-01'), self::day('2026-04-01')), GoalProgress::perMonth('100', self::day('2026-01-01'), self::day('2026-01-20'))]);
        $this->assertSame([false, true, true], [GoalProgress::isFarFrom('100', '110', '10'), GoalProgress::isFarFrom('100', '89.9', '10'), GoalProgress::isFarFrom('0', '1', '10')]);
        $this->assertSame(['12.5', null], [GoalProgress::share('1', '8'), GoalProgress::share('1', '0')]);
    }

    #[Test]
    public function spans_end_on_whole_months_and_the_one_before_is_as_long(): void
    {
        $quarter = GoalSpan::endingBy(GoalSpan::QUARTER, self::day('2026-07-14'));

        $this->assertSame(['2026-04-01', '2026-06-30'], [$quarter->startDate(), $quarter->endDate()]);
        $this->assertSame(['2026-01-01', '2026-03-31'], [GoalSpan::before(GoalSpan::QUARTER, $quarter)->startDate(), GoalSpan::before(GoalSpan::QUARTER, $quarter)->endDate()]);
        $this->assertSame('2026-06-30', GoalSpan::endingBy(GoalSpan::TWELVE_MONTHS, self::day('2026-07-14'))->endDate());
    }

    #[Test]
    public function a_forecast_goes_on_from_the_past_and_is_not_there_without_one(): void
    {
        $months = array_map(static fn (int $n): array => ['on' => self::day('2025-01-01')->addMonths($n)->toDateString(), 'value' => (string) (100 + 10 * $n)], range(0, 17));
        $ahead = app(GoalForecast::class)->of($months, GoalSpan::MONTH, self::day('2026-12-31'), self::day('2026-07-15'), true, 'KWD');

        // Ten more every month: December 2026 is the twenty-fourth month.
        $this->assertTrue($ahead->isAvailable());
        $this->assertSame(0, BigDecimal::of($ahead->decimal())->toScale(0, RoundingMode::HalfUp)->compareTo(330));
        $this->assertFalse(app(GoalForecast::class)->of(array_slice($months, 0, 2), GoalSpan::MONTH, self::day('2026-12-31'), self::day('2026-07-15'), true, 'KWD')->isAvailable());
    }

    #[Test]
    public function budgets_in_two_currencies_have_no_sum(): void
    {
        $sums = SumOfBudgets::of([['amount' => '1.250', 'currency' => 'KWD'], ['amount' => null, 'currency' => null], ['amount' => '2', 'currency' => 'KWD'], ['amount' => '5', 'currency' => 'SAR']]);

        $this->assertSame(['3.250 KWD', '5.00 SAR'], array_map(static fn ($one): string => $one->toResponseString().' '.$one->currency, $sums));
    }

    private function progress(string $from, string $to, string $now, string $was): GoalProgress
    {
        return GoalProgress::of(self::known($from), self::day('2026-01-01'), $to, self::day('2026-04-11'), self::known($now), self::known($was), self::none(), self::day('2026-02-20'), true);
    }

    /** @return list<string|null> */
    private static function values(Metric ...$metrics): array
    {
        return array_map(static fn (Metric $one): ?string => $one->decimal(), $metrics);
    }

    private static function known(string $value): Metric
    {
        return Metric::ok(BigDecimal::of($value));
    }

    private static function none(): Metric
    {
        return Metric::unavailable(Unavailable::NOT_YET_MEASURED);
    }

    private static function day(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day);
    }
}
