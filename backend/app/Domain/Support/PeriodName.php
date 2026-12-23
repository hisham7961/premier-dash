<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\ClosingPeriod;
use Carbon\CarbonImmutable;

/**
 * What people call a span of days: its months where it is whole months, and its days where it is not.
 */
final class PeriodName
{
    /** A closing period by its months. Its own label is a code, fit for a file. */
    public static function of(ClosingPeriod $period, string $locale): string
    {
        return self::between($period->period_start->toDateString(), $period->period_end->toDateString(), $locale);
    }

    /** @param  bool  $within  whether it stands inside a sentence rather than at the head of something */
    public static function between(string $first, string $last, string $locale, bool $within = false): string
    {
        $from = CarbonImmutable::parse($first);
        $to = CarbonImmutable::parse($last);
        $say = static fn (CarbonImmutable $day, string $as): string => $day->locale($locale)->isoFormat($as);
        $wholeMonths = $from->day === 1 && $to->day === $to->daysInMonth;

        if ($wholeMonths && $from->isSameMonth($to)) {
            return $say($from, 'MMMM YYYY');
        }

        if ($wholeMonths && $from->month === 1 && $to->month === 12 && $from->year === $to->year) {
            return ($locale === 'ar' ? 'سنة ' : ($within ? 'the year ' : 'The year ')).$from->year;
        }

        if ($first === $last) {
            return self::day($first, $locale);
        }

        [$short, $full] = $wholeMonths ? ['MMMM', 'MMMM YYYY'] : ['D MMMM', 'D MMMM YYYY'];
        $short = $from->isSameMonth($to) ? 'D' : $short;

        return $say($from, $from->year === $to->year ? $short : $full)
            .($locale === 'ar' ? ' إلى ' : ' to ')
            .$say($to, $full);
    }

    /** The month a day lies in. */
    public static function month(string $day, string $locale): string
    {
        return CarbonImmutable::parse($day)->locale($locale)->isoFormat('MMMM YYYY');
    }

    /** One day, inside a sentence. */
    public static function day(string $day, string $locale): string
    {
        return CarbonImmutable::parse($day)->locale($locale)->isoFormat('D MMMM YYYY');
    }

    /** What somebody typed in a field for words, where it is often a day: a day as a day, and the rest as they wrote it. */
    public static function dayOrWords(string $typed, string $locale): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed) === 1 ? self::day($typed, $locale) : $typed;
    }
}
