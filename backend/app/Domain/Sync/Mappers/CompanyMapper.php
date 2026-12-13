<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class CompanyMapper extends BaseMapper
{
    public function model(): string
    {
        return 'res.company';
    }

    public function table(): string
    {
        return 'companies';
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);

        if ($currency === null) {
            // A company without a readable base currency cannot be reported on at all;
            // skipping is safer than inventing one.
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'name' => OdooValue::string($record['name'] ?? null, 'Unnamed company'),
            'legal_name' => OdooValue::string($record['name'] ?? null),
            'country_code' => OdooValue::countryCode($record['country_id'] ?? null),
            'currency_code' => $currency,
            'parent_odoo_id' => OdooValue::id($record['parent_id'] ?? null),
            'vat' => OdooValue::string($record['vat'] ?? null),
            'email' => OdooValue::string($record['email'] ?? null),
            'phone' => OdooValue::string($record['phone'] ?? null),
            'is_active' => OdooValue::bool($record['active'] ?? true, true),
            'sequence' => OdooValue::int($record['sequence'] ?? null, 0),
        ];
    }
}
