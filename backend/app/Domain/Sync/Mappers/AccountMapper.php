<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\AccountKind;
use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * account.account.
 *
 * `internal_group` is what every profit and loss figure depends on, and `account_type` is what a
 * statement places the account by. Which of them a release has, and what an older one says instead, is
 * read in {@see AccountKind}. An account whose kind Odoo has not told stays without one.
 */
final class AccountMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.account';
    }

    public function table(): string
    {
        return 'accounting_accounts';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));

        // Odoo 19 can expose a multi-company `company_ids` list instead of a single
        // company_id. Fall back to the first entry we can resolve.
        if ($companyId === null && is_array($record['company_ids'] ?? null)) {
            foreach ($record['company_ids'] as $candidate) {
                $companyId = $resolver->resolve('companies', OdooValue::id($candidate));

                if ($companyId !== null) {
                    break;
                }
            }
        }

        if ($companyId === null) {
            return null;
        }

        $kind = AccountKind::of($record);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'code' => OdooValue::string($record['code'] ?? null, (string) $record['id']),
            'name' => OdooValue::string($record['name'] ?? null, 'Account '.$record['id']),
            'account_type' => $kind,
            'internal_group' => AccountKind::groupOf($record, $kind),
            'reconcile' => OdooValue::bool($record['reconcile'] ?? false),
            // 19.0 replaced `deprecated` with `active`; an archived account is a deprecated one.
            'deprecated' => array_key_exists('deprecated', $record)
                ? OdooValue::bool($record['deprecated'])
                : (array_key_exists('active', $record) ? ! OdooValue::bool($record['active'], true) : false),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
        ];
    }
}
