<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use Carbon\CarbonImmutable;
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
    public static function next(string $table, string $prefix, int $legalEntityId): string
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', [$table, $legalEntityId]);

        $start = sprintf('%s-%d-', $prefix, CarbonImmutable::now()->year);

        $last = DB::table($table)
            ->where('legal_entity_id', $legalEntityId)
            ->where('reference', 'like', $start.'%')
            ->selectRaw('max(cast(substring(reference from ?) as integer)) as last', ['[0-9]+$'])
            ->value('last');

        return $start.str_pad((string) ((int) $last + 1), 4, '0', STR_PAD_LEFT);
    }
}
