<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

abstract class BaseMapper implements Mapper
{
    public function uniqueBy(): array
    {
        return ['odoo_connection_id', 'odoo_id'];
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        // Most mappers override this; master-data mappers need nothing.
    }

    /**
     * The identity and bookkeeping columns every mirrored row carries.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function envelope(array $record, OdooConnection $connection): array
    {
        return [
            'odoo_connection_id' => $connection->id,
            'odoo_id' => (int) $record['id'],
            'odoo_write_date' => OdooValue::dateTime($record['write_date'] ?? null),
            'synced_at' => CarbonImmutable::now(),
            'updated_at' => CarbonImmutable::now(),
            'created_at' => CarbonImmutable::now(),
        ];
    }

    /**
     * Collect one many2one field's ids across a page, for batch preloading.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<int>
     */
    protected function idsOf(array $records, string $field): array
    {
        $ids = [];

        foreach ($records as $record) {
            $id = OdooValue::id($record[$field] ?? null);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
