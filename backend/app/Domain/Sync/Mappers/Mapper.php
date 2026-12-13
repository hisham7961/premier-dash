<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * Turns Odoo records into rows for one local table.
 *
 * A mapper is pure: it reads a record and returns an array, or null to skip the record.
 * It performs no writes and no Odoo calls, which keeps it trivially unit-testable against
 * fixture records.
 */
interface Mapper
{
    /** The Odoo model this mapper consumes, e.g. 'sale.order'. */
    public function model(): string;

    /** The local table it writes, e.g. 'sales_orders'. */
    public function table(): string;

    /**
     * Columns that identify a row for upsert. Always the composite external identity.
     *
     * @return list<string>
     */
    public function uniqueBy(): array;

    /**
     * Give the mapper a chance to batch-load the references a whole page needs,
     * so mapping the page costs a fixed number of queries rather than one per row.
     *
     * @param  list<array<string, mixed>>  $records
     */
    public function preload(array $records, ReferenceResolver $resolver): void;

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>|null  null skips the record
     */
    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array;
}
