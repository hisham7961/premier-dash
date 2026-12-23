<?php

declare(strict_types=1);

namespace App\Domain\Money;

use DateTimeInterface;

/**
 * Exchange rates of one origin, and what an amount comes to at them.
 *
 * The books have theirs, mirrored out of Odoo. An authority may ask for the ones it publishes itself.
 * A figure is made with one of the two and never with both, and a rate one of them has not got is
 * missing: it is not looked for in the other.
 */
interface ExchangeRates
{
    /** @throws MissingExchangeRateException */
    public function convertRaw(
        string $amount,
        string $fromCurrency,
        string $toCurrency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?int $connectionId = null,
    ): Money;

    /** How many days old the oldest rate used is on that date, or null where a rate is missing. */
    public function conversionAgeDays(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
        ?int $connectionId = null,
    ): ?int;

    /**
     * The published rates a conversion of this pair on this date uses, in the order it uses them.
     *
     * A rate is so many of `currency` for so many of `per`: `units` of them where that is not one. The
     * amount is divided by it or multiplied by it, and the other way about by the units. Null where a
     * rate is missing, and empty where nothing has to be converted.
     *
     * @return list<array{does: string, currency: string, per: string, rate: string, published_on: string, units?: string, list_id?: int, source_id?: int}>|null
     */
    public function legs(
        string $from,
        string $to,
        DateTimeInterface $onDate,
        ?int $companyId = null,
        ?string $baseCurrency = null,
        ?int $connectionId = null,
    ): ?array;

    /**
     * What to say after a rate that is missing, where it is not a rate of the books. Null for those.
     *
     * @return array{en: string, ar: string}|null
     */
    public function whereTheyAreFrom(): ?array;
}
