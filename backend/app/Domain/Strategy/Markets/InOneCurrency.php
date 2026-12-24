<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * Amounts of several places in one currency, so that they can be laid beside each other. The rate is the one of the
 * company's own books, and never one of another account.
 */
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

    /** The company in Odoo whose rates hold for this one, or null where it has none there. */
    public function companyOf(Knowledge $who): ?int
    {
        return $this->books->of($who->company)->companyIds()[0] ?? null;
    }

    /**
     * Whether one table of rates speaks for the company: that of its books where they stand in one account, or the
     * only one there is. With books in two accounts, or none where there are several, nobody can say whose rate holds.
     */
    public function hasRatesOfItsOwn(Knowledge $who): bool
    {
        $accounts = count(array_unique(array_column($this->books->of($who->company)->inOdoo, 'connection_id')));

        return $accounts === 0 ? OdooConnection::query()->count() <= 1 : $accounts === 1;
    }

    /** @return array{amount: string, currency: string, on: string, rate_age_days: int|null}|null null where no rate is known */
    public function put(Knowledge $who, string $amount, string $from, ?string $to, CarbonImmutable $on): ?array
    {
        if ($to === null || ($from !== $to && ! $this->hasRatesOfItsOwn($who))) {
            return null;
        }

        [$converter, $company] = [CurrencyConverter::make(), $this->companyOf($who)];

        try {
            return [
                'amount' => (string) $converter->convertRaw($amount, $from, $to, $on, $company)->amount, 'currency' => $to, 'on' => $on->toDateString(),
                'rate_age_days' => $from === $to ? null : $converter->conversionAgeDays($from, $to, $on, $company),
            ];
        } catch (MissingExchangeRateException) {
            return null;
        }
    }
}
