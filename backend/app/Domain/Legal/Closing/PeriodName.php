<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;

/**
 * What people call a closing period: its months. The period's own label is a code, fit for a file.
 */
final class PeriodName
{
    public static function of(ClosingPeriod $period, string $locale): string
    {
        return self::between($period->period_start->toDateString(), $period->period_end->toDateString(), $locale);
    }

    public static function between(string $first, string $last, string $locale): string
    {
        $from = CarbonImmutable::parse($first);
        $to = CarbonImmutable::parse($last);
        $say = static fn (CarbonImmutable $day, string $as): string => $day->locale($locale)->isoFormat($as);
        $wholeMonths = $from->day === 1 && $to->day === $to->daysInMonth;

        if ($wholeMonths && $from->isSameMonth($to)) {
            return $say($from, 'MMMM YYYY');
        }

        if ($wholeMonths && $from->month === 1 && $to->month === 12 && $from->year === $to->year) {
            return ($locale === 'ar' ? 'سنة ' : 'The year ').$from->year;
        }

        [$short, $full] = $wholeMonths ? ['MMMM', 'MMMM YYYY'] : ['D MMMM', 'D MMMM YYYY'];

        return $say($from, $from->year === $to->year ? $short : $full)
            .($locale === 'ar' ? ' إلى ' : ' to ')
            .$say($to, $full);
    }
}
