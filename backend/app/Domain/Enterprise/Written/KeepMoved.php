<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;

/** What a night found that a company may hang on shows at once in what was kept of a view. What a person said of it, of a plan or of a procedure stands on the trail. */
final class KeepMoved implements SaysWhatMoved
{
    private const TABLES = ['enterprise_essentials', 'enterprise_dependencies'];

    public function mark(array $companies, array $datasets): array
    {
        $marks = array_map(static fn (string $table): string => "(select concat(count(*), ':', extract(epoch from max(updated_at))) from {$table} t where t.legal_entity_id = c.id)", self::TABLES);

        return [['select string_agg(concat('.implode(", '/', ", $marks)."), ' ' order by c.id) from unnest(?::bigint[]) c (id)", ['{'.implode(',', $companies).'}']]];
    }
}
