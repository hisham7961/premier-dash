<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * res.currency.rate.
 *
 * Odoo has shuffled this model's fields between versions — `rate`, `company_rate` and
 * `inverse_company_rate` have all meant subtly different things. We read whichever the
 * connected database actually exposes, in a documented order of preference, and record
 * both directions so a conversion never has to divide by a value it did not verify.
 */
final class CurrencyRateMapper extends BaseMapper
{
    public function model(): string
    {
        return 'res.currency.rate';
    }

    public function table(): string
    {
        return 'currency_rates';
    }

    /**
     * `company_key`, not `company_id`: the column is nullable, and NULL never conflicts with
     * NULL, so keying on it re-inserted the whole shared rate series on every single sync.
     * company_key is a generated column holding COALESCE(company_id, 0), which compares equal
     * for the rows that mean the same thing. It is not written here — the database maintains
     * it — so it appears in the conflict target and nowhere else.
     *
     * `odoo_connection_id` leads, because a rate belongs to the account that published it.
     * Without it a second account's series conflicts with the first's on every shared day,
     * and the sync either restates the first account's history or stops on a unique
     * violation. See the 2026_12_16_230000 migration.
     */
    public function uniqueBy(): array
    {
        return ['odoo_connection_id', 'currency_code', 'company_key', 'rate_date'];
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $code = OdooValue::currencyCode($record['currency_id'] ?? null);
        $date = OdooValue::date($record['name'] ?? null);

        if ($code === null || $date === null) {
            return null;
        }

        $companyOdooId = OdooValue::id($record['company_id'] ?? null);
        $companyId = $resolver->resolve('companies', $companyOdooId);

        // `company_rate` and `inverse_company_rate` are read from the point of view of a
        // company: the row's own, when it names one, and otherwise whichever company the
        // API call happened to run under — for a multi-company read, simply the first of
        // `allowed_company_ids`. A rate whose base currency depends on the order of a list
        // is not a rate, so those two fields are only read when the row says which company
        // they belong to. A row that does not is left to the plain `rate`, which is quoted
        // against the database's own base currency.
        $companyScoped = $companyOdooId !== null;

        $raw = ($companyScoped ? OdooValue::nullableDecimal($record['company_rate'] ?? null) : null)
            ?? OdooValue::nullableDecimal($record['rate'] ?? null)
            ?? (! $companyScoped ? OdooValue::nullableDecimal($record['company_rate'] ?? null) : null);

        if ($raw === null) {
            $inverse = OdooValue::nullableDecimal($record['inverse_company_rate'] ?? null);

            if ($inverse === null) {
                return null;
            }

            try {
                $inverseDecimal = BigDecimal::of($inverse);

                if ($inverseDecimal->isZero() || $inverseDecimal->isNegative()) {
                    return null;
                }

                $raw = (string) BigDecimal::one()->dividedBy($inverseDecimal, 12, RoundingMode::HalfUp);
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            $rate = BigDecimal::of($raw);
        } catch (\Throwable) {
            return null;
        }

        if ($rate->isZero() || $rate->isNegative()) {
            return null;
        }

        // Which currency this rate is quoted against.
        //
        // A row that names a company is quoted against that company's currency. A shared
        // row — Odoo sends those with `company_id` false — was computed against whichever
        // company answered the call, which is `allowed_company_ids[0]`: the sync engine
        // sends those ordered by Odoo id, so it is the lowest-numbered active company of
        // this connection. Naming it beats falling back to a configured constant that
        // happens to be right on this estate and silently wrong on the next.
        $baseCurrency = $companyId !== null
            ? Company::query()->whereKey($companyId)->value('currency_code')
            : Company::query()
                ->where('odoo_connection_id', $connection->id)
                ->where('is_active', true)
                ->orderBy('odoo_id')
                ->value('currency_code');

        $baseCurrency ??= (string) config('premier.default_reporting_currency', 'KWD');

        return [
            'odoo_connection_id' => $connection->id,
            'odoo_id' => (int) $record['id'],
            'currency_code' => $code,
            'company_id' => $companyId,
            'base_currency_code' => $baseCurrency,
            'rate_date' => $date,
            'rate' => (string) $rate->toScale(12, RoundingMode::HalfUp),
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            // Odoo 14 has only `rate`, which is quoted against the currency whose rate is one. That need
            // not be the company's, so what it said is kept and set against the company's own currency
            // once its rates are here as well: `PostSyncPasses::quoteAgainstTheOwnCurrency()`.
            'rate_as_given' => array_key_exists('company_rate', $record)
                ? null
                : (string) $rate->toScale(12, RoundingMode::HalfUp),
            'source' => 'odoo',
            'synced_at' => CarbonImmutable::now(),
            'created_at' => CarbonImmutable::now(),
            'updated_at' => CarbonImmutable::now(),
        ];
    }
}
