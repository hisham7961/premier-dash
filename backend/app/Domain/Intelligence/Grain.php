<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use Carbon\CarbonImmutable;

/**
 * The time bucket a series is grouped into.
 *
 * Chosen by the owner, with a suggestion derived from the range: a year of daily points is 365
 * unreadable columns, and a week of monthly points is one. `suggest()` is advice the interface
 * offers, never a constraint it imposes.
 */
final class Grain
{
    public const HOUR = 'hour';

    public const DAY = 'day';

    public const WEEK = 'week';

    public const MONTH = 'month';

    public const QUARTER = 'quarter';

    public const YEAR = 'year';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::HOUR, self::DAY, self::WEEK, self::MONTH, self::QUARTER, self::YEAR];
    }

    public static function valid(string $grain): bool
    {
        return in_array($grain, self::all(), true);
    }

    /**
     * The grain that makes a range readable: roughly 7 to 60 points.
     *
     * Hourly is only ever suggested for one or two days, because the mirror records order
     * timestamps and an hourly series over a month is noise.
     */
    public static function suggest(DateRange $range): string
    {
        return self::forDays($range->days());
    }

    /**
     * The same ladder, keyed on a day count.
     *
     * `DateRange::granularity()` calls this rather than carrying a second copy. There used to be
     * two: this one, and a four-rung version in `DateRange` whose week rung ran to 370 days. For
     * every range between 181 and 370 days they disagreed, so `last_365_days` was fifty-two
     * weekly points to the dashboard trend and the assistant's stated granularity, and twelve
     * monthly ones to the Statistics Centre, the report definitions and the forecast — over the
     * same days, from the same engine. Evaluation case `period-12` is what caught it.
     */
    public static function forDays(int $days): string
    {
        return match (true) {
            $days <= 2 => self::HOUR,
            $days <= 62 => self::DAY,
            $days <= 180 => self::WEEK,
            $days <= 800 => self::MONTH,
            $days <= 2400 => self::QUARTER,
            default => self::YEAR,
        };
    }

    /**
     * How many buckets this grain produces over this range — used to refuse a request that
     * would return thousands of points nobody can read and no chart can draw.
     */
    public static function buckets(string $grain, DateRange $range): int
    {
        $days = $range->days();

        return (int) match ($grain) {
            self::HOUR => $days * 24,
            self::DAY => $days,
            self::WEEK => ceil($days / 7),
            self::MONTH => ceil($days / 28),
            self::QUARTER => ceil($days / 89),
            self::YEAR => ceil($days / 365),
            default => $days,
        };
    }

    /**
     * The PostgreSQL `date_trunc` unit. Written by this file alone and never interpolated from
     * request input: `AnalyticsQuery` validates the grain against `all()` before it gets here.
     */
    public static function truncUnit(string $grain): string
    {
        return match ($grain) {
            self::HOUR => 'hour',
            self::DAY => 'day',
            self::WEEK => 'week',
            self::MONTH => 'month',
            self::QUARTER => 'quarter',
            self::YEAR => 'year',
            default => throw new \InvalidArgumentException("Unknown grain '{$grain}'."),
        };
    }

    /**
     * `date_trunc` for one grain, with the business week start honoured.
     *
     * PostgreSQL's `date_trunc('week', ...)` always floors to Monday and offers no week-start
     * option, so a Saturday business week needs the timestamp shifted into a Monday-aligned week,
     * truncated, and shifted back.
     *
     * Written here rather than at each call site because every place that buckets in SQL has to
     * agree with `bucketStart()` above and with the others. Where one did not, the damage was
     * silent and total: the cash-flow horizon truncated to Mondays while its own axis was built
     * from Saturdays, so no row matched any bucket, every bucket read as nothing due, and a
     * ninety-day statement - the grain §35's own presets ask for - published a quarter in which
     * the business neither received nor paid anything. The totals beside it were right, which is
     * what made it convincing.
     *
     * The string is written by this file and the grain is validated before it arrives, so no
     * request input reaches the SQL.
     */
    public static function truncSql(string $grain, string $expression): string
    {
        if ($grain === self::WEEK) {
            $shift = BusinessTime::weekShiftDays();

            if ($shift > 0) {
                return "(date_trunc('week', {$expression} + interval '{$shift} days')"
                    ." - interval '{$shift} days')";
            }
        }

        return "date_trunc('".self::truncUnit($grain)."', {$expression})";
    }

    /**
     * The first moment of the bucket a given instant falls in, in the business timezone.
     *
     * The mirror image of `bucketEnd`, and needed for the same reason at the other end of a
     * window: a range that begins mid-month produces a leading bucket covering a fortnight,
     * and a fit that reads that fortnight as a month reads it as a collapse. The week case
     * follows `BusinessTime::weekStartsOn()` rather than Carbon's default, so this agrees with
     * the weekly buckets `date_trunc` and `weekShiftDays` produce.
     */
    public static function bucketStart(string $grain, CarbonImmutable $moment): CarbonImmutable
    {
        $local = $moment->setTimezone(BusinessTime::zone());

        return match ($grain) {
            self::HOUR => $local->startOfHour(),
            self::DAY => $local->startOfDay(),
            self::WEEK => $local->startOfDay()->subDays(
                ($local->dayOfWeek - BusinessTime::weekStartsOn() + 7) % 7,
            ),
            self::MONTH => $local->startOfMonth(),
            self::QUARTER => $local->startOfQuarter(),
            self::YEAR => $local->startOfYear(),
            default => throw new \InvalidArgumentException("Unknown grain '{$grain}'."),
        };
    }

    /**
     * The last moment a bucket covers, in the business timezone.
     *
     * Used to tell a finished bucket from one still filling up. A projection built on a
     * half-elapsed month reads the half as a collapse and carries that collapse forward, so
     * the series has to know where its own last complete bucket is.
     */
    public static function bucketEnd(string $grain, string $bucket): CarbonImmutable
    {
        $start = CarbonImmutable::parse($bucket, BusinessTime::zone());

        $next = match ($grain) {
            self::HOUR => $start->addHour(),
            self::DAY => $start->addDay(),
            self::WEEK => $start->addWeek(),
            self::MONTH => $start->addMonthNoOverflow(),
            self::QUARTER => $start->addMonthsNoOverflow(3),
            self::YEAR => $start->addYear(),
            default => throw new \InvalidArgumentException("Unknown grain '{$grain}'."),
        };

        return $next->subMicrosecond();
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::HOUR => ['en' => 'Hourly', 'ar' => 'كل ساعة'],
            self::DAY => ['en' => 'Daily', 'ar' => 'يومي'],
            self::WEEK => ['en' => 'Weekly', 'ar' => 'أسبوعي'],
            self::MONTH => ['en' => 'Monthly', 'ar' => 'شهري'],
            self::QUARTER => ['en' => 'Quarterly', 'ar' => 'ربع سنوي'],
            self::YEAR => ['en' => 'Yearly', 'ar' => 'سنوي'],
        ];
    }

    /**
     * The bucket as a noun rather than as an adjective.
     *
     * `labels()` names the aggregation — "Daily", "يومي" — which is what a control that picks
     * one should say. A sentence about the buckets themselves needs the other form: "8 days
     * with sales are needed", "no typical day to measure an unusual one against". Two
     * detectors wrote their own Arabic copy of this list before it lived here.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function nouns(): array
    {
        return [
            self::HOUR => ['en' => 'hour', 'ar' => 'ساعة'],
            self::DAY => ['en' => 'day', 'ar' => 'يوم'],
            self::WEEK => ['en' => 'week', 'ar' => 'أسبوع'],
            self::MONTH => ['en' => 'month', 'ar' => 'شهر'],
            self::QUARTER => ['en' => 'quarter', 'ar' => 'ربع سنة'],
            self::YEAR => ['en' => 'year', 'ar' => 'سنة'],
        ];
    }

    /** One grain's noun in one language, falling back to the key no reader should ever see. */
    public static function noun(string $grain, string $locale = 'en'): string
    {
        return self::nouns()[$grain][$locale] ?? self::nouns()[$grain]['en'] ?? $grain;
    }
}
