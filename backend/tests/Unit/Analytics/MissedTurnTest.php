<?php

declare(strict_types=1);

namespace Tests\Unit\Analytics;

use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Analytics\Support\Turn;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Which turn is to be made at a moment, where the moment it was due may have passed with nobody there. */
final class MissedTurnTest extends TestCase
{
    /** 14 December 2026 is a Monday, in the week 2026-W51. */
    #[Test]
    public function a_weekly_turn_is_made_on_its_day_or_up_to_five_days_after_it_by_its_own_name(): void
    {
        $on = static fn (string $at): ?array => self::said('weekly', $at, weekday: 1);

        self::assertSame(['2026-12-14', '2026-W51', false], $on('2026-12-14 07:00'));
        self::assertSame(['2026-12-14', '2026-W51', false], $on('2026-12-14 23:59'));
        self::assertSame(['2026-12-14', '2026-W51', true], $on('2026-12-15 00:00'));
        self::assertSame(['2026-12-14', '2026-W51', true], $on('2026-12-19 23:59'));
        self::assertNull($on('2026-12-20 12:00'), 'the next one is tomorrow');
        self::assertNull($on('2026-12-21 06:59'));
        self::assertSame(['2026-12-21', '2026-W52', false], $on('2026-12-21 07:00'));
    }

    /** Its week ends with it, and it is still the turn of that week that is made in the next. */
    #[Test]
    public function a_sunday_turn_that_is_made_on_monday_keeps_the_name_of_its_week(): void
    {
        self::assertSame(['2026-12-20', '2026-W51', true], self::said('weekly', '2026-12-21 08:00', weekday: 0));
    }

    #[Test]
    public function a_daily_turn_set_for_the_last_hour_is_made_in_the_first_hours_of_the_next_day(): void
    {
        self::assertSame(['2026-12-14', '2026-12-14', true], self::said('daily', '2026-12-15 05:59', hour: 23));
        self::assertNull(self::said('daily', '2026-12-15 06:00', hour: 23));
        self::assertSame(['2026-12-15', '2026-12-15', false], self::said('daily', '2026-12-15 23:00', hour: 23));
    }

    #[Test]
    public function a_longer_rhythm_is_made_up_for_longer_and_never_until_the_next_one(): void
    {
        self::assertSame(['2026-12-05', '2026-12', true], self::said('monthly', '2026-12-25 08:00', day: 5));
        self::assertNull(self::said('monthly', '2026-12-26 08:00', day: 5));
        // The 28th of a month is made in the next one, by the name of its own.
        self::assertSame(['2026-11-28', '2026-11', true], self::said('monthly', '2026-12-02 08:00', day: 28));
        // The second month of the quarter: 5 November, and sixty days after it is 4 January.
        self::assertSame(['2026-11-05', '2026-Q4', true], self::said('quarterly', '2027-01-04 08:00', day: 5, month: 2));
        self::assertNull(self::said('quarterly', '2027-01-05 08:00', day: 5, month: 2));
        // 28 March and 180 days are 24 September.
        self::assertSame(['2026-03-28', '2026', true], self::said('annual', '2026-09-24 08:00', day: 28, month: 3));
        self::assertNull(self::said('annual', '2026-09-25 08:00', day: 28, month: 3));
    }

    /** Away for a month, a weekly report is made once and not four times. */
    #[Test]
    public function of_several_that_were_missed_only_the_last_is_made(): void
    {
        self::assertSame(['2026-12-14', '2026-W51', true], self::said('weekly', '2026-12-16 08:00', since: '2026-11-01 08:00', weekday: 1));
    }

    #[Test]
    public function what_was_set_up_after_its_day_was_not_missed(): void
    {
        self::assertNull(self::said('weekly', '2026-12-16 08:00', since: '2026-12-14 07:01', weekday: 1));
        self::assertNull(self::said('weekly', '2026-12-16 08:00', since: null, weekday: 1), 'nobody can say since when it waits');
        self::assertSame(['2026-12-14', '2026-W51', true], self::said('weekly', '2026-12-16 08:00', since: '2026-12-14 07:00', weekday: 1));
        // On its own day it is made, as it always was, whenever in that day it was set up.
        self::assertSame(['2026-12-14', '2026-W51', false], self::said('weekly', '2026-12-14 10:00', since: '2026-12-14 09:59', weekday: 1));
    }

    #[Test]
    public function a_turn_names_its_day_and_says_when_it_was_made_on_another(): void
    {
        self::assertSame(['2026-12-14', '2026-12-20', '2026-12-14', null, null], [
            Recurrence::dayOf('2026-W51', 1), Recurrence::dayOf('2026-W51', 0), Recurrence::dayOf('2026-12-14', null),
            Recurrence::dayOf('2026-W51', null), Recurrence::dayOf('asked:7', 1),
        ]);
        self::assertSame(['2026-12-14', null, null], [
            Turn::lateSince('2026-12-14', CarbonImmutable::parse('2026-12-15 00:00')),
            Turn::lateSince('2026-12-14', CarbonImmutable::parse('2026-12-14 23:59')),
            Turn::lateSince(null, CarbonImmutable::parse('2026-12-14 23:59')),
        ]);
    }

    /** @return array{0: string, 1: string, 2: bool}|null */
    private static function said(string $cadence, string $at, ?string $since = '2020-01-01 00:00', int $hour = 7, ?int $weekday = null, ?int $day = null, ?int $month = null): ?array
    {
        $turn = Recurrence::turn(
            $cadence, CarbonImmutable::parse($at, 'Asia/Kuwait'), $since === null ? null : CarbonImmutable::parse($since, 'Asia/Kuwait'), $hour, $weekday, $day, $month,
        );

        return $turn === null ? null : [$turn->dueOn(), $turn->slot, $turn->isLate];
    }
}
