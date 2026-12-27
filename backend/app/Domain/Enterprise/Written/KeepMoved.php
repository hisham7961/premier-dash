<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;

/** What somebody said of what a company hangs on, of a plan or of a procedure, shows at once in what was kept of a view. */
final class KeepMoved implements SaysWhatMoved
{
    private const TABLES = ['enterprise_essentials', 'enterprise_dependencies', 'enterprise_recovery_plans', 'enterprise_recovery_plan_versions', 'enterprise_exercises', 'enterprise_procedures', 'enterprise_procedure_versions'];

    public function mark(array $companies, array $datasets): array
    {
        if (! in_array('keep', $datasets, true)) {
            return [];
        }

        $marks = array_map(static fn (string $table): string => "(select concat(count(*), ':', sum(extract(epoch from updated_at))) from {$table} t where t.legal_entity_id = c.id)", self::TABLES);

        return [['select string_agg(concat('.implode(", '/', ", $marks)."), ' ' order by c.id) from unnest(?::bigint[]) c (id)", ['{'.implode(',', $companies).'}']]];
    }
}
