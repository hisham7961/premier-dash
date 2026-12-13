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
     */
    public function uniqueBy(): array
    {
        return ['currency_code', 'company_key', 'rate_date'];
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

        // Preference order: company_rate (19's explicit field), then rate, then the
        // inverse. Anything zero or negative is unusable and the row is skipped rather
        // than stored as a rate that would silently corrupt every conversion using it.
        $raw = OdooValue::nullableDecimal($record['company_rate'] ?? null)
            ?? OdooValue::nullableDecimal($record['rate'] ?? null);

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

        $baseCurrency = $companyId !== null
            ? Company::query()->whereKey($companyId)->value('currency_code')
            : null;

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
            'source' => 'odoo',
            'synced_at' => CarbonImmutable::now(),
            'created_at' => CarbonImmutable::now(),
            'updated_at' => CarbonImmutable::now(),
        ];
    }
}
