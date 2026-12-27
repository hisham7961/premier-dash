<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * SQL that asks whether a table has any row of a source, and stops at the first.
 *
 * Asked in the ordinary way the database reads a table from its beginning until it meets one, which of a source that has
 * none is all of it: a million orders, to find out that a bank tells of no order. Asked for the first in the order of the
 * index, between the source and itself, there is nothing to read but the place in the index where it would stand.
 */
final class TellsAny
{
    /**
     * @param  string  $table  with an index that begins with `connect_source_id`
     * @param  string  $source  the alias of the row of `connect_sources` it stands beside
     */
    public static function of(string $table, string $source): string
    {
        return "(select 1 from {$table} as told_any where told_any.connect_source_id between {$source}.id and {$source}.id and told_any.legal_entity_id = {$source}.legal_entity_id order by told_any.connect_source_id limit 1) is not null";
    }
}
