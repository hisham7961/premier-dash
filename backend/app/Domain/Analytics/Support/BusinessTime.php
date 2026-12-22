<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Carbon\CarbonImmutable;

/**
 * SQL for reading a UTC timestamp column as a date in the business timezone.
 *
 * Timestamps are stored in UTC and every reported figure is bucketed by business-local
 * calendar day, so the two have to be reconciled somewhere. Doing it in PHP would mean
 * fetching every row; doing it in SQL keeps the grouping in the database where it belongs.
 *
 * Without this an order placed at 01:00 in Kuwait is recorded as 22:00 the previous day in
 * UTC, so it is counted in the range (the range is converted to UTC for the comparison) but
 * then grouped under a day the range does not cover — dropping it from the chart that is
 * supposed to add up to the headline figure.
 *
 * Date columns (invoice_date, payment date) carry no time and need none of this.
 */
final class BusinessTime
{
    /**
     * The configured timezone, checked before it is written into SQL.
     *
     * The value comes from configuration rather than from a request, but it is still
     * interpolated into a query, so it is confirmed to be a timezone name and nothing else.
     *
     * `$zone` is for a question asked about somebody whose calendar is not the business's own: a
     * legal entity's filing is due on its jurisdiction's day. It passes the same check.
     */
    public static function zone(?string $zone = null): string
    {
        $zone ??= (string) config('premier.business_timezone', 'Asia/Kuwait');

        if (preg_match('#^[A-Za-z][A-Za-z0-9_+/-]*$#', $zone) !== 1) {
            throw new \InvalidArgumentException("Refusing to build SQL with the timezone name '{$zone}'.");
        }

        return $zone;
    }

    /**
     * The day the business week starts on, as a Carbon day-of-week number (0 = Sunday).
     *
     * Kuwait's working week begins on Saturday, so a weekly figure that starts on Monday
     * splits the weekend across two buckets and makes every week look wrong. Configurable
     * because the next company this is pointed at may not keep the same week.
     */
    public static function weekStartsOn(): int
    {
        $days = ['sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6];
        $configured = strtolower(trim((string) config('premier.week_starts_on', 'saturday')));

        if (! isset($days[$configured])) {
            throw new \InvalidArgumentException("'{$configured}' is not a day of the week.");
        }

        return $days[$configured];
    }

    /**
     * How many days to shift a timestamp so PostgreSQL's Monday-only `date_trunc('week', …)`
     * floors to the business week instead.
     *
     * `date_trunc` has no week-start option, so the timestamp is pushed forward to the
     * nearest Monday-aligned week, truncated, and pushed back. A Monday business week needs
     * no shift at all. The result is a small whole number computed here, never user input.
     */
    public static function weekShiftDays(): int
    {
        // Carbon 0=Sunday … 6=Saturday; ISO 1=Monday … 7=Sunday.
        $iso = self::weekStartsOn() === 0 ? 7 : self::weekStartsOn();

        return (7 - ($iso - 1)) % 7;
    }

    /** The column's instant as a wall-clock timestamp in the business timezone. */
    public static function local(string $column): string
    {
        return "({$column} AT TIME ZONE 'UTC' AT TIME ZONE '".self::zone()."')";
    }

    /** The business-local calendar day the column's instant falls on. */
    public static function localDate(string $column): string
    {
        return self::local($column).'::date';
    }

    /**
     * SQL for today's date in the business timezone, evaluated by the database.
     *
     * Deliberately not `localDate('now()')`. That form is written for the mirror's naive
     * `timestamp` columns: it reads the column as UTC and converts it to the business zone.
     * `now()` is already a `timestamptz`, so one conversion is all it takes, and running the
     * column form over it moves the instant three hours the wrong way — at 22:44 UTC the two
     * forms answer different days.
     *
     * Read from the database rather than from PHP because an expression built once and held in a
     * registry's static cache would freeze today's date for the life of the worker process.
     */
    public static function todaySql(): string
    {
        return "(now() AT TIME ZONE '".self::zone()."')::date";
    }

    /**
     * Today, in the business timezone.
     *
     * The application timezone is UTC, so `now()->startOfDay()` is three hours behind the
     * Kuwaiti day: between midnight and 03:00 local it names yesterday. Anything asking
     * "is this overdue today?" has to ask it in the timezone the business keeps.
     */
    public static function today(?string $zone = null): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone($zone))->startOfDay();
    }

    /**
     * The calendar day an instant falls on, in the business timezone or the one named.
     *
     * Not `CarbonImmutable::parse($instant, $zone)`: given a Carbon instance, `parse` ignores the
     * zone without saying so and answers in the instance's own.
     */
    public static function dayOf(CarbonImmutable $instant, ?string $zone = null): string
    {
        return $instant->setTimezone(self::zone($zone))->toDateString();
    }

    /**
     * The half-open UTC interval covering the business-local days $from to $to inclusive.
     *
     * Both bounds are read as dates in the business timezone, whatever timezone the caller's
     * own Carbon instance carries, and the upper bound is the exclusive start of the day
     * after $to, so a filter cannot both include the last day and spill into the next.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public static function window(CarbonImmutable|string|null $from, CarbonImmutable|string|null $to): array
    {
        return [self::dayStart($from), self::dayStart($to)->addDay()];
    }

    /** The UTC instant at which a business-local calendar day begins. */
    public static function dayStart(CarbonImmutable|string|null $day): CarbonImmutable
    {
        $date = $day instanceof CarbonImmutable ? $day->toDateString() : (string) $day;

        return CarbonImmutable::parse($date, self::zone())->startOfDay()->setTimezone('UTC');
    }
}
