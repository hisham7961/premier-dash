<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** An amount of a company in another currency, by the rate of a day out of its own books. Without a rate there is none. */
final class Rates
{
    /** @var array<string, int|null> */
    private array $whose = [];

    /** @var array<int, string> */
    private array $own = [];

    /** @var array<string, ?Money> */
    private array $known = [];

    public function __construct(private readonly CurrencyConverter $converter) {}

    public function ownOf(int $company): string
    {
        return $this->own[$company] ??= (static function () use ($company): string {
            $entity = LegalEntity::query()->findOrFail($company);

            return EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity)) ?? trim((string) ($entity->functional_currency ?? config('premier.default_reporting_currency', 'KWD')));
        })();
    }

    public function turned(int $company, ?string $amount, ?string $from, string $to, string $day): ?Money
    {
        $from = $from === null ? null : trim($from);

        if ($amount === null || $from === null || $from === '') {
            return null;
        }

        if ($from === $to) {
            return Money::of($amount, $to);
        }

        $key = implode('|', [$company, $amount, $from, $to, $day]);

        return array_key_exists($key, $this->known) ? $this->known[$key] : $this->known[$key] = $this->byTheBooks($company, $amount, $from, $to, $day);
    }

    private function byTheBooks(int $company, string $amount, string $from, string $to, string $day): ?Money
    {
        $whose = array_key_exists($company.$to, $this->whose) ? $this->whose[$company.$to] : $this->whose[$company.$to] = (static function () use ($company, $to): ?int {
            $books = EntityBooks::verifiedCompanies(LegalEntity::query()->findOrFail($company));

            return $books === [] ? null : EntityBooks::ratesOf($books, $to);
        })();

        if ($whose === null) {
            return null;
        }

        try {
            return $this->converter->convertRaw($amount, $from, $to, CarbonImmutable::parse($day), $whose);
        } catch (MissingExchangeRateException) {
            return null;
        }
    }
}
