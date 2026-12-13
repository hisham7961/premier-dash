<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class PickingMapper extends BaseMapper
{
    public function model(): string
    {
        return 'stock.picking';
    }

    public function table(): string
    {
        return 'shipments';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));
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
            'name' => OdooValue::string($record['name'] ?? null, 'PICK-'.$record['id']),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            'picking_type_code' => OdooValue::string($record['picking_type_code'] ?? null),
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'scheduled_date' => OdooValue::dateTime($record['scheduled_date'] ?? null),
            'date_done' => OdooValue::dateTime($record['date_done'] ?? null),
            'origin' => OdooValue::string($record['origin'] ?? null),
            'sale_order_odoo_id' => OdooValue::id($record['sale_id'] ?? null),
            'purchase_order_odoo_id' => OdooValue::id($record['purchase_id'] ?? null),
        ];
    }
}
