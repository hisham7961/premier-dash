<?php

declare(strict_types=1);

namespace App\Domain\Money;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Every amount at the rate of one day, whatever its own day is, where a law says which day that is. */
final readonly class AtOneDay implements ExchangeRates
{
    public function __construct(private ExchangeRates $rates, private CarbonImmutable $day) {}

    public function convertRaw(string $amount, string $fromCurrency, string $toCurrency, DateTimeInterface $onDate, ?int $companyId = null, ?int $connectionId = null): Money
    {
        return $this->rates->convertRaw($amount, $fromCurrency, $toCurrency, $this->day, $companyId, $connectionId);
    }

    public function conversionAgeDays(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): ?int
    {
        return $this->rates->conversionAgeDays($from, $to, $this->day, $companyId, $baseCurrency, $connectionId);
    }

    public function legs(string $from, string $to, DateTimeInterface $onDate, ?int $companyId = null, ?string $baseCurrency = null, ?int $connectionId = null): ?array
    {
        return $this->rates->legs($from, $to, $this->day, $companyId, $baseCurrency, $connectionId);
    }

    public function whereTheyAreFrom(): ?array
    {
        return $this->rates->whereTheyAreFrom();
    }
}
