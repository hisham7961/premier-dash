<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

final class LotMapper extends BaseMapper
{
    public function model(): string
    {
        return 'stock.lot';
    }

    public function table(): string
    {
        return 'inventory_lots';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('products', $this->idsOf($records, 'product_id'));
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
            'product_id' => $resolver->resolve('products', OdooValue::id($record['product_id'] ?? null)),
            'product_odoo_id' => OdooValue::id($record['product_id'] ?? null),
            // Expiry tracking exists only when the Odoo database enables it; null here
            // disables the expiry widgets rather than showing a fabricated date.
            'expiration_date' => OdooValue::date($record['expiration_date'] ?? null),
            'removal_date' => OdooValue::date($record['removal_date'] ?? null),
            'product_qty' => OdooValue::decimal($record['product_qty'] ?? null),
        ];
    }
}
