<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/** What an amount of a service is in the currency of a page, at the rate of its day in the books of its company. Each rate is looked up once. */
final class DayRates
{
    /** @var array<string, ?string> */
    private array $rates = [];

    public function __construct(private readonly InOneCurrency $books) {}

    /** Null where there is no rate. */
    public function turn(LegalEntity $company, string $amount, string $from, string $to, string $day): ?BigDecimal
    {
        $rate = $this->rate($company, $from, $to, $day);

        return $rate === null ? null : BigDecimal::of($amount)->multipliedBy($rate);
    }

    public function rate(LegalEntity $company, string $from, string $to, string $day): ?string
    {
        $asked = "{$company->id} {$from} {$to} {$day}";

        if (! array_key_exists($asked, $this->rates)) {
            $rate = $this->books->rate($company, $from, $to, $day);
            $this->rates[$asked] = $rate === null ? null : (string) $rate;
        }

        return $this->rates[$asked];
    }

    /**
     * @param  list<string>  $currencies
     * @return array<string, ?string>
     */
    public function rates(LegalEntity $company, array $currencies, string $to, string $day): array
    {
        return array_combine($currencies, array_map(fn (string $one): ?string => $this->rate($company, $one, $to, $day), $currencies));
    }
}
