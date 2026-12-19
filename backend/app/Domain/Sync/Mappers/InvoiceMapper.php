<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\OdooConnection;

/**
 * account.move, restricted to customer and supplier documents.
 *
 * Pure journal entries (move_type 'entry') go to AccountingEntryMapper instead; the two
 * mappers read the same Odoo model but write different tables, and the sync runner passes
 * each a disjoint domain so no move is written twice.
 */
final class InvoiceMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $companyCurrency = [];

    public function model(): string
    {
        return 'account.move';
    }

    public function table(): string
    {
        return 'invoices';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));
        $resolver->preload('fiscal_positions', $this->idsOf($records, 'fiscal_position_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $moveType = OdooValue::string($record['move_type'] ?? null, 'entry');

        // Not a customer/supplier document — AccountingEntryMapper owns it.
        if (! in_array($moveType, [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES], true)) {
            return null;
        }

        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $accountingDate = OdooValue::date($record['date'] ?? null);
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);

        if ($companyId === null || $accountingDate === null || $currency === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null),
            'move_type' => $moveType,
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'payment_state' => OdooValue::string($record['payment_state'] ?? null),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'commercial_partner_odoo_id' => OdooValue::id($record['commercial_partner_id'] ?? $record['partner_id'] ?? null),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            // Document date drives revenue reporting; accounting date drives the ledger.
            // Both are stored, and every report states which basis it used.
            'invoice_date' => OdooValue::date($record['invoice_date'] ?? null) ?? $accountingDate,
            'date' => $accountingDate,
            'invoice_date_due' => OdooValue::date($record['invoice_date_due'] ?? null),
            'currency_code' => $currency,
            'amount_untaxed' => OdooValue::decimal($record['amount_untaxed'] ?? null),
            'amount_tax' => OdooValue::decimal($record['amount_tax'] ?? null),
            'amount_total' => OdooValue::decimal($record['amount_total'] ?? null),
            'amount_residual' => OdooValue::decimal($record['amount_residual'] ?? null),
            // The *_signed fields are in company currency and already carry Odoo's sign
            // convention: credit notes are negative, which is what makes net revenue
            // subtract them instead of adding them.
            'amount_untaxed_signed' => OdooValue::decimal($record['amount_untaxed_signed'] ?? null),
            'amount_total_signed' => OdooValue::decimal($record['amount_total_signed'] ?? null),
            'amount_residual_signed' => OdooValue::decimal($record['amount_residual_signed'] ?? null),
            'company_currency_code' => $this->currencyFor($companyId),
            'journal_odoo_id' => OdooValue::id($record['journal_id'] ?? null),
            // Why this document was taxed the way it was: an export, another jurisdiction,
            // a registered counterparty. A tax figure without it cannot be explained.
            'fiscal_position_id' => $resolver->resolve('fiscal_positions', OdooValue::id($record['fiscal_position_id'] ?? null)),
            'fiscal_position_odoo_id' => OdooValue::id($record['fiscal_position_id'] ?? null),
            'invoice_origin' => OdooValue::string($record['invoice_origin'] ?? null),
            'ref' => OdooValue::string($record['ref'] ?? null),
            'reversed_entry_odoo_id' => OdooValue::id($record['reversed_entry_id'] ?? null),
            'salesperson_odoo_id' => OdooValue::id($record['invoice_user_id'] ?? null),
            'odoo_create_date' => OdooValue::dateTime($record['create_date'] ?? null),
        ];
    }

    private function currencyFor(int $companyId): string
    {
        return $this->companyCurrency[$companyId] ??= (string) (
            Company::query()->whereKey($companyId)->value('currency_code')
            ?: config('premier.default_reporting_currency', 'KWD')
        );
    }
}
