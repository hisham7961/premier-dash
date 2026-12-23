<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Rules\RuleOutcome;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * The last day a rule gives, counted on the calendar on the wall.
 *
 * July 2026 opens on a Wednesday, so the 24th is a Friday, the 25th a Saturday and the 27th a Monday.
 * The holidays are invented.
 */
final class DeadlineCountTest extends TestCase
{
    use DecidesWithoutADatabase;

    private const NEXT = RuleOutcome::NEXT_WORKING_DAY;

    private const PREVIOUS = RuleOutcome::PREVIOUS_WORKING_DAY;

    /** @return iterable<string, array{0: string|null, 1: int, 2: string, 3: string, 4?: array{weekend?: list<int>|null, holidays?: list<string>, whole?: bool}}> */
    public static function thirtiethOfJuneAndSoManyDays(): iterable
    {
        $monday = ['holidays' => ['2026-07-27']];

        yield 'a working day is left alone' => [self::NEXT, 22, '2026-07-22', 'and it is a working day there.'];
        yield 'a Saturday goes on to the Monday' => [self::NEXT, 25, '2026-07-27', 'Moved from 2026-07-25'];
        yield 'a Sunday goes on to the Monday' => [self::NEXT, 26, '2026-07-27', 'Moved from 2026-07-26'];
        yield 'a holiday goes on to the Tuesday' => [self::NEXT, 27, '2026-07-28', 'Moved from 2026-07-27', $monday];
        yield 'a Saturday before a holiday goes past both' => [self::NEXT, 25, '2026-07-28', 'Moved from 2026-07-25', $monday];
        yield 'a holiday goes back over the weekend' => [self::PREVIOUS, 27, '2026-07-24', 'Moved from 2026-07-27', $monday];
        yield 'a Friday is a day off where the weekend opens on it' => [self::NEXT, 24, '2026-07-26', 'Moved from 2026-07-24', ['weekend' => [5, 6]]];
        yield 'a Friday is a working day where it does not' => [self::NEXT, 24, '2026-07-24', 'and it is a working day there.'];

        // A rule that says nothing about days off moves nothing, whatever is on record about them.
        yield 'a rule that moves no date' => [null, 27, '2026-07-27', 'No weekend or holiday shift applied.', $monday];

        // Where nobody can say which day is the next working one, the date stays and that is said.
        yield 'a weekend nobody recorded' => [self::NEXT, 25, '2026-07-25', 'are not on record, so it was left.', ['weekend' => null]];
        yield 'holidays nobody said were all of them' => [self::NEXT, 25, '2026-07-25', 'are not on record, so it was left.', ['whole' => false]];
    }

    /** @param  array{weekend?: list<int>|null, holidays?: list<string>, whole?: bool}  $there */
    #[Test]
    #[DataProvider('thirtiethOfJuneAndSoManyDays')]
    public function a_date_moves_off_a_day_off_only_where_its_rule_says_so_and_the_days_are_known(?string $move, int $days, string $due, string $because, array $there = []): void
    {
        $place = self::inventedPlace(array_key_exists('weekend', $there) ? $there['weekend'] : [6, 7]);
        $resolver = new DeadlineResolver(self::daysOffOf2026($there['holidays'] ?? [], $there['whole'] ?? true));

        [$on, $stated, $said] = $resolver->dateFrom(CarbonImmutable::parse('2026-06-30'), ['offset_days' => $days, 'on_a_day_off' => $move], $place);

        self::assertSame($due, $on->toDateString());
        self::assertSame(CarbonImmutable::parse('2026-06-30')->addDays($days)->toDateString(), $stated->toDateString(), 'where the rule had put it is kept beside where it went');
        self::assertStringContainsString($because, $said);
    }

    /** @return iterable<string, array{0: string, 1: array<string, int|bool>, 2: string}> */
    public static function monthsThatEndEarly(): iterable
    {
        yield 'a month after the end of January' => ['2026-01-31', ['offset_months' => 1], '2026-02-28'];
        yield 'the same in a leap year' => ['2028-01-31', ['offset_months' => 1], '2028-02-29'];
        yield 'a year after a leap day' => ['2028-02-29', ['offset_months' => 12], '2029-02-28'];
        // The month is added first. The other way round it would be the 1st of March.
        yield 'a month and two days' => ['2026-01-30', ['offset_days' => 2, 'offset_months' => 1], '2026-03-02'];
        // Of the month the count came to, whatever its length, and before the days.
        yield 'the end of the month after a quarter' => ['2026-03-31', ['offset_months' => 1, 'last_day_of_month' => true], '2026-04-30'];
        yield 'the end of the fifth month after a short one' => ['2026-02-28', ['offset_months' => 5, 'last_day_of_month' => true], '2026-07-31'];
        yield 'the end of February' => ['2028-07-10', ['month_of_year' => 2, 'last_day_of_month' => true], '2028-02-29'];
        yield 'three days after the end of the month' => ['2026-01-10', ['last_day_of_month' => true, 'offset_days' => 3], '2026-02-03'];
        yield 'a rule in force that says no' => ['2026-04-30', ['offset_months' => 1, 'last_day_of_month' => false], '2026-05-30'];
        yield 'into the next year' => ['2026-12-31', ['day_of_month' => 28, 'offset_months' => 1], '2027-01-28'];
    }

    /** @param  array<string, int|bool>  $outcome */
    #[Test]
    #[DataProvider('monthsThatEndEarly')]
    public function a_month_is_a_month_of_the_calendar_and_never_thirty_days(string $from, array $outcome, string $due): void
    {
        [$on] = (new DeadlineResolver)->dateFrom(CarbonImmutable::parse($from), $outcome, self::inventedPlace());

        self::assertSame($due, $on->toDateString());
    }
}
