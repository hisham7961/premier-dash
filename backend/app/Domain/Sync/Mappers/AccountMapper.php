<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * account.account.
 *
 * internal_group is what every P&L figure depends on. Odoo 19 does not always expose it as
 * a stored field, so it is derived from account_type when absent — using Odoo's own
 * account_type -> group mapping, not a guess.
 */
final class AccountMapper extends BaseMapper
{
    /** Odoo's own account_type prefixes, mapped to the group they belong to. */
    private const GROUP_BY_TYPE = [
        'asset_receivable' => 'asset',
        'asset_cash' => 'asset',
        'asset_current' => 'asset',
        'asset_non_current' => 'asset',
        'asset_prepayments' => 'asset',
        'asset_fixed' => 'asset',
        'liability_payable' => 'liability',
        'liability_credit_card' => 'liability',
        'liability_current' => 'liability',
        'liability_non_current' => 'liability',
        'equity' => 'equity',
        'equity_unaffected' => 'equity',
        'income' => 'income',
        'income_other' => 'income',
        'expense' => 'expense',
        'expense_depreciation' => 'expense',
        'expense_direct_cost' => 'expense',
        'off_balance' => 'off_balance',
    ];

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

        $accountType = OdooValue::string($record['account_type'] ?? null, 'asset_current');

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'code' => OdooValue::string($record['code'] ?? null, (string) $record['id']),
            'name' => OdooValue::string($record['name'] ?? null, 'Account '.$record['id']),
            'account_type' => $accountType,
            'internal_group' => OdooValue::string($record['internal_group'] ?? null)
                ?? (self::GROUP_BY_TYPE[$accountType] ?? null),
            'reconcile' => OdooValue::bool($record['reconcile'] ?? false),
            // 19.0 replaced `deprecated` with `active`; an archived account is a deprecated one.
            'deprecated' => array_key_exists('deprecated', $record)
                ? OdooValue::bool($record['deprecated'])
                : (array_key_exists('active', $record) ? ! OdooValue::bool($record['active'], true) : false),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
        ];
    }
}
