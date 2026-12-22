<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\DateRange;
use Carbon\CarbonImmutable;

/**
 * What a period is being measured against.
 *
 * Every mode produces a comparison window of comparable length. A partial period is never set
 * against a whole one: month-to-date on the 14th compares against the first fourteen days of the
 * earlier month, not against all thirty-one, because "down 54% on last month" is a lie told by
 * arithmetic when seventeen days of the month have not happened yet.
 */
final class ComparisonMode
{
    /** The window of the same length immediately before this one. */
    public const PREVIOUS = 'previous_period';

    /** The same calendar dates a year earlier. */
    public const LAST_YEAR = 'same_period_last_year';

    /** The same calendar dates a month earlier. */
    public const LAST_MONTH = 'month_over_month';

    /** The same calendar dates a quarter earlier. */
    public const LAST_QUARTER = 'quarter_over_quarter';

    /** A window the caller names. */
    public const CUSTOM = 'custom';

    /** No comparison at all. */
    public const NONE = 'none';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::NONE, self::PREVIOUS, self::LAST_YEAR, self::LAST_MONTH, self::LAST_QUARTER, self::CUSTOM];
    }

    public static function valid(string $mode): bool
    {
        return in_array($mode, self::all(), true);
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::NONE => ['en' => 'No comparison', 'ar' => 'بدون مقارنة'],
            self::PREVIOUS => ['en' => 'Previous period', 'ar' => 'الفترة السابقة'],
            self::LAST_YEAR => ['en' => 'Same period last year', 'ar' => 'الفترة نفسها من العام الماضي'],
            self::LAST_MONTH => ['en' => 'Month over month', 'ar' => 'مقارنة شهرية'],
            self::LAST_QUARTER => ['en' => 'Quarter over quarter', 'ar' => 'مقارنة ربع سنوية'],
            self::CUSTOM => ['en' => 'Custom period', 'ar' => 'فترة مخصصة'],
        ];
    }

    /**
     * The window to measure against.
     *
     * @throws InvalidAnalyticsQuery
     */
    public static function resolve(string $mode, DateRange $range, ?string $start = null, ?string $end = null): ?DateRange
    {
        return match ($mode) {
            self::NONE => null,
            self::PREVIOUS => $range->previous(),
            self::LAST_YEAR => DateRange::of($range->start->subYear(), $range->end->subYear(), 'same_period_last_year'),
            self::LAST_MONTH => DateRange::of($range->start->subMonthNoOverflow(), $range->end->subMonthNoOverflow(), 'month_over_month'),
            self::LAST_QUARTER => DateRange::of($range->start->subMonthsNoOverflow(3), $range->end->subMonthsNoOverflow(3), 'quarter_over_quarter'),
            self::CUSTOM => self::custom($start, $end),
            default => throw new InvalidAnalyticsQuery('compare', "Unknown comparison '{$mode}'."),
        };
    }

    private static function custom(?string $start, ?string $end): DateRange
    {
        if ($start === null || $end === null) {
            throw new InvalidAnalyticsQuery('compare_start', 'A custom comparison needs both of its dates.', arabic: 'أدخل تاريخ بداية فترة المقارنة وتاريخ نهايتها.');
        }

        return DateRange::of(CarbonImmutable::parse($start), CarbonImmutable::parse($end), 'custom');
    }
}
