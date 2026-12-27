<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\Facades\DB;

/** What a person said of supply changes a cost, a score or a proposal: a kept answer is not used after it. */
final class RulesMoved implements SaysWhatMoved
{
    /** Datasets of the views these words are part of. */
    private const OF = ['freights', 'stock', 'supplies'];

    public function mark(array $companies, array $datasets): string
    {
        if (array_intersect($datasets, self::OF) === []) {
            return '';
        }

        $rules = DB::table('enterprise_supply_rules')->whereIn('legal_entity_id', $companies)->selectRaw("count(*) || '/' || coalesce(max(id), 0) || '/' || coalesce(max(greatest(decided_at, ended_at))::text, '') as mark")->value('mark');

        return $rules.'|'.DB::table('enterprise_stock_looks')->whereIn('legal_entity_id', $companies)->max('id');
    }
}
