<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Goals;

use App\Domain\Analytics\Support\DateRange;
use Carbon\CarbonImmutable;

/**
 * Over how long a goal is read: a whole month, three, twelve, or as it stands on a day.
 *
 * Only months that are over are read, so that a figure is never low because its month still runs.
 */
final class GoalSpan
{
    public const DAY = 'day';

    public const MONTH = 'month';

    public const QUARTER = 'quarter';

    public const TWELVE_MONTHS = 'twelve_months';

    public const ALL = [self::DAY, self::MONTH, self::QUARTER, self::TWELVE_MONTHS];

    public const MONTHS = [self::MONTH => 1, self::QUARTER => 3, self::TWELVE_MONTHS => 12];

    /** The last whole span that is over by a day, or the day itself for what stands as it is. */
    public static function endingBy(string $over, CarbonImmutable $day): DateRange
    {
        if ($over === self::DAY) {
            return DateRange::of($day->toDateString(), $day->toDateString());
        }

        $end = self::lastWholeMonth($day);

        return DateRange::of($end->startOfMonth()->subMonthsNoOverflow(self::MONTHS[$over] - 1)->toDateString(), $end->toDateString());
    }

    /** The span before one, of the same length. */
    public static function before(string $over, DateRange $span): DateRange
    {
        return self::endingBy($over, CarbonImmutable::parse($span->startDate())->subDay());
    }

    /** The last day of the last month that is over by a day; the last day of a month counts as over. */
    public static function lastWholeMonth(CarbonImmutable $day): CarbonImmutable
    {
        $day = CarbonImmutable::parse($day->toDateString());

        return $day->isLastOfMonth() ? $day : $day->startOfMonth()->subDay();
    }
}
