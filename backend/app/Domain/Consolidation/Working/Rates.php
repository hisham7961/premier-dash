<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Domain\Money\CurrencyConverter;
use App\Models\ConsolidationPolicy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The rates one report takes, by its approved policy and out of the mirrored tables.
 *
 * Which rate applies on a day is the converter's answer, here as on every other page. What is this
 * class's own is what a group needs beside it: the average of a month, and the rate between two
 * currencies of which neither is the one the table is kept in.
 *
 * A day without a rate leaves the figure without one. It is never the day before last year's, and it
 * is never one.
 */
final class Rates
{
    /** As many places as Odoo keeps of a rate, and as many as the report keeps of one. */
    public const PLACES = 12;

    /** @var array<string, array<string, mixed>> what was used, as it is kept with the report */
    private array $used = [];

    /** @var array<string, Rate> */
    private array $known = [];

    /** @param  array<int, object>  $companies  id => id, currency_code and odoo_connection_id, with the one whose table serves all of them where the policy names one */
    public function __construct(
        private readonly CurrencyConverter $converter,
        private readonly ConsolidationPolicy $policy,
        private readonly array $companies,
        private readonly string $to,
    ) {}

    public function group(): string
    {
        return (string) $this->policy->currency_code;
    }

    /** What stands at the end of the period is worth what it is worth on that day. */
    public function closing(int $company, string $currency): Rate
    {
        return $this->of($company, $currency, ConsolidationPolicy::CLOSING, $this->to);
    }

    /** What was earned or spent on a day, by the policy: at the rate of that day, or at the average of its month. */
    public function flow(Taken $taken, string $on): Rate
    {
        return $this->of($taken->company, $taken->currency, (string) $this->policy->flows_rate, $this->policy->flows_rate === ConsolidationPolicy::MONTHLY_AVERAGE ? substr($on, 0, 7) : $on);
    }

    /** What was put into equity on a day, by the policy: at the rate of that day, or at that of the last. */
    public function equity(Taken $taken, string $on): Rate
    {
        return $this->policy->equity_rate === ConsolidationPolicy::CLOSING
            ? $this->closing($taken->company, $taken->currency)
            : $this->of($taken->company, $taken->currency, (string) $this->policy->equity_rate, $on);
    }

    /** @param  string  $period  a day, or a month as `2026-03` where the average is what is asked for */
    public function of(int $company, string $currency, string $basis, string $period): Rate
    {
        if ($currency === $this->group()) {
            return new Rate(BigDecimal::one(), null, $period);
        }

        $key = implode('|', [$company, $currency, $basis, $period]);

        return $this->known[$key] ??= $this->keep($company, $currency, $basis === ConsolidationPolicy::MONTHLY_AVERAGE
            ? $this->average($company, $currency, $period)
            : $this->day($company, $currency, $basis, $period));
    }

    /** @return list<array<string, mixed>> */
    public function used(): array
    {
        return array_values($this->used);
    }

    /**
     * The rates of the last day that were given before it. Such a rate holds until the next one, for as
     * long as the platform lets one stand, and whoever reads the report is told which day it is of.
     *
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    public function olderThanTheEnd(): array
    {
        $older = array_filter($this->used, static fn (array $one): bool => $one['basis'] === ConsolidationPolicy::CLOSING && $one['given_on'] !== null && $one['given_on'] < $one['period']);

        return Reason::together(...array_map(static fn (array $one): array => [
            Reason::of('closing_rate_is_older', ['currency' => $one['from_currency'], 'into' => $one['to_currency'], 'on' => $one['given_on'], 'last' => $one['period']]),
        ], array_values($older)));
    }

    private function day(int $company, string $currency, string $basis, string $on): Rate
    {
        [$rate, $given] = $this->on($company, $currency, $on);

        return new Rate($rate, $basis, $on, $rate === null ? [$this->lacks($currency, $on)] : [], $rate === null ? $on : null, givenOn: $given);
    }

    /**
     * The mean of what applied on every day of the month, and up to the last day of the report in the
     * month it ends in. Of all of them or of none: an average of the days that have a rate would be
     * the average of another month.
     */
    private function average(int $company, string $currency, string $month): Rate
    {
        $day = CarbonImmutable::parse($month.'-01');
        $last = min($day->endOfMonth()->toDateString(), $this->to);
        $sum = BigDecimal::zero();
        $days = 0;
        $oldest = null;

        for (; $day->toDateString() <= $last; $day = $day->addDay()) {
            [$rate, $given] = $this->on($company, $currency, $day->toDateString());

            if ($rate === null) {
                return new Rate(null, ConsolidationPolicy::MONTHLY_AVERAGE, $month, [$this->lacks($currency, $day->toDateString())], $day->toDateString());
            }

            $sum = $sum->plus($rate);
            $oldest = min($oldest ?? $given, $given);
            $days++;
        }

        return new Rate($sum->dividedBy($days, self::PLACES, RoundingMode::HalfUp), ConsolidationPolicy::MONTHLY_AVERAGE, $month, days: $days, givenOn: $oldest);
    }

    /**
     * Units of the group's currency for one of the company's, on one day.
     *
     * A table says what one unit of the currency it is kept in is worth in each other one. Where that
     * is the company's own the answer stands in it, and otherwise it is the one worth over the other.
     *
     * @return array{0: BigDecimal|null, 1: string|null} the rate, and the day it was given on: of two it rests on, the older
     */
    private function on(int $company, string $currency, string $on): array
    {
        $table = $this->companies[$this->policy->rate_source === ConsolidationPolicy::ONE_COMPANYS_RATES ? (int) $this->policy->rate_company_id : $company] ?? null;

        if ($table === null) {
            return [null, null];
        }

        $base = strtoupper((string) $table->currency_code);
        $day = CarbonImmutable::parse($on);
        $worth = fn (string $of): ?BigDecimal => $this->converter->rateOn($of, $base, $day, (int) $table->id, (int) $table->odoo_connection_id);
        $age = fn (string $of): int => $this->converter->rateAgeOn($of, $base, $day, (int) $table->id, (int) $table->odoo_connection_id) ?? 0;

        $theirs = $worth($currency);
        $ours = $theirs === null ? null : $worth($this->group());

        return $ours === null || $theirs === null ? [null, null] : [
            $ours->dividedBy($theirs, self::PLACES, RoundingMode::HalfUp), $day->subDays(max($age($currency), $age($this->group())))->toDateString(),
        ];
    }

    /** @return array{code: string, with: array<string, scalar|null>} */
    private function lacks(string $currency, string $on): array
    {
        return Reason::of('rate_missing', ['currency' => $currency, 'into' => $this->group(), 'on' => $on]);
    }

    private function keep(int $company, string $currency, Rate $rate): Rate
    {
        $this->used[] = [
            'company_id' => $company, 'from_currency' => $currency, 'to_currency' => $this->group(), 'basis' => $rate->basis, 'period' => $rate->period,
            'rate' => $rate->value === null ? null : (string) $rate->value, 'days' => $rate->days, 'missing_on' => $rate->missingOn, 'given_on' => $rate->givenOn,
        ];

        return $rate;
    }
}
