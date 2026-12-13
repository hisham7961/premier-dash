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
 */
final class CurrencyConverter
{
    /** @var array<string, BigDecimal|null> in-request memo, keyed by currency|company|date */
    private array $memo = [];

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
     * Rate expressing "how many units of $currency per one unit of $base", on or before
     * $date, preferring a company-specific row.
     *
     * @throws MissingExchangeRateException
     */
    private function rate(string $currency, string $base, CarbonImmutable $date, ?int $companyId): BigDecimal
    {
        $currency = strtoupper($currency);

        if ($currency === $base) {
            return BigDecimal::one();
        }

        $key = "{$currency}|{$base}|".($companyId ?? 'any').'|'.$date->toDateString();

        if (array_key_exists($key, $this->memo)) {
            $cached = $this->memo[$key];

            if ($cached === null) {
                throw new MissingExchangeRateException($currency, $base, $date->toDateString(), $companyId);
            }

            return $cached;
        }

        $row = $this->lookup($currency, $base, $date, $companyId);

        if ($row === null) {
            $this->memo[$key] = null;

            throw new MissingExchangeRateException($currency, $base, $date->toDateString(), $companyId);
        }

        $rate = BigDecimal::of((string) $row->rate);

        if ($rate->isZero() || $rate->isNegative()) {
            $this->memo[$key] = null;

            throw new MissingExchangeRateException($currency, $base, $date->toDateString(), $companyId);
        }

        $this->memo[$key] = $rate;

        return $rate;
    }

    private function lookup(string $currency, string $base, CarbonImmutable $date, ?int $companyId): ?CurrencyRate
    {
        $earliest = $date->subDays($this->toleranceDays)->toDateString();

        $query = fn (?int $company) => CurrencyRate::query()
            ->where('currency_code', $currency)
            ->where('base_currency_code', $base)
            ->when(
                $company === null,
                fn ($q) => $q->whereNull('company_id'),
                fn ($q) => $q->where('company_id', $company),
            )
            ->whereDate('rate_date', '<=', $date->toDateString())
            ->whereDate('rate_date', '>=', $earliest)
            ->orderByDesc('rate_date')
            ->first();

        // Company-specific first, then the company-independent table.
        if ($companyId !== null) {
            $specific = $query($companyId);

            if ($specific !== null) {
                return $specific;
            }
        }

        return $query(null);
    }

    private function baseCurrencyFor(?int $companyId): ?string
    {
        if ($companyId === null) {
            return null;
        }

        return Cache::remember(
            "company_base_currency:{$companyId}",
            now()->addMinutes(30),
            fn () => Company::query()->whereKey($companyId)->value('currency_code'),
        );
    }
}
