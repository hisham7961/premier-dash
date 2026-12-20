<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The eleven searched columns the global-search trigram migration left unindexed.
 *
 * `2026_12_17_010000_trigram_indexes_for_global_search` indexed exactly the seventeen columns
 * `GlobalSearch::definitions()` names, and said so: "a column nobody searches gets no index".
 * That rule is right and the premise was wrong — four record lists carry their own search box,
 * each issuing the same `ILIKE '%term%'` the global search does, against columns nobody had
 * counted:
 *
 *  - `shipments`            name, partner_name, origin        (DeliveryController)
 *  - `payments`             name, partner_name, memo          (PaymentController)
 *  - `accounting_entry_lines` name, move_name, account_code   (LedgerController)
 *  - `inventory_lots`       name                              (InventoryController, lots)
 *  - `partners`             name                              (LedgerController, via partner)
 *
 * `partners` is the sharp one: the global-search migration indexed `display_name` and the
 * ledger searches `name`, so the table looked covered and the predicate beside it was not.
 *
 * ## Measured, on the same shape as the earlier migration
 *
 * A 200,000-row table with three varchar columns and the identical OR-of-three-ILIKE
 * predicate:
 *
 *   without the indexes   115.5 ms   Parallel Seq Scan, 100,000 rows removed by filter x2
 *   with them               0.085 ms Bitmap Heap Scan over a BitmapOr of three index scans
 *
 * and the GIN indexes came to 13 MB against a 15 MB table. That is the same trade the earlier
 * migration took and the same reasoning: the sync is a scheduled batch nobody waits on, and a
 * search box is something a person is typing into. `accounting_entry_lines` is the table that
 * takes the most writes of the five, and it is also the one whose search box runs over the
 * most rows; left unindexed it is the worst of the eleven, not the one to drop.
 *
 * ## CONCURRENTLY, and what that costs
 *
 * `CREATE INDEX` takes a SHARE lock, which blocks every write to the table for as long as the
 * build takes. On `accounting_entry_lines` in a real mirror that is the sync locked out mid
 * run. `CONCURRENTLY` cannot run inside a transaction, so `$withinTransaction` is false below
 * and each statement stands alone: a failure leaves an INVALID index rather than rolling the
 * migration back, and re-running the migration does not replace it — `IF NOT EXISTS` sees the
 * invalid one and skips. If one of these ever fails on a live database, drop that index by
 * name and run the migration again. The alternative — holding the sync out of the ledger for
 * the length of a GIN build — is worse.
 *
 * ## Drift
 *
 * This file does not try to be the list. `Tests\Architecture\SearchIndexCoverageTest` reads
 * the `ilike` call sites out of the controllers and `GlobalSearch`, and fails naming any
 * (table, column) pair with no matching `gin (… gin_trgm_ops)` row in `pg_indexes`. That is
 * the guard; this migration is one answer to it, and the next search box added will fail the
 * test rather than quietly scan.
 */
return new class extends Migration
{
    /**
     * `CREATE INDEX CONCURRENTLY` is refused inside a transaction block, and Laravel wraps a
     * migration in one wherever the grammar supports it — which Postgres does.
     */
    public $withinTransaction = false;

    /**
     * Table => the columns a record list matches with a leading-wildcard ILIKE.
     *
     * @var array<string, list<string>>
     */
    private const SEARCHED = [
        'shipments' => ['name', 'partner_name', 'origin'],
        'payments' => ['name', 'partner_name', 'memo'],
        'accounting_entry_lines' => ['name', 'move_name', 'account_code'],
        'inventory_lots' => ['name'],
        // display_name is already indexed by the global-search migration; the ledger's
        // `orWhereHas('partner')` searches `name`, which was not.
        'partners' => ['name'],
    ];

    public function up(): void
    {
        // Installed by the earlier migration; stated again so this one stands on its own if it
        // is ever applied to a database built from a partial history.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::SEARCHED as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement(sprintf(
                    'CREATE INDEX CONCURRENTLY IF NOT EXISTS %s ON %s USING gin (%s gin_trgm_ops)',
                    self::indexName($table, $column),
                    $table,
                    $column,
                ));
            }
        }
    }

    public function down(): void
    {
        foreach (self::SEARCHED as $table => $columns) {
            foreach ($columns as $column) {
                // CONCURRENTLY on the way out too, for the same reason: a plain DROP INDEX
                // takes an ACCESS EXCLUSIVE lock on the table.
                DB::statement('DROP INDEX CONCURRENTLY IF EXISTS '.self::indexName($table, $column));
            }
        }
    }

    private static function indexName(string $table, string $column): string
    {
        return "{$table}_{$column}_trgm_index";
    }
};
