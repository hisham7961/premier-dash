<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\Forecast;

use App\Domain\Intelligence\Forecast\Ahead;
use App\Domain\Intelligence\Forecast\AheadTold;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Seasons\Season;
use App\Domain\Intelligence\Seasons\Seasons;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** When a projection may be told as a forecast. */
final class AheadTest extends TestCase
{
    #[Test]
    public function eight_weeks_are_no_history(): void
    {
        $told = self::ahead(self::weeks(8, static fn (int $at): int => 100 + 10 * $at));

        self::assertSame([AheadTold::TOO_SHORT, 12, 8, []], [$told->state, $told->needs, $told->has, $told->points]);
    }

    #[Test]
    public function what_grows_each_week_is_foretold_with_its_error_beside_that_of_as_last_time(): void
    {
        $told = self::ahead(self::weeks(24, static fn (int $at): int => 100 + 10 * $at));

        self::assertSame(AheadTold::OFFERED, $told->state);
        self::assertSame('340.00', (string) $told->next()['value']->toScale(2));
        self::assertSame('0.000000', $told->error);
        // Four weeks ahead "as last time" is off by 10, 20, 30 and 40.
        self::assertSame('25.000000', $told->simpleError);
    }

    #[Test]
    public function what_only_goes_on_as_it_was_is_not_told_as_a_forecast(): void
    {
        $told = self::ahead(self::weeks(24, static fn (): int => 500));

        self::assertSame([AheadTold::NO_BETTER, [], '500'], [$told->state, $told->points, $told->last]);
    }

    #[Test]
    public function a_week_that_goes_on_and_a_day_to_come_are_not_in_it(): void
    {
        $weeks = self::weeks(24, static fn (int $at): int => 100 + 10 * $at);
        $numbers = [...array_map(static fn (string $on, string $value): array => ['on' => $on, 'value' => $value], array_keys($weeks), $weeks), ['on' => '2026-06-22', 'value' => '9000'], ['on' => '2026-07-06', 'value' => '9000']];
        $dated = (new DatedNumbers(new ForecastEngine))->project($numbers, 'week', 4, '2026-06-24', DatedNumbers::SUM);

        self::assertSame(24, $dated->history->count());
        self::assertEqualsCanonicalizing(['day_to_come', 'period_still_running'], array_keys($dated->leftOut));
        self::assertSame('340.00', (string) Ahead::of($dated->projection, $weeks, 'week')->next()['value']->toScale(2));
    }

    #[Test]
    public function a_ramadan_is_reckoned_with_only_once_it_was_seen_in_two_years(): void
    {
        // Two years by the week with half as much again in each Ramadan, and one to come from 8 February 2027.
        $moon = array_values(array_filter(Seasons::between('2025-01-01', '2027-04-30'), static fn (Season $one): bool => $one->key === 'ramadan'));
        $two = self::ahead(self::sales('2025-01-06', 109, $moon), $moon, 6);
        $one = self::ahead(self::sales('2025-05-05', 92, $moon), $moon, 6);

        self::assertSame(['ramadan', 2], [$two->moon['key'], $two->moon['seen']]);
        self::assertEqualsWithDelta(1.5, (float) $two->moon['factor'], 0.1);
        self::assertSame(['key' => 'ramadan', 'seen' => 1, 'factor' => null], $one->moon);
        $by = array_column($two->points, 'value', 'bucket');
        self::assertGreaterThan(1.35 * (float) (string) $by['2027-03-08'], (float) (string) $by['2027-02-15']);
    }

    /** @param  array<string, string>  $weeks  @param  list<Season>  $moon */
    private static function ahead(array $weeks, array $moon = [], int $weeksAhead = 4): AheadTold
    {
        return Ahead::of((new ForecastEngine)->project(Series::of($weeks), 'week', $weeksAhead, null, true), $weeks, 'week', $moon);
    }

    /** @return array<string, string> */
    private static function weeks(int $many, callable $value, string $from = '2026-01-05'): array
    {
        $weeks = [];

        for ($at = 0; $at < $many; $at++) {
            $weeks[date('Y-m-d', strtotime($from.' +'.$at.' weeks'))] = (string) $value($at);
        }

        return $weeks;
    }

    /** @param  list<Season>  $moon  @return array<string, string> */
    private static function sales(string $from, int $many, array $moon): array
    {
        return self::weeks($many, static function (int $at) use ($from, $moon): int {
            $middle = date('Y-m-d', strtotime($from.' +'.$at.' weeks +3 days'));

            return (1000 + [0, 60, 20, 80][$at % 4]) * (array_any($moon, static fn (Season $one): bool => $one->has($middle)) ? 3 : 2) / 2;
        }, $from);
    }
}
