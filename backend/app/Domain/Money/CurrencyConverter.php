<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Models\Company;
use App\Models\CurrencyRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Converts amounts between currencies using the rates mirrored from Odoo.
 *
 * Rules, all of them deliberate:
 *
 *  - Odoo stores a rate as "units of currency X per one unit of the company's base
 *    currency". A conversion between two non-base currencies therefore goes through the
 *    base: X -> base -> Y.
 *  - A company-specific rate is preferred over the company-independent one, because Odoo
 *    allows per-company rate tables and using the wrong one misstates that company's books.
 *  - The rate used is the latest one dated ON OR BEFORE the requested date. Rates are step
 *    functions, not interpolations.
 *  - If no rate exists within the tolerance window, this throws. It NEVER falls back to 1.0.
 *    The caller reports the KPI as unavailable instead of showing a wrong number.
 *  - Identity conversion (X -> X) returns the amount untouched, without touching the
 *    rate table at all.
 *
 * Rates are read one SERIES at a time, not one date at a time. A multi-currency aggregate
 * converts each (currency, day) group at that day's rate, so a year of daily groups used to
 * issue a year of single-row queries: a cold dashboard spent 1,198 of its 1,251 queries
 * looking up one rate each. The whole series for a (currency, base, company) triple is one
 * query, and the date is resolved in memory by binary search — a step function needs the
 * nearest earlier step, which is what a sorted array gives for free. The table holds at most
 * one row per currency per day per company, so a series is small and bounded by calendar
 * time rather than by transaction volume.
 */
final class CurrencyConverter
{
    /** @var array<string, BigDecimal|null> in-request memo, keyed by currency|base|company|date */
    private array $memo = [];

    /**
     * Loaded rate series, keyed by currency|base|company. Each is a list of
     * [date, rate] ordered by date ascending, which is what the binary search needs.
     *
     * @var array<string, list<array{0: string, 1: BigDecimal}>>
     */
    private array $series = [];

    /**
     * Each company's functional currency, remembered for the life of this instance.
     *
     * The shared cache behind it is a Redis round trip, and `convert()` asked for it once per
     * amount. On a figure folded from tens of thousands of per-day subtotals that was the
     * whole cost of the figure: measured at 114 microseconds a conversion against 5 for the
     * decimal arithmetic it was supposedly doing, which made the customer list's default sort
     * take nine seconds on a two-currency, two-company dataset. A company does not change the
     * currency it keeps its books in between two rows of one query.
     *
     * @var array<int, string|null>
     */
    private array $baseCurrencies = [];

    public function __construct(
        private readonly int $toleranceDays = 31,
    ) {}

    public static function make(): self
    {
        return new self((int) config('premier.fx_rate_tolerance_days', 31));
    }

    /**
     * @throws MissingExchangeRateException
     */
    public function convert(
        Money $money,
        string $toCurrency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
    ): Money {
        $toCurrency = strtoupper($toCurrency);

        if ($money->currency === $toCurrency) {
            return $money;
        }

        if ($money->isZero()) {
            // Zero is zero in any currency; no rate lookup required.
            return Money::zero($toCurrency);
        }

        $date = CarbonImmutable::parse($onDate)->startOfDay();
        $base = strtoupper($baseCurrency ?? $this->baseCurrencyFor($companyId) ?? $toCurrency);

        // from -> base
        $inBase = $money->currency === $base
            ? $money->amount
            : $money->amount->dividedBy(
                $this->rate($money->currency, $base, $date, $companyId),
                Money::SCALE + 6,
                RoundingMode::HalfUp,
            );

        // base -> to
        $converted = $toCurrency === $base
            ? $inBase
            : $inBase->multipliedBy($this->rate($toCurrency, $base, $date, $companyId));

        return Money::of($converted->toScale(Money::SCALE, RoundingMode::HalfUp), $toCurrency);
    }

    /**
     * Convenience for the common case: a raw database value plus its currency.
     *
     * @throws MissingExchangeRateException
     */
    public function convertRaw(
        string $amount,
        string $fromCurrency,
        string $toCurrency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
    ): Money {
        return $this->convert(Money::of($amount, $fromCurrency), $toCurrency, $onDate, $companyId);
    }

    /**
     * True when a conversion would succeed. Lets a caller check before building a whole
     * aggregate, so a missing rate becomes a clean "unavailable" rather than an exception
     * halfway through a report.
     */
    public function canConvert(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
    ): bool {
        if (strtoupper($from) === strtoupper($to)) {
            return true;
        }

        try {
            $this->convert(Money::of('1', $from), $to, $onDate, $companyId);

            return true;
        } catch (MissingExchangeRateException) {
            return false;
        }
    }

    /**
     * The rate this converter would use, or null where it would refuse.
     *
     * The public form of the private rule below, and the only way anything else is allowed to
     * learn which rate applies on a day. `RateCalendar` builds the database's rate join out of
     * this method, so the figures a SQL aggregate produces and the figures `convert()` produces
     * cannot disagree about WHICH rate governs — there is one answer to that question and one
     * piece of code that gives it. A second implementation in SQL would be a second rate policy
     * with a shared name.
     */
    public function rateOn(
        string $currency,
        string $base,
        DateTimeInterface $onDate,
        ?int $companyId = null,
    ): ?BigDecimal {
        return $this->resolve(
            strtoupper($currency),
            strtoupper($base),
            $onDate instanceof CarbonImmutable ? $onDate : CarbonImmutable::parse($onDate),
            $companyId,
        );
    }

    /**
     * Rate expressing "how many units of $currency per one unit of $base", on or before
     * $date, preferring a company-specific row.
     *
     * @throws MissingExchangeRateException
     */
    private function rate(string $currency, string $base, CarbonImmutable $date, ?int $companyId): BigDecimal
    {
        $currency = strtoupper($currency);
        $rate = $this->resolve($currency, $base, $date, $companyId);

        if ($rate === null) {
            throw new MissingExchangeRateException($currency, $base, $date->toDateString(), $companyId);
        }

        return $rate;
    }

    /**
     * Which rate governs, and whether there is one at all.
     *
     * Null is the refusal: no rate on or before the date inside the tolerance window, or one
     * that is zero or negative. The caller decides what a refusal means — `rate()` throws,
     * `rateOn()` reports it, and the calendar records it — but only this method decides it.
     */
    private function resolve(string $currency, string $base, CarbonImmutable $date, ?int $companyId): ?BigDecimal
    {
        if ($currency === $base) {
            return BigDecimal::one();
        }

        $key = "{$currency}|{$base}|".($companyId ?? 'any').'|'.$date->toDateString();

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        $rate = $this->lookup($currency, $base, $date, $companyId);

        if ($rate === null || $rate->isZero() || $rate->isNegative()) {
            return $this->memo[$key] = null;
        }

        return $this->memo[$key] = $rate;
    }

    private function lookup(string $currency, string $base, CarbonImmutable $date, ?int $companyId): ?BigDecimal
    {
        $on = $date->toDateString();
        $earliest = $date->subDays($this->toleranceDays)->toDateString();

        // Company-specific first, then the company-independent table. A company that keeps
        // its own rate table must not be converted at another company's rate.
        if ($companyId !== null) {
            $specific = $this->stepAt($this->series($currency, $base, $companyId), $on, $earliest);

            if ($specific !== null) {
                return $specific;
            }
        }

        return $this->stepAt($this->series($currency, $base, null), $on, $earliest);
    }

    /**
     * The rate in force on $on: the latest step dated on or before it, provided that step is
     * not older than the tolerance window. A rate from two years ago is not a rate for today.
     *
     * @param  list<array{0: string, 1: BigDecimal}>  $series
     */
    private function stepAt(array $series, string $on, string $earliest): ?BigDecimal
    {
        $low = 0;
        $high = count($series) - 1;
        $found = null;

        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);

            if ($series[$mid][0] <= $on) {
                $found = $series[$mid];
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $found !== null && $found[0] >= $earliest ? $found[1] : null;
    }

    /**
     * Every rate stored for one (currency, base, company) triple, oldest first.
     *
     * @return list<array{0: string, 1: BigDecimal}>
     */
    private function series(string $currency, string $base, ?int $companyId): array
    {
        $key = "{$currency}|{$base}|".($companyId ?? 'any');

        if (array_key_exists($key, $this->series)) {
            return $this->series[$key];
        }

        $rows = CurrencyRate::query()
            ->where('currency_code', $currency)
            ->where('base_currency_code', $base)
            ->when(
                $companyId === null,
                fn ($q) => $q->whereNull('company_id'),
                fn ($q) => $q->where('company_id', $companyId),
            )
            ->orderBy('rate_date')
            ->orderBy('id')
            ->get(['rate_date', 'rate']);

        $series = [];

        foreach ($rows as $row) {
            $date = $row->rate_date instanceof DateTimeInterface
                ? CarbonImmutable::parse($row->rate_date)->toDateString()
                : (string) $row->rate_date;

            // One row per date, by the table's own unique key. Taking the last of a date
            // keeps the behaviour the single-row query had if that key is ever relaxed.
            $series[$date] = [$date, BigDecimal::of((string) $row->rate)];
        }

        ksort($series);

        return $this->series[$key] = array_values($series);
    }

    private function baseCurrencyFor(?int $companyId): ?string
    {
        if ($companyId === null) {
            return null;
        }

        if (array_key_exists($companyId, $this->baseCurrencies)) {
            return $this->baseCurrencies[$companyId];
        }

        return $this->baseCurrencies[$companyId] = Cache::remember(
            "company_base_currency:{$companyId}",
            now()->addMinutes(30),
            fn () => Company::query()->whereKey($companyId)->value('currency_code'),
        );
    }
}
