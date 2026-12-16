<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * uom.uom -> units_of_measure, for both of Odoo's unit schemes.
 *
 * Up to 18.0 a unit belongs to a `uom.category`; `factor` is "reference units per this unit
 * inverted" (a dozen has factor 1/12) and `factor_inv` its inverse (12). Two units convert
 * only inside one category.
 *
 * 19.0 removed the category, `factor_inv` and `uom_type`. A unit is defined against another
 * unit (`relative_uom_id`, `relative_factor`), the definitions form a tree (`parent_path`,
 * e.g. "1/14/"), and `factor` is now computed as the unit's size in the tree's ROOT unit:
 * `factor = relative_factor * relative_uom_id.factor`. Odoo converts with
 * `qty * from.factor / to.factor` (uom_uom.py, `_compute_quantity`), so two units convert
 * only if they share a root (`_has_common_reference`).
 *
 * The 19.0 `factor` is therefore exactly the old `factor_inv` — the number of reference units
 * in one of this unit — and is stored there, where the analytics engine already multiplies by
 * it. Storing it in `factor` would invert every converted quantity. The legacy `factor` column
 * stays null for a 19.0 unit rather than holding a derived, rounded reciprocal.
 *
 * `unit_group` names the set of units that convert into each other — `category:<id>` or
 * `reference:<root id>` — so nothing downstream needs to know which scheme produced a row.
 * A 19.0 unit whose tree cannot be placed (no `parent_path`, and a parent of its own) gets no
 * group, and so is never converted.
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

        $base = [
            ...$this->envelope($record, $connection),
            'name' => $name,
            'rounding' => OdooValue::nullableDecimal($record['rounding'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];

        if (self::isTreeScheme($record)) {
            $root = self::rootOf($record);
            $absolute = OdooValue::nullableDecimal($record['factor'] ?? null);

            return [
                ...$base,
                'category_odoo_id' => null,
                'category_name' => null,
                'unit_group' => $root !== null ? 'reference:'.$root : null,
                'relative_uom_odoo_id' => OdooValue::id($record['relative_uom_id'] ?? null),
                'relative_factor' => OdooValue::nullableDecimal($record['relative_factor'] ?? null),
                'reference_uom_odoo_id' => $root,
                'absolute_factor' => $absolute,
                // Reference units per one of this unit: the 19.0 `factor`, as Odoo computed it.
                // PostSyncPasses rescales it if the root itself is not of size one.
                'factor_inv' => $absolute !== null && (float) $absolute > 0.0 ? $absolute : null,
                'factor' => null,
                'uom_type' => OdooValue::id($record['relative_uom_id'] ?? null) === null ? 'reference' : null,
            ];
        }

        $category = OdooValue::id($record['category_id'] ?? null);

        return [
            ...$base,
            'category_odoo_id' => $category,
            'category_name' => OdooValue::label($record['category_id'] ?? null),
            'unit_group' => $category !== null ? 'category:'.$category : null,
            'relative_uom_odoo_id' => null,
            'relative_factor' => null,
            'reference_uom_odoo_id' => null,
            'absolute_factor' => null,
            'factor' => OdooValue::nullableDecimal($record['factor'] ?? null),
            'factor_inv' => OdooValue::nullableDecimal($record['factor_inv'] ?? null),
            'uom_type' => OdooValue::string($record['uom_type'] ?? null),
        ];
    }

    /**
     * A record from 19.0 or later: it carries the tree fields and none of the category ones.
     *
     * @param  array<string, mixed>  $record
     */
    public static function isTreeScheme(array $record): bool
    {
        return ! array_key_exists('category_id', $record)
            && (array_key_exists('relative_uom_id', $record) || array_key_exists('relative_factor', $record) || array_key_exists('parent_path', $record));
    }

    /**
     * The root unit of a 19.0 unit's tree: the first id of `parent_path`, or the unit itself
     * when it is defined against nothing.
     *
     * @param  array<string, mixed>  $record
     */
    public static function rootOf(array $record): ?int
    {
        $path = $record['parent_path'] ?? null;

        if (is_string($path) && preg_match('/^(\d+)\//', $path, $m) === 1) {
            return (int) $m[1];
        }

        if (OdooValue::id($record['relative_uom_id'] ?? null) === null) {
            return (int) $record['id'];
        }

        return null;
    }
}
