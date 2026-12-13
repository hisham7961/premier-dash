<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * account.partial.reconcile.
 *
 * max_date is the field that makes historical ageing correct: it says WHEN a settlement
 * took effect, so "what was outstanding on 31 March" reflects that date rather than today.
 */
final class ReconciliationMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.partial.reconcile';
    }

    public function table(): string
    {
        return 'accounting_reconciliations';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $debit = OdooValue::id($record['debit_move_id'] ?? null);
        $credit = OdooValue::id($record['credit_move_id'] ?? null);

        if ($companyId === null || $debit === null || $credit === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'debit_move_line_odoo_id' => $debit,
            'credit_move_line_odoo_id' => $credit,
            'amount' => OdooValue::decimal($record['amount'] ?? null),
            'debit_amount_currency' => OdooValue::nullableDecimal($record['debit_amount_currency'] ?? null),
            'credit_amount_currency' => OdooValue::nullableDecimal($record['credit_amount_currency'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['credit_currency_id'] ?? null),
            'max_date' => OdooValue::date($record['max_date'] ?? null) ?? now()->toDateString(),
            'full_reconcile_odoo_id' => OdooValue::id($record['full_reconcile_id'] ?? null),
        ];
    }
}
