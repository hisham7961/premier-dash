<?php

declare(strict_types=1);

namespace App\Domain\Budgeting\Versions;

use Carbon\CarbonImmutable;

/** The months, quarters or the whole of a year that begins in the month the company says. */
final class YearInPeriods
{
    private const MONTHS = ['month' => 1, 'quarter' => 3, 'year' => 12];

    /** @return list<array{start: string, end: string}> */
    public static function of(string $startsOn, string $periodType): array
    {
        $first = CarbonImmutable::parse($startsOn)->startOfMonth();
        $long = self::MONTHS[$periodType];

        return array_map(static fn (int $at): array => [
            'start' => $first->addMonthsNoOverflow($at * $long)->toDateString(),
            'end' => $first->addMonthsNoOverflow(($at + 1) * $long)->subDay()->toDateString(),
        ], range(0, intdiv(12, $long) - 1));
    }

    /**
     * Whether the pages of budgets count this period too: they know the quarters and years of the calendar and no others.
     */
    public static function isOfTheCalendar(string $start, string $periodType): bool
    {
        return ((int) substr($start, 5, 2) - 1) % self::MONTHS[$periodType] === 0;
    }
}
