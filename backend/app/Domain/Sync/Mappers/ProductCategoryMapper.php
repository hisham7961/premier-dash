<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class ProductCategoryMapper extends BaseMapper
{
    public function model(): string
    {
        return 'product.category';
    }

    public function table(): string
    {
        return 'product_categories';
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $name = OdooValue::string($record['name'] ?? null);

        if ($name === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'name' => $name,
            'complete_name' => OdooValue::string($record['complete_name'] ?? null, $name),
            'parent_odoo_id' => OdooValue::id($record['parent_id'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
