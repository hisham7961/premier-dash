<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * stock.location.
 *
 * `is_leaf` is set to true here and corrected in a second pass once the whole tree is
 * mirrored (see SyncRunner::recomputeLocationTree). Summing a parent 'view' location
 * together with the internal locations beneath it double counts all of their stock, so
 * leaf detection is not optional bookkeeping — it is what makes the inventory total right.
 */
final class LocationMapper extends BaseMapper
{
    public function model(): string
    {
        return 'stock.location';
    }

    public function table(): string
    {
        return 'inventory_locations';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('warehouses', $this->idsOf($records, 'warehouse_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $name = OdooValue::string($record['name'] ?? null);

        if ($name === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null)),
            'name' => $name,
            'complete_name' => OdooValue::string($record['complete_name'] ?? null, $name),
            // internal | view | supplier | customer | inventory | production | transit
            'usage' => OdooValue::string($record['usage'] ?? null, 'internal'),
            'parent_odoo_id' => OdooValue::id($record['location_id'] ?? null),
            'warehouse_id' => $resolver->resolve('warehouses', OdooValue::id($record['warehouse_id'] ?? null)),
            'is_leaf' => true,
            'depth' => 0,
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
