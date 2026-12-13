<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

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
        $s = ($start instanceof CarbonImmutable ? $start : CarbonImmutable::parse($start))->startOfDay();
        $e = ($end instanceof CarbonImmutable ? $end : CarbonImmutable::parse($end))->startOfDay();

        if ($e->lessThan($s)) {
            [$s, $e] = [$e, $s];
        }

        return new self($s, $e, $preset);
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
            'last_30_days' => new self($now->subDays(29), $now, 'last_30_days'),
            'last_90_days' => new self($now->subDays(89), $now, 'last_90_days'),
            'this_week' => new self($now->startOfWeek(), $now, 'this_week'),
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
            'today', 'yesterday', 'last_7_days', 'last_30_days', 'last_90_days',
            'this_week', 'this_month', 'last_month', 'this_quarter',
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
     */
    public function previous(): self
    {
        $length = $this->days();

        return match ($this->preset) {
            'this_month', 'month_to_date' => new self(
                $this->start->subMonthNoOverflow(),
                $this->start->subMonthNoOverflow()->addDays($length - 1),
                'previous',
            ),
            'this_year', 'year_to_date' => new self(
                $this->start->subYear(),
                $this->start->subYear()->addDays($length - 1),
                'previous',
            ),
            default => new self(
                $this->start->subDays($length),
                $this->start->subDay(),
                'previous',
            ),
        };
    }

    /** The granularity a chart over this range should use. */
    public function granularity(): string
    {
        return match (true) {
            $this->days() <= 2 => 'hour',
            $this->days() <= 62 => 'day',
            $this->days() <= 370 => 'week',
            default => 'month',
        };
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
