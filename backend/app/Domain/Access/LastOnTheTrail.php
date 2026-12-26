<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Illuminate\Support\Facades\DB;

/**
 * The last thing on the trail of a company that an answer kept until something happens to it goes with.
 *
 * What an employee of an AI office does at work stands on the same trail, many times a minute and under names of its
 * own, and says nothing about a record. What such an employee changes in one is an entry of that record, and counts.
 */
final class LastOnTheTrail
{
    /**
     * A copy was made, something was advised where an operation went ahead, a model was asked to word something: written
     * down whoever does it, and no record is another one afterwards. An answer that tells of any of it watches the rows
     * themselves. The index made for this question names the same (2027_07_21_090000).
     */
    public const LEAVE_EVERY_RECORD_AS_IT_WAS = [
        'export.requested', 'export.created', 'export.cancelled', 'export.failed', 'legal.guardrail.evaluated', 'strategy.words.asked',
    ];

    /**
     * @param  list<int>  $entityIds
     * @return array<int, int> the number of the entry by company, 0 where nothing happened
     */
    public static function of(array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        // One look into an index for each company. It is used where the question is asked in its very words, so they stand here and are not handed over.
        $apart = "'".implode("', '", self::LEAVE_EVERY_RECORD_AS_IT_WAS)."'";
        $found = DB::select(<<<SQL
            select company.id as whose, coalesce((
                select max(entry.id) from audit_logs entry
                where entry.legal_entity_id = company.id and entry.action not like 'workforce.%' and entry.action not in ({$apart})
            ), 0) as last
            from unnest(?::bigint[]) as company (id)
            SQL, ['{'.implode(',', array_map(intval(...), $entityIds)).'}']);

        return array_map(intval(...), array_column($found, 'last', 'whose'));
    }
}
