<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * The next number of a case, counted per legal entity and per year.
 *
 * Taken under a lock held to the end of the transaction, so that two people recording a report at
 * the same moment get two numbers rather than one of them an error.
 */
final class CaseReference
{
    /** Called inside the transaction that writes the row. */
    public static function next(string $table, string $prefix, LegalEntity $entity): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', [$table, $entity->id]);

        $start = sprintf('%s-%d-', $prefix, (new EntityClock)->today($entity)->year);

        $last = DB::table($table)
            ->where('legal_entity_id', $entity->id)
            ->where('reference', 'like', $start.'%')
            ->selectRaw('max(cast(substring(reference from ?) as integer)) as last', ['[0-9]+$'])
            ->value('last');

        return $start.str_pad((string) ((int) $last + 1), 4, '0', STR_PAD_LEFT);
    }
}
