<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class WarehouseMapper extends BaseMapper
{
    public function model(): string
    {
        return 'stock.warehouse';
    }

    public function table(): string
    {
        return 'warehouses';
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
            'name' => OdooValue::string($record['name'] ?? null, 'Warehouse '.$record['id']),
            'code' => OdooValue::string($record['code'] ?? null),
            'view_location_odoo_id' => OdooValue::id($record['view_location_id'] ?? null),
            'lot_stock_odoo_id' => OdooValue::id($record['lot_stock_id'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
