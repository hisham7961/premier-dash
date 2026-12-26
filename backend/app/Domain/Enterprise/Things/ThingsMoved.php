<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\Facades\DB;

/** A key hangs on another thing now, or a rule asked something: an answer by thing is worked out anew. */
final class ThingsMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        return (string) DB::scalar(<<<'SQL'
            select string_agg(concat((select max(l.id) from fabric_entity_links l where l.legal_entity_id = c.id), '/', (select max(h.id) from fabric_entity_changes h where h.legal_entity_id = c.id)), ' ' order by c.id)
            from unnest(?::bigint[]) c (id)
            SQL, ['{'.implode(',', $companies).'}']);
    }
}
