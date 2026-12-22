<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * account.bank.statement.line: the day, the amount, and what is left to match.
 *
 * Whoever paid is not here and must not be added without a decision on who may read it: neither the
 * partner, nor the name or account number the bank sent, nor the words on the line.
 */
final class BankStatementLineMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.bank.statement.line';
    }

    public function table(): string
    {
        return 'bank_statement_lines';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $date = OdooValue::date($record['date'] ?? null);

        if ($companyId === null || $date === null) {
            return null;
        }

        // Odoo answers nought for the amount in the other currency where there is no other currency.
        $foreign = OdooValue::currencyCode($record['foreign_currency_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'journal_odoo_id' => OdooValue::id($record['journal_id'] ?? null),
            'statement_odoo_id' => OdooValue::id($record['statement_id'] ?? null),
            'entry_odoo_id' => OdooValue::id($record['move_id'] ?? null),
            'date' => $date,
            'order_key' => OdooValue::string($record['internal_index'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
            'amount' => OdooValue::decimal($record['amount'] ?? null),
            'foreign_currency_code' => $foreign,
            'amount_currency' => $foreign === null ? null : OdooValue::nullableDecimal($record['amount_currency'] ?? null),
            'is_reconciled' => OdooValue::bool($record['is_reconciled'] ?? null),
            'amount_residual' => OdooValue::nullableDecimal($record['amount_residual'] ?? null),
        ];
    }
}
