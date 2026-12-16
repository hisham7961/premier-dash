<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * uom.uom -> units_of_measure.
 *
 * The category is read from the many2one's own label pair, so `uom.category` does not need a
 * sync step of its own: a unit is only ever compared with units in the same category, and the
 * category's name is wanted for a message, not for a join.
 *
 * `factor` and `factor_inv` are what make a conversion possible and are copied exactly, both of
 * them, because Odoo holds one of the pair exactly and computes the other. A record that arrives
 * without either is still mirrored — the engine needs to know the unit exists and that it cannot
 * convert it, which is a different thing from not having heard of it.
 */
final class UomMapper extends BaseMapper
{
    public function model(): string
    {
        return 'uom.uom';
    }

    public function table(): string
    {
        return 'units_of_measure';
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
            'category_odoo_id' => OdooValue::id($record['category_id'] ?? null),
            'category_name' => OdooValue::label($record['category_id'] ?? null),
            'factor' => OdooValue::nullableDecimal($record['factor'] ?? null),
            'factor_inv' => OdooValue::nullableDecimal($record['factor_inv'] ?? null),
            'rounding' => OdooValue::nullableDecimal($record['rounding'] ?? null),
            'uom_type' => OdooValue::string($record['uom_type'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
