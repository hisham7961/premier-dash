<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use Carbon\CarbonImmutable;

/** Amounts of several places in one currency, so that they can be laid beside each other. */
final readonly class InOneCurrency
{
    public function __construct(private BooksOfACompany $books) {}

    /** The currency of its books, or the one its profile names. */
    public function of(Knowledge $who): ?string
    {
        $said = null;

        foreach ($who->identity() as $one) {
            $said ??= str_ends_with($one->key, 'currency') && is_string($one->value) && preg_match('/^[A-Z]{3}$/', $one->value) === 1 ? $one->value : null;
        }

        return $this->books->of($who->company)->currency ?? $said;
    }

    /** @return array{amount: string, currency: string, on: string, rate_age_days: int|null}|null null where no rate is known */
    public function put(string $amount, string $from, ?string $to, CarbonImmutable $on): ?array
    {
        if ($to === null) {
            return null;
        }

        $converter = CurrencyConverter::make();

        try {
            return [
                'amount' => (string) $converter->convertRaw($amount, $from, $to, $on)->amount, 'currency' => $to, 'on' => $on->toDateString(),
                'rate_age_days' => $from === $to ? null : $converter->conversionAgeDays($from, $to, $on),
            ];
        } catch (MissingExchangeRateException) {
            return null;
        }
    }
}
