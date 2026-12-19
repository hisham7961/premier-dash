<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An index over a column that is null in every row indexes nothing.
 *
 * `removed_at` is how the mirror says "Odoo no longer has this". It is null in every row of a
 * healthy mirror and is set only by the reconciliation pass. Twenty-one tables carried a plain
 * btree over the whole column — an entry per row, all pointing at the same null, re-written on
 * every sync upsert, and used by no query: a planner does not reach for an index to satisfy a
 * predicate that matches the whole table, and `removed_at IS NULL` is that predicate. The one
 * statement that asks the other question is `SyncRunner`'s restore, `WHERE removed_at IS NOT NULL
 * AND EXISTS (…)`, and a partial index is the right shape for exactly that.
 *
 * The pattern was copied five times after the migration that introduced it, which is why this is
 * a test and not only a migration: the next table to gain the column will be given an index by
 * someone reading the table beside it.
 */
final class SchemaIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_removed_at_index_is_partial(): void
    {
        $tables = self::tablesWithRemovedAt();

        self::assertNotEmpty($tables, 'no table carries removed_at, so this test asserts nothing');

        $wrong = [];

        foreach ($tables as $table) {
            $definitions = self::removedAtIndexes($table);

            if ($definitions === []) {
                /*
                 * No index at all is not this test's complaint. A table whose removed rows are
                 * never looked up needs none, and the cost this test exists to prevent is an
                 * index that is paid for and not used.
                 */
                continue;
            }

            foreach ($definitions as $name => $definition) {
                if (! str_contains($definition, 'WHERE (removed_at IS NOT NULL)')) {
                    $wrong[] = "{$name}: {$definition}";
                }
            }
        }

        sort($wrong);

        self::assertSame(
            [],
            $wrong,
            "These index removed_at over every row, where every row is null:\n  "
            .implode("\n  ", $wrong)
            ."\nA partial index — (removed_at) WHERE removed_at IS NOT NULL — holds the few rows"
            ."\nthe reconciliation pass actually looks up, and nothing else.",
        );
    }

    #[Test]
    public function the_reconciliation_restore_can_use_one(): void
    {
        /*
         * The shape, not the plan. PostgreSQL will seq-scan an empty table whatever indexes it
         * has, so asserting that this statement uses the index would be asserting about the row
         * count of a test database. What can be asserted is that an index exists which *could*
         * serve `removed_at IS NOT NULL` on the table the restore statement runs against, which
         * is the property the partial index was created for.
         */
        $definitions = self::removedAtIndexes('invoices');

        self::assertNotEmpty($definitions, 'invoices has no removed_at index at all');

        $partial = array_filter(
            $definitions,
            static fn (string $definition): bool => str_contains($definition, 'WHERE (removed_at IS NOT NULL)'),
        );

        self::assertNotEmpty($partial, 'nothing on invoices can serve the restore statement');
    }

    /** @return list<string> */
    private static function tablesWithRemovedAt(): array
    {
        $rows = DB::select(
            "select table_name
             from information_schema.columns
             where table_schema = current_schema()
               and column_name = 'removed_at'
             order by table_name"
        );

        return array_map(static fn (object $row): string => (string) $row->table_name, $rows);
    }

    /**
     * The indexes on one table whose leading expression is `removed_at`.
     *
     * A composite index that happens to mention the column further along is not one of these:
     * `(odoo_connection_id, removed_at)` serves a different question and is not what this test
     * is about.
     *
     * @return array<string, string> index name → definition
     */
    private static function removedAtIndexes(string $table): array
    {
        $rows = DB::select(
            'select indexname, indexdef
             from pg_indexes
             where schemaname = current_schema()
               and tablename = ?
               and indexdef like ?
             order by indexname',
            [$table, '%(removed_at)%']
        );

        $found = [];

        foreach ($rows as $row) {
            $found[(string) $row->indexname] = (string) $row->indexdef;
        }

        return $found;
    }
}
