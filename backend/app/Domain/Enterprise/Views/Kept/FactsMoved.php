<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use Illuminate\Support\Facades\DB;

/**
 * A source said something it had not said before.
 *
 * Two runs that go on at once can finish in the other order than they began. What was taken in within an hour before
 * the last is therefore counted as well: the one that finishes later moves the count where it does not move the hour.
 */
final class FactsMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        $these = array_values(array_filter($datasets, static fn (string $dataset): bool => ! str_contains($dataset, ':')));

        if ($these === []) {
            return '';
        }

        return (string) DB::scalar(<<<'SQL'
            select string_agg(concat(c.legal_entity_id, ' ', d.dataset, ' ', l.at, ' ', (
                select count(*) from fabric_records r where r.legal_entity_id = c.legal_entity_id and r.dataset = d.dataset and r.taken_at >= l.at - interval '1 hour'
            )), ';' order by c.legal_entity_id, d.dataset)
            from unnest(?::bigint[]) c (legal_entity_id)
            cross join unnest(?::text[]) d (dataset)
            cross join lateral (select max(r.taken_at) as at from fabric_records r where r.legal_entity_id = c.legal_entity_id and r.dataset = d.dataset) l
            SQL, ['{'.implode(',', $companies).'}', '{'.implode(',', $these).'}']);
    }
}
