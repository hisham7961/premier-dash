<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\Facades\DB;

/** A theme was given to a creative, or an experiment went on: what rests on it is worked out anew. */
final class WrittenHereMoved implements SaysWhatMoved
{
    public function mark(array $companies, array $datasets): string
    {
        $mark = static fn (string $table): string => "(select concat(count(*), ':', extract(epoch from max(updated_at))) from {$table} t where t.legal_entity_id = c.id)";

        return (string) DB::scalar('select string_agg(concat('.$mark('enterprise_creative_themes').", '/', ".$mark('enterprise_experiments')."), ' ' order by c.id) from unnest(?::bigint[]) c (id)", ['{'.implode(',', $companies).'}']);
    }
}
