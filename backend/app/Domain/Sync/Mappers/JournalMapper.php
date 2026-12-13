<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class JournalMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.journal';
    }

    public function table(): string
    {
        return 'journals';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        if ($companyId === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'Journal '.$record['id']),
            'code' => OdooValue::string($record['code'] ?? null),
            // bank | cash identify the liquidity journals whose balances the dashboard
            // reports as "recorded in Odoo".
            'type' => OdooValue::string($record['type'] ?? null, 'general'),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
            'default_account_odoo_id' => OdooValue::id($record['default_account_id'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
