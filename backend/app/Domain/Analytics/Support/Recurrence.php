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

    /**
     * Whether its moment has come: from the hour onwards, so a scheduler that missed 07:00 still
     * does the work at 08:00 instead of skipping the turn.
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
