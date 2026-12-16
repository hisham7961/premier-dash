<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * product.product.
 *
 * standard_price is company-dependent in Odoo. The sync reads it inside the correct company
 * context (see Json2OdooProvider::context), so the cost stored here is that company's cost,
 * not an arbitrary one. It is still the CURRENT cost — never presented as the historical
 * cost of a past sale without being labelled an estimate.
 */
final class ProductMapper extends BaseMapper
{
    public function model(): string
    {
        return 'product.product';
    }

    public function table(): string
    {
        return 'products';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('units_of_measure', $this->idsOf($records, 'uom_id'));
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $name = OdooValue::string($record['name'] ?? null);

        if ($name === null) {
            return null;
        }

        $type = OdooValue::string($record['type'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'template_odoo_id' => OdooValue::id($record['product_tmpl_id'] ?? null),
            'company_id' => $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null)),
            'name' => $name,
            'default_code' => OdooValue::string($record['default_code'] ?? null),
            'barcode' => OdooValue::string($record['barcode'] ?? null),
            'category_odoo_id' => OdooValue::id($record['categ_id'] ?? null),
            'product_type' => $type,
            // Odoo 19 split the old 'product' type into type + is_storable.
            'is_storable' => OdooValue::bool($record['is_storable'] ?? null, $type === 'product'),
            // The product's default unit, as a label for display and as a reference for the
            // inventory metrics: Odoo holds stock quants in this unit, so it is the line unit
            // for a quant in the way `sale.order.line.product_uom_id` is for an order line.
            'uom_name' => OdooValue::label($record['uom_id'] ?? null),
            'uom_id' => $resolver->resolve('units_of_measure', OdooValue::id($record['uom_id'] ?? null)),
            'uom_odoo_id' => OdooValue::id($record['uom_id'] ?? null),
            'list_price' => OdooValue::decimal($record['lst_price'] ?? $record['list_price'] ?? null),
            'standard_price' => OdooValue::nullableDecimal($record['standard_price'] ?? null),
            'currency_code' => OdooValue::currencyCode($record['currency_id'] ?? null),
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
