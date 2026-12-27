<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Ties;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\Facades\DB;

/** Something is tied to something else now, or a case moved: an answer that rests on either is worked out anew. */
final class CasesMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        return (string) DB::scalar(<<<'SQL'
            select string_agg(concat((select max(x.moved_at) from fabric_cases x where x.legal_entity_id = c.id), '/', (select looked_at from fabric_tie_looks t where t.legal_entity_id = c.id), '/', (select max(s.id) from fabric_case_steps s where s.legal_entity_id = c.id)), ' ' order by c.id)
            from unnest(?::bigint[]) c (id)
            SQL, ['{'.implode(',', $companies).'}']);
    }
}
