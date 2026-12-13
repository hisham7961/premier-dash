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
     */
    public static function zone(): string
    {
        $zone = (string) config('premier.business_timezone', 'Asia/Kuwait');

        if (preg_match('#^[A-Za-z][A-Za-z0-9_+/-]*$#', $zone) !== 1) {
            throw new \InvalidArgumentException("Refusing to build SQL with the timezone name '{$zone}'.");
        }

        return $zone;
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
     * Today, in the business timezone.
     *
     * The application timezone is UTC, so `now()->startOfDay()` is three hours behind the
     * Kuwaiti day: between midnight and 03:00 local it names yesterday. Anything asking
     * "is this overdue today?" has to ask it in the timezone the business keeps.
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone())->startOfDay();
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
