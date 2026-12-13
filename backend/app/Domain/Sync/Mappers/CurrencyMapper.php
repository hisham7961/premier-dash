<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * res.currency. Keyed on the ISO code rather than the Odoo id, because the code is what
 * every transaction row carries and what the reporting currency is expressed in.
 */
final class CurrencyMapper extends BaseMapper
{
    public function model(): string
    {
        return 'res.currency';
    }

    public function table(): string
    {
        return 'currencies';
    }

    public function uniqueBy(): array
    {
        return ['code'];
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $code = strtoupper(trim((string) OdooValue::string($record['name'] ?? null, '')));

        if (strlen($code) !== 3) {
            return null;
        }

        return [
            'code' => $code,
            'odoo_id' => (int) $record['id'],
            'name' => OdooValue::string($record['full_name'] ?? $record['name'] ?? null, $code),
            'symbol' => OdooValue::string($record['symbol'] ?? null),
            // decimal_places is what makes KWD print three decimals instead of two.
            'decimal_places' => OdooValue::int($record['decimal_places'] ?? null,
                (int) (config('premier.currency_decimals')[$code] ?? config('premier.default_currency_decimals', 2))),
            'rounding' => OdooValue::decimal($record['rounding'] ?? null, '0.01'),
            'position' => OdooValue::string($record['position'] ?? null, 'before'),
            'is_active' => OdooValue::bool($record['active'] ?? true, true),
            'synced_at' => CarbonImmutable::now(),
            'created_at' => CarbonImmutable::now(),
            'updated_at' => CarbonImmutable::now(),
        ];
    }
}
