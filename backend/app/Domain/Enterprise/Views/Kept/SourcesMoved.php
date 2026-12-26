<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

use Illuminate\Support\Facades\DB;

/** An account or a source is another one, or answered again. */
final class SourcesMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        $these = '{'.implode(',', $companies).'}';

        return (string) DB::scalar(<<<'SQL'
            select concat(
                (select coalesce(max(s.updated_at)::text, '') || '/' || count(*) from connect_sources s where s.legal_entity_id = any(?::bigint[])), ' ',
                (select coalesce(max(a.updated_at)::text, '') from connect_accounts a where a.id in (select s.connect_account_id from connect_sources s where s.legal_entity_id = any(?::bigint[])))
            )
            SQL, [$these, $these]);
    }
}
