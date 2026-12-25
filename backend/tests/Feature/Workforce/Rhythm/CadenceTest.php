<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Rhythm;

use App\Domain\Workforce\Rhythm\Cadence;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CadenceTest extends TestCase
{
    /** @return list<string> the next times as the clock on the wall shows them */
    private static function times(Cadence $of, string $from, int $many = 3): array
    {
        $at = CarbonImmutable::parse($from);

        return array_map(static function () use ($of, &$at): string {
            $at = $of->after($at);

            return $at->setTimezone($of->zone)->format('D Y-m-d H:i');
        }, range(1, $many));
    }

    #[Test]
    public function the_hour_of_the_wall_stays_when_the_clocks_change(): void
    {
        $london = new Cadence('day', '08:00', null, 'Europe/London');
        self::assertSame(['Sat 2027-03-27 08:00', 'Sun 2027-03-28 08:00', 'Mon 2027-03-29 08:00'], self::times($london, '2027-03-26T12:00:00Z'));
        self::assertSame('2027-03-28T07:00:00+00:00', $london->after(CarbonImmutable::parse('2027-03-27T12:00:00Z'))->toIso8601String());

        // This hour is left out on the 28th, and comes as soon as the clock goes on.
        self::assertSame('2027-03-28T01:30:00+00:00', (new Cadence('day', '01:30', null, 'Europe/London'))->after(CarbonImmutable::parse('2027-03-27T12:00:00Z'))->toIso8601String());

        // And this one the last day of October has twice. It counts once.
        $twice = new Cadence('day', '01:30', null, 'Europe/London');
        $first = $twice->after(CarbonImmutable::parse('2027-10-30T12:00:00Z'));
        self::assertSame(['2027-10-31', '2027-11-01'], [$twice->slot($first), $twice->slot($twice->after($first))]);
    }

    #[Test]
    public function each_rhythm_has_its_days_and_the_weekend_is_that_of_the_place(): void
    {
        self::assertSame(['Thu 2027-07-15 08:00', 'Sun 2027-07-18 08:00', 'Mon 2027-07-19 08:00'], self::times(new Cadence('workday', '08:00', null, 'Asia/Kuwait', [5, 6]), '2027-07-14T10:00:00Z'));
        self::assertSame(['Thu 2027-07-15 08:00', 'Fri 2027-07-16 08:00', 'Sat 2027-07-17 08:00'], self::times(new Cadence('workday', '08:00', null, 'Asia/Kuwait'), '2027-07-14T10:00:00Z'));
        self::assertSame(['Mon 2027-07-19 09:00', 'Mon 2027-07-26 09:00', 'Mon 2027-08-02 09:00'], self::times(new Cadence('week', '09:00', 1, 'Asia/Kuwait'), '2027-07-14T10:00:00Z'));
        self::assertSame(['Wed 2027-07-28 09:00', 'Sat 2027-08-28 09:00', 'Tue 2027-09-28 09:00'], self::times(new Cadence('month', '09:00', 28, 'Asia/Kuwait'), '2027-07-14T10:00:00Z'));
        self::assertSame(['Tue 2027-10-05 09:00', 'Wed 2028-01-05 09:00', 'Wed 2028-04-05 09:00'], self::times(new Cadence('quarter', '09:00', 5, 'Asia/Kuwait'), '2027-07-14T10:00:00Z'));
        self::assertSame(['Sun 2027-08-01 08:00'], self::times(new Cadence('day', '08:00', null, 'Asia/Kuwait', fromOn: '2027-08-01'), '2027-07-14T10:00:00Z', 1));
    }

    #[Test]
    public function what_falls_into_the_quiet_hours_comes_when_they_are_over(): void
    {
        self::assertSame(['Thu 2027-07-15 07:00', 'Fri 2027-07-16 07:00'], self::times(new Cadence('day', '05:00', null, 'Asia/Kuwait', [], ['22:00', '07:00']), '2027-07-14T10:00:00Z', 2));
        // Late in the evening it is the morning after, and still the time of the day before.
        self::assertSame(['Thu 2027-07-15 07:00', 'Fri 2027-07-16 07:00'], self::times(new Cadence('day', '23:00', null, 'Asia/Kuwait', [], ['22:00', '07:00']), '2027-07-14T10:00:00Z', 2));
        self::assertSame(['Wed 2027-07-14 14:00'], self::times(new Cadence('day', '12:30', null, 'Asia/Kuwait', [], ['12:00', '14:00']), '2027-07-14T06:00:00Z', 1));
    }

    #[Test]
    public function of_several_that_went_by_the_last_is_known_and_how_long_it_makes_sense(): void
    {
        $daily = new Cadence('day', '08:00', null, 'Asia/Kuwait');
        $known = CarbonImmutable::parse('2027-07-10T05:00:00Z');
        $last = $daily->lastUntil($known, CarbonImmutable::parse('2027-07-14T06:00:00Z'));
        self::assertSame(['2027-07-14', 4], [$daily->slot($last), $daily->between($known, $last)]);
        self::assertSame('2027-07-14T11:00:00+00:00', $daily->makesSenseUntil($last)->toIso8601String());
        // The brief of a day is worth nothing on the next one.
        $late = new Cadence('day', '22:00', null, 'Asia/Kuwait');
        self::assertSame('2027-07-14T21:00:00+00:00', $late->makesSenseUntil(CarbonImmutable::parse('2027-07-14T19:00:00Z'))->toIso8601String());
        self::assertSame('2027-07-15T17:00:00+00:00', (new Cadence('week', '08:00', 3, 'Asia/Kuwait'))->makesSenseUntil(CarbonImmutable::parse('2027-07-14T05:00:00Z'))->toIso8601String());
    }
}
