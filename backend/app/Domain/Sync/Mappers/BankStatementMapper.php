<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * account.bank.statement: its journal, its day and its balances.
 *
 * Odoo works out both the journal and the day from the lines, so a statement without any has neither.
 * It is copied all the same, because a statement nobody filled in is not a statement that is missing.
 */
final class BankStatementMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.bank.statement';
    }

    public function table(): string
    {
        return 'bank_statements';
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
            'journal_odoo_id' => OdooValue::id($record['journal_id'] ?? null),
            'date' => OdooValue::date($record['date'] ?? null),
            'order_key' => OdooValue::string($record['first_line_index'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
            'opening_balance' => OdooValue::decimal($record['balance_start'] ?? null),
            'stated_balance' => OdooValue::decimal($record['balance_end_real'] ?? null),
            'computed_balance' => OdooValue::nullableDecimal($record['balance_end'] ?? null),
        ];
    }
}
