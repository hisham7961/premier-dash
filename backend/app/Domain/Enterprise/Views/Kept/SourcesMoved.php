<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use Illuminate\Support\Facades\DB;

/** An account or a source is another one, or answered again. */
final class SourcesMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        return (string) DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->whereIn('s.legal_entity_id', $companies)
            ->selectRaw("concat(max(s.updated_at), '/', count(*), ' ', max(a.updated_at)) as mark")->value('mark');
    }
}
