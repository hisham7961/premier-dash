<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Carbon\CarbonImmutable;

/**
 * How often something repeats, and the name of one turn of it.
 *
 * Two firings that share a slot are the same turn, which is how a duplicate is recognised without
 * holding a lock while the work is done. Every instant is read in the zone it is handed over in, so
 * the caller decides whose clock it is.
 */
final class Recurrence
{
    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const MONTHLY = 'monthly';

    public const QUARTERLY = 'quarterly';

    public const ANNUAL = 'annual';

    /** @var list<string> the most frequent first */
    public const ALL = [self::DAILY, self::WEEKLY, self::MONTHLY, self::QUARTERLY, self::ANNUAL];

    /** The latest day of the month that every month has. */
    public const LAST_SAFE_DAY = 28;

    public static function exists(string $cadence): bool
    {
        return in_array($cadence, self::ALL, true);
    }

    /** `2027-03-05`, `2027-W09`, `2027-03`, `2027-Q1` or `2027`. */
    public static function slot(string $cadence, CarbonImmutable $at): string
    {
        return match ($cadence) {
            self::WEEKLY => $at->format('o-\WW'),
            self::MONTHLY => $at->format('Y-m'),
            self::QUARTERLY => $at->format('Y').'-Q'.$at->quarter,
            self::ANNUAL => $at->format('Y'),
            default => $at->format('Y-m-d'),
        };
    }

    /** How many days after its own a turn that was missed is still made: about as long as it is worth having. */
    private const MADE_UP_WITHIN = [self::WEEKLY => 5, self::MONTHLY => 20, self::QUARTERLY => 60, self::ANNUAL => 180];

    /** A daily one is made up for in the first hours of the next day, before anybody waits for that day's. */
    private const DAILY_UNTIL_HOUR = 6;

    /**
     * The turn to be made now, or null.
     *
     * On its own day from the hour onwards. After it, where nobody was there to make it, for as long as a
     * rhythm of that length allows: only the last one that was missed, by its own name, so that a slot taken
     * once keeps it from being made twice.
     *
     * @param  ?CarbonImmutable  $since  when it was set up as it is now. A turn before that was not missed.
     *                                   Where nobody can say, none is made up for.
     */
    public static function turn(
        string $cadence,
        CarbonImmutable $at,
        ?CarbonImmutable $since,
        int $hour,
        ?int $weekday = null,
        ?int $day = null,
        ?int $month = null,
    ): ?Turn {
        if (self::isDue($cadence, $at, $hour, $weekday, $day, $month)) {
            return new Turn($at->setTime($hour, 0), self::slot($cadence, $at), false);
        }

        $within = self::MADE_UP_WITHIN[$cadence] ?? ($at->hour < self::DAILY_UNTIL_HOUR ? 1 : 0);

        for ($back = 1; $since !== null && $back <= $within; $back++) {
            $dueAt = $at->subDays($back)->setTime($hour, 0);

            if (self::isDue($cadence, $dueAt, $hour, $weekday, $day, $month)) {
                return $dueAt->lessThan($since) ? null : new Turn($dueAt, self::slot($cadence, $dueAt), true);
            }
        }

        return null;
    }

    /** The day a turn of a day or of a week falls on, by its name. */
    public static function dayOf(string $slot, ?int $weekday): ?string
    {
        if (preg_match('/^(\d{4})-W(\d{2})$/', $slot, $week) === 1) {
            return $weekday === null ? null : CarbonImmutable::create(2000, 1, 1)->setISODate((int) $week[1], (int) $week[2], $weekday === 0 ? 7 : $weekday)->toDateString();
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot) === 1 ? $slot : null;
    }

    /**
     * Whether its moment has come on the day it falls on: from the hour onwards, so a scheduler that missed 07:00 still
     * does the work at 08:00 instead of skipping the turn. The coming days are asked here, and what is to
     * be made now is asked of {@see self::turn()}.
     *
     * @param  int|null  $weekday  0 is Sunday
     * @param  int|null  $month  the month of the quarter (1 to 3) or of the year (1 to 12); the first
     *                           when it is not stated
     */
    public static function isDue(
        string $cadence,
        CarbonImmutable $at,
        int $hour,
        ?int $weekday = null,
        ?int $day = null,
        ?int $month = null,
    ): bool {
        if ($at->hour < $hour) {
            return false;
        }

        return match ($cadence) {
            self::WEEKLY => $weekday !== null && $at->dayOfWeek === $weekday,
            self::MONTHLY => $day !== null && $at->day === $day,
            self::QUARTERLY => $day !== null && $at->day === $day && ($at->month - 1) % 3 === ($month ?? 1) - 1,
            self::ANNUAL => $day !== null && $at->day === $day && $at->month === ($month ?? 1),
            default => true,
        };
    }
}
