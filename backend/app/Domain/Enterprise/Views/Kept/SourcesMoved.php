<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use Illuminate\Support\Facades\DB;

/**
 * An account or a source is another one, or answered again. How each of them stands is marked and not only when the last
 * of them moved: a moment is kept to the second, and two of them can answer within one.
 */
final class SourcesMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        return (string) DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->whereIn('s.legal_entity_id', $companies)
            ->selectRaw(<<<'SQL'
                md5(string_agg(concat_ws('/', s.id, s.state, s.name, coalesce(s.strategy_brand_id, 0), s.updated_at, a.id, a.state, a.name, coalesce(a.answered_at::text, '-'), coalesce(a.failing_since::text, '-'), coalesce(a.failing_why, '-'), a.updated_at), ';' order by s.id)) as mark
                SQL)->value('mark');
    }
}
