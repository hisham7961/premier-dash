<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Invoice;
use App\Models\OdooConnection;

/**
 * account.move of move_type 'entry' — journal entries that are not customer or supplier
 * documents (cost of goods sold postings, payroll, accruals, transfers).
 */
final class AccountingEntryMapper extends BaseMapper
{
    public function model(): string
    {
        return 'account.move';
    }

    public function table(): string
    {
        return 'accounting_entries';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $moveType = OdooValue::string($record['move_type'] ?? null, 'entry');

        // InvoiceMapper owns the document types.
        if (in_array($moveType, [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES], true)) {
            return null;
        }

        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $date = OdooValue::date($record['date'] ?? null);

        if ($companyId === null || $date === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null),
            'ref' => OdooValue::string($record['ref'] ?? null),
            'date' => $date,
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'move_type' => $moveType,
            'journal_odoo_id' => OdooValue::id($record['journal_id'] ?? null),
            'amount_total_signed' => OdooValue::decimal($record['amount_total_signed'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
        ];
    }
}
