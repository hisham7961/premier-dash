<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class PartnerMapper extends BaseMapper
{
    public function model(): string
    {
        return 'res.partner';
    }

    public function table(): string
    {
        return 'partners';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $name = OdooValue::string($record['name'] ?? null);

        if ($name === null) {
            return null;
        }

        $customerRank = OdooValue::int($record['customer_rank'] ?? null, 0) ?? 0;
        $supplierRank = OdooValue::int($record['supplier_rank'] ?? null, 0) ?? 0;

        return [
            ...$this->envelope($record, $connection),
            // NULL company_id means the contact is shared across companies in Odoo.
            // Its transactions stay company-scoped regardless.
            'company_id' => $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null)),
            'commercial_partner_odoo_id' => OdooValue::id($record['commercial_partner_id'] ?? null) ?? (int) $record['id'],
            'parent_odoo_id' => OdooValue::id($record['parent_id'] ?? null),
            'name' => $name,
            'display_name' => OdooValue::string($record['display_name'] ?? null, $name),
            'is_company' => OdooValue::bool($record['is_company'] ?? false),
            'is_customer' => $customerRank > 0,
            'is_supplier' => $supplierRank > 0,
            'customer_rank' => $customerRank,
            'supplier_rank' => $supplierRank,
            'email' => OdooValue::string($record['email'] ?? null),
            'phone' => OdooValue::string($record['phone'] ?? null),
            'mobile' => OdooValue::string($record['mobile'] ?? null),
            'vat' => OdooValue::string($record['vat'] ?? null),
            'street' => OdooValue::string($record['street'] ?? null),
            'street2' => OdooValue::string($record['street2'] ?? null),
            'city' => OdooValue::string($record['city'] ?? null),
            'state_name' => OdooValue::label($record['state_id'] ?? null),
            'zip' => OdooValue::string($record['zip'] ?? null),
            'country_code' => OdooValue::countryCode($record['country_id'] ?? null),
            'country_name' => OdooValue::label($record['country_id'] ?? null),
            'lang' => OdooValue::string($record['lang'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
            'odoo_create_date' => OdooValue::dateTime($record['create_date'] ?? null),
        ];
    }
}
