<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Models\WorkforceOffice;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Providers charge in US dollars, and the ledger is kept in them. What somebody sets in another currency is turned at
 * the rate the company of the office has for the day, downwards; without a rate there is no amount.
 */
final readonly class InDollars
{
    public const CURRENCY = 'USD';

    public function __construct(private OfficeDay $days) {}

    public function of(WorkforceOffice $office, string $amount, string $currency): ?string
    {
        return $this->turned($office, $amount, strtoupper($currency), self::CURRENCY, RoundingMode::Down);
    }

    /**
     * What dollars come to in the currency of the company, to stand beside them and never in their place.
     *
     * @return array{amount: string, currency: string, rate_on: string}|null
     */
    public function beside(WorkforceOffice $office, string $usd, string $currency): ?array
    {
        $turned = $currency === self::CURRENCY ? null : $this->turned($office, $usd, self::CURRENCY, $currency, RoundingMode::HalfUp);
        $on = $turned === null ? null : $this->rateOn($office, $currency);

        return $turned === null || $on === null ? null : ['amount' => $turned, 'currency' => $currency, 'rate_on' => $on];
    }

    /** The day whose rate was used: the day itself, or the last one before it that has one. */
    public function rateOn(WorkforceOffice $office, string $currency): ?string
    {
        $today = $this->today($office);
        $age = $currency === self::CURRENCY ? null : CurrencyConverter::make()->conversionAgeDays($currency, self::CURRENCY, $today, $this->books($office));

        return $age === null ? null : $today->subDays($age)->toDateString();
    }

    private function turned(WorkforceOffice $office, string $amount, string $from, string $to, RoundingMode $rounding): ?string
    {
        try {
            $money = Money::of($amount, $from);
            $turned = $from === $to ? $money : CurrencyConverter::make()->convertAtOneTable($money, $to, $this->today($office), $this->books($office));

            return $turned->amount->toScale(6, $rounding)->__toString();
        } catch (MissingExchangeRateException) {
            return null;
        }
    }

    private function today(WorkforceOffice $office): CarbonImmutable
    {
        return CarbonImmutable::parse($this->days->now($office)->toDateString());
    }

    /** A group has no table of rates of its own. */
    private function books(WorkforceOffice $office): ?int
    {
        return $office->legal_entity_id === null ? null : WhoseRates::of((int) $office->legal_entity_id);
    }
}
