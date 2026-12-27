<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** So many days were agreed: how many it took, and what was agreed for each that was too many. */
final class Lateness
{
    /** The last day something agreed in days is in time. Days of work leave out the days of the week named, and no feast: those are not known here. */
    public static function lastDay(string $from, int $days, bool $ofWork = false, array $daysOff = [5, 6]): string
    {
        $day = CarbonImmutable::parse($from);

        if (! $ofWork) {
            return $day->addDays($days)->toDateString();
        }

        for ($left = $days; $left > 0;) {
            $day = $day->addDay();
            $left -= in_array($day->dayOfWeek, $daysOff, true) ? 0 : 1;
        }

        return $day->toDateString();
    }

    /** Days after the last one; nought in time, null where it is not here and not late yet. */
    public static function days(string $lastDay, ?string $done, string $today): ?int
    {
        return $done === null && $today <= $lastDay ? null : max(0, (int) CarbonImmutable::parse($lastDay)->diffInDays(CarbonImmutable::parse($done ?? $today), false));
    }

    /**
     * What a credit for being late comes to.
     *
     * @param  'day'|'week'|'once'  $per
     * @param  bool  $isBegun  a week that has begun counts as one
     * @param  ?string  $most  of a hundred, together
     */
    public static function credit(Money $of, string $percent, string $per, int $late, bool $isBegun, ?string $most): Money
    {
        $times = match ($per) {
            'day' => $late,
            'week' => $isBegun ? intdiv($late + 6, 7) : intdiv($late, 7),
            default => $late > 0 ? 1 : 0,
        };
        $share = BigDecimal::of($percent)->multipliedBy($times);

        return Money::of($of->amount->multipliedBy($most === null ? $share : BigDecimal::min($share, $most))->withPointMovedLeft(2), $of->currency)->rounded();
    }
}
