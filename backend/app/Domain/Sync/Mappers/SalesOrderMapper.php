<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;

final class SalesOrderMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $companyCurrency = [];

    public function model(): string
    {
        return 'sale.order';
    }

    public function table(): string
    {
        return 'sales_orders';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $dateOrder = OdooValue::dateTime($record['date_order'] ?? null);
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);

        // A transaction without a company, a date or a currency cannot be placed on any
        // report. Skipping it is reported as a mapping error, not hidden.
        if ($companyId === null || $dateOrder === null || $currency === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'SO-'.$record['id']),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'commercial_partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            'date_order' => $dateOrder,
            'commitment_date' => OdooValue::dateTime($record['commitment_date'] ?? null),
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'invoice_status' => OdooValue::string($record['invoice_status'] ?? null),
            'delivery_status' => OdooValue::string($record['delivery_status'] ?? null),
            'currency_code' => $currency,
            'amount_untaxed' => OdooValue::decimal($record['amount_untaxed'] ?? null),
            'amount_tax' => OdooValue::decimal($record['amount_tax'] ?? null),
            'amount_total' => OdooValue::decimal($record['amount_total'] ?? null),
            'company_currency_code' => $this->currencyFor($companyId),
            'salesperson_odoo_id' => OdooValue::id($record['user_id'] ?? null),
            'salesperson_name' => OdooValue::label($record['user_id'] ?? null),
            'team_odoo_id' => OdooValue::id($record['team_id'] ?? null),
            'team_name' => OdooValue::label($record['team_id'] ?? null),
            'client_order_ref' => OdooValue::string($record['client_order_ref'] ?? null),
            'note' => OdooValue::string($record['note'] ?? null),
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
