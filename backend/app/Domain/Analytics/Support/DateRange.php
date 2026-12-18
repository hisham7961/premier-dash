<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Intelligence\Grain;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * An inclusive range of calendar dates in the business timezone.
 *
 * Dates, not timestamps: "last 7 days" means seven whole business days, and a figure must
 * not change because a query ran at 23:59 rather than 00:01. Conversion to UTC happens only
 * where a timestamp column is involved.
 */
final class DateRange implements JsonSerializable
{
    private function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $preset,
    ) {}

    public static function of(CarbonImmutable|string $start, CarbonImmutable|string $end, string $preset = 'custom'): self
    {
        $s = self::day($start);
        $e = self::day($end);

        if ($e->lessThan($s)) {
            [$s, $e] = [$e, $s];
        }

        return new self($s, $e, $preset);
    }

    /**
     * A calendar date, as the start of that day in the business timezone.
     *
     * The application timezone is UTC, so parsing '2026-06-01' without saying otherwise gives
     * midnight UTC — 03:00 in Kuwait. A custom range built that way covers 1 June 03:00 to
     * 1 July 03:00 local, three hours adrift from the same range chosen from the date pill,
     * which preset() builds in the business timezone. The two have to agree, so both are read
     * here. Only the date part is taken: this class deals in whole days.
     */
    private static function day(CarbonImmutable|string $value): CarbonImmutable
    {
        $date = $value instanceof CarbonImmutable ? $value->toDateString() : $value;

        return CarbonImmutable::parse($date, BusinessTime::zone())->startOfDay();
    }

    /**
     * The presets the dashboard's date pill offers.
     *
     * "Today" is included: with the sync intervals in use, today's figures are partial by
     * nature, and the freshness line says so rather than the figure pretending otherwise.
     */
    public static function preset(string $key, ?CarbonImmutable $now = null): self
    {
        $now = ($now ?? CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait')))->startOfDay();

        return match ($key) {
            'today' => new self($now, $now, 'today'),
            'yesterday' => new self($now->subDay(), $now->subDay(), 'yesterday'),
            'last_7_days' => new self($now->subDays(6), $now, 'last_7_days'),
            'last_14_days' => new self($now->subDays(13), $now, 'last_14_days'),
            'last_30_days' => new self($now->subDays(29), $now, 'last_30_days'),
            'last_60_days' => new self($now->subDays(59), $now, 'last_60_days'),
            'last_90_days' => new self($now->subDays(89), $now, 'last_90_days'),
            'last_180_days' => new self($now->subDays(179), $now, 'last_180_days'),
            'last_365_days' => new self($now->subDays(364), $now, 'last_365_days'),
            'this_week' => new self($now->startOfWeek(), $now, 'this_week'),
            'last_week' => new self($now->subWeek()->startOfWeek(), $now->subWeek()->endOfWeek()->startOfDay(), 'last_week'),
            'last_quarter' => new self($now->subMonthsNoOverflow(3)->firstOfQuarter(), $now->subMonthsNoOverflow(3)->lastOfQuarter()->startOfDay(), 'last_quarter'),
            'this_month' => new self($now->startOfMonth(), $now, 'this_month'),
            'last_month' => new self($now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()->startOfDay(), 'last_month'),
            'this_quarter' => new self($now->firstOfQuarter(), $now, 'this_quarter'),
            'this_year' => new self($now->startOfYear(), $now, 'this_year'),
            'last_year' => new self($now->subYear()->startOfYear(), $now->subYear()->endOfYear()->startOfDay(), 'last_year'),
            'month_to_date' => new self($now->startOfMonth(), $now, 'month_to_date'),
            'year_to_date' => new self($now->startOfYear(), $now, 'year_to_date'),
            default => throw new \InvalidArgumentException("Unknown date preset '{$key}'."),
        };
    }

    /** @return list<string> */
    public static function presets(): array
    {
        return [
            'today', 'yesterday',
            'last_7_days', 'last_14_days', 'last_30_days', 'last_60_days', 'last_90_days',
            'last_180_days', 'last_365_days',
            'this_week', 'last_week', 'this_month', 'last_month',
            'this_quarter', 'last_quarter',
            'month_to_date', 'this_year', 'year_to_date', 'last_year',
        ];
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    /**
     * The comparable earlier period: the same number of days, ending the day before this
     * range starts.
     *
     * Calendar presets compare against the previous calendar period instead, so "this
     * month" on the 9th compares against the first 9 days of last month rather than against
     * an arbitrary nine-day window.
     *
     * The calendar windows are clamped to the end of that earlier month or year. Without
     * the clamp a longer current period spills forwards over the shorter earlier one: on
     * 31 March the previous window would run 1 February to 3 March, counting three days of
     * the current period as though they belonged to the comparison, and so reporting growth
     * against a window that includes part of itself.
     */
    public function previous(): self
    {
        $length = $this->days();

        return match ($this->preset) {
            'this_quarter' => self::endingBy(
                $this->start->subMonthsNoOverflow(3),
                $length,
                static fn (CarbonImmutable $start): CarbonImmutable => $start->lastOfQuarter()->startOfDay(),
            ),
            'this_month', 'month_to_date' => self::endingBy(
                $this->start->subMonthNoOverflow(),
                $length,
                static fn (CarbonImmutable $start): CarbonImmutable => $start->endOfMonth()->startOfDay(),
            ),
            'this_year', 'year_to_date' => self::endingBy(
                $this->start->subYear(),
                $length,
                static fn (CarbonImmutable $start): CarbonImmutable => $start->endOfYear()->startOfDay(),
            ),
            default => new self(
                $this->start->subDays($length),
                $this->start->subDay(),
                'previous',
            ),
        };
    }

    /**
     * A comparison window of at most $length days from $start, never running past the end of
     * the calendar period $limit names.
     *
     * @param  \Closure(CarbonImmutable): CarbonImmutable  $limit
     */
    private static function endingBy(CarbonImmutable $start, int $length, \Closure $limit): self
    {
        $end = $start->addDays($length - 1);
        $last = $limit($start);

        return new self($start, $end->greaterThan($last) ? $last : $end, 'previous');
    }

    /**
     * The granularity a chart over this range should use.
     *
     * One ladder, held by `Grain`, which is where the vocabulary's constants live. This method
     * used to carry its own four-rung copy that disagreed with `Grain::suggest()` for every
     * range between 181 and 370 days.
     */
    public function granularity(): string
    {
        return Grain::forDays($this->days());
    }

    public function startDate(): string
    {
        return $this->start->toDateString();
    }

    public function endDate(): string
    {
        return $this->end->toDateString();
    }

    /** The UTC half-open interval for querying timestamp columns. */
    public function utcStart(): CarbonImmutable
    {
        return $this->start->setTimezone('UTC');
    }

    public function utcEndExclusive(): CarbonImmutable
    {
        return $this->end->addDay()->setTimezone('UTC');
    }

    public function contains(CarbonImmutable $date): bool
    {
        return $date->startOfDay()->betweenIncluded($this->start, $this->end);
    }

    public function key(): string
    {
        return $this->preset.':'.$this->startDate().':'.$this->endDate();
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'preset' => $this->preset,
            'start' => $this->startDate(),
            'end' => $this->endDate(),
            'days' => $this->days(),
            'granularity' => $this->granularity(),
        ];
    }
}
