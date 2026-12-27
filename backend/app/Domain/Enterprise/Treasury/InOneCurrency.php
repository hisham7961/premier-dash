<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * An amount of a company in another currency, by the rates in its own books. A company without books in Odoo has none
 * here, and its amounts then stay in the currency they are in.
 */
final class InOneCurrency
{
    /** @var array<string, int|null> whose rates count, by company and currency */
    private array $whose = [];

    public function __construct(private readonly CurrencyConverter $converter) {}

    public function ofTheCompany(LegalEntity $company): string
    {
        return FigureNow::currencyOf($company);
    }

    /** @return array{amount: Metric, rate_on: ?string} the day of the rate, none where none was needed */
    public function of(LegalEntity $company, Metric $amount, string $to, string $day): array
    {
        $money = $amount->money();

        if ($money === null || $money->currency === $to) {
            return ['amount' => $amount, 'rate_on' => null];
        }

        $books = EntityBooks::verifiedCompanies($company);
        $whose = $this->whose[$company->id.$to] ??= $books === [] ? null : EntityBooks::ratesOf($books, $to);

        if ($whose === null) {
            return ['amount' => self::noRate(), 'rate_on' => null];
        }

        try {
            $on = CarbonImmutable::parse($day);
            $turned = $this->converter->convertRaw((string) $money->amount, $money->currency, $to, $on, $whose);
            $age = $this->converter->conversionAgeDays($money->currency, $to, $on, $whose);

            return ['amount' => Metric::ok($turned)->asSureAs($amount), 'rate_on' => $age === null ? null : $on->subDays($age)->toDateString()];
        } catch (MissingExchangeRateException) {
            return ['amount' => self::noRate(), 'rate_on' => null];
        }
    }

    private static function noRate(): Metric
    {
        return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
    }
}
