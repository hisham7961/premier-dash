<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Make the 21 `removed_at` indexes partial, because only the removed rows are ever looked up.
 *
 * `2026_12_13_220000_mark_records_removed_from_odoo` added `removed_at` to sixteen mirror tables
 * and five more have gained it since, each with a plain btree over the whole column. The column
 * is null in every row of a healthy mirror — it is set only by the reconciliation pass, for a
 * record Odoo no longer has — so each index is an entry per row pointing at the same null, 47 MB
 * of them on a three-gigabyte mirror, re-written on every sync upsert, and read by nothing: no
 * planner uses an index for a predicate that matches the whole table, which is what
 * `removed_at IS NULL` is.
 *
 * There is exactly one query in the codebase that asks the other question — `SyncRunner`'s
 * restore statement, `WHERE m.removed_at IS NOT NULL AND EXISTS (…)` — and a partial index is the
 * right shape for it: the few rows that are removed, and nothing else. On a mirror with no
 * removed records it is an empty index; on one with three hundred, three hundred entries.
 *
 * So each `<table>_removed_at_index` becomes `<table>_removed_at_present_index`, over
 * `(removed_at) WHERE removed_at IS NOT NULL`. The new name is deliberate: the index no longer
 * covers the column, it covers the rows that have one, and a name that said otherwise would
 * invite the next engineer to expect a lookup from it that it cannot serve.
 * `tests/Architecture/SchemaIndexTest` holds the shape for the next table that gains the column.
 *
 * ## Applied without taking the table
 *
 * `CREATE INDEX` takes ACCESS EXCLUSIVE, and `accounting_entry_lines` is the largest table in the
 * mirror — on the owner's installation that is a lock held over a table a dashboard read is
 * waiting on. So this runs outside the implicit transaction (`$withinTransaction = false`) and
 * builds CONCURRENTLY, which cannot run inside one. The new index is built before the old one is
 * dropped, so the restore statement is never left without one; an interrupted run leaves an
 * INVALID index, which re-running this migration replaces.
 */
return new class extends Migration
{
    /**
     * `CREATE INDEX CONCURRENTLY` is refused inside a transaction block, and this migration
     * exists so that the build does not lock a table the product is reading.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        foreach (self::tables() as $table) {
            $partial = "{$table}_removed_at_present_index";

            DB::statement(
                "CREATE INDEX CONCURRENTLY IF NOT EXISTS {$partial} "
                ."ON {$table} (removed_at) WHERE removed_at IS NOT NULL"
            );

            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$table}_removed_at_index");
        }
    }

    public function down(): void
    {
        foreach (self::tables() as $table) {
            DB::statement(
                "CREATE INDEX CONCURRENTLY IF NOT EXISTS {$table}_removed_at_index "
                ."ON {$table} (removed_at)"
            );

            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$table}_removed_at_present_index");
        }
    }

    /**
     * Every table carrying `removed_at`, read from the schema rather than listed.
     *
     * Five tables have gained the column since the migration that introduced it, each with the
     * same full index, because the list was copied rather than the reason understood. Reading the
     * schema means this migration covers whatever is there when it runs.
     *
     * @return list<string>
     */
    private static function tables(): array
    {
        $rows = DB::select(
            "select table_name
             from information_schema.columns
             where table_schema = current_schema()
               and column_name = 'removed_at'
             order by table_name"
        );

        return array_values(array_filter(
            array_map(static fn (object $row): string => (string) $row->table_name, $rows),
            static fn (string $table): bool => Schema::hasTable($table),
        ));
    }
};
