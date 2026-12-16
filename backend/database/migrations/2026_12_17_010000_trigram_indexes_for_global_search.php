<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trigram indexes for global search.
 *
 * The V2.1 verification pass asked for two things here. One is below. The other —
 * `(debit_move_line_odoo_id, company_id, max_date)` and its credit twin on
 * `accounting_reconciliations` — was measured before it was written and is deliberately NOT
 * in this migration. The register's own entry says "plan not measured"; measured, the planner
 * never chooses them. On 20,000 receivable lines each carrying one reconciliation:
 *
 *   with the two composite indexes      86.1 ms
 *   with them dropped                   79.7 ms
 *
 * Identical within noise, and both plans read
 * `accounting_reconciliations_debit_move_line_odoo_id_index` — the single-column index that
 * was already there. A move-line id is nearly unique in that table, so one index scan already
 * narrows the probe to a single heap block and there is nothing left for a wider key to save.
 * Shipping two unused indexes would cost every sync write for no read.
 *
 * What the same measurement does confirm is the finding the register filed separately as
 * `insights-residual-correlated-subquery`: the plan shows `SubPlan 1 … loops=20000`. The
 * subquery runs once per receivable line and visits one heap block each time, so the cost
 * grows with the ledger — 86 ms at 20,000 lines, and the register measured 4,340 ms p95 where
 * the insights detector takes two such readings over the real mirror. An index cannot fix
 * that; only replacing the correlated subquery with a pre-aggregated join can, and that
 * changes the shape of a scalar expression four call sites interpolate into queries of their
 * own. It is recorded in `docs/v2.1/REQUIREMENT_COMPLETION_MATRIX.md` as the next piece of
 * performance work, with this measurement as its baseline.
 *
 * ## Global search
 *
 * `GlobalSearch` is six blocks of `ILIKE '%term%'` across five tables. A btree index cannot
 * serve a leading wildcard — PostgreSQL has to read every row and test the pattern — so the
 * existing `partners_name_index` and its siblings do nothing for search. `pg_trgm` and a GIN
 * index per searched column are what make that predicate indexable.
 *
 * Measured here on a 200,000-row table with three indexed text columns, the same OR-of-ILIKE
 * shape `GlobalSearch` issues:
 *
 *   without the indexes   243.3 ms   Seq Scan, 199,998 rows removed by filter
 *   with them               0.13 ms   BitmapOr over three Bitmap Index Scans
 *
 * It is not free. The same measurement put 100,000 inserts at 882 ms with no index and
 * 2,316 ms with three, so roughly 0.5 ms per thousand rows per index, and the three indexes
 * came to 33 MB against a 19 MB table. Seventeen columns are indexed here, so a sync that
 * writes a large batch pays for it. That is the right trade for this product: the sync is a
 * scheduled batch nobody waits on, and search is a box someone is typing into.
 *
 * The 17 columns are exactly the ones `GlobalSearch::definitions()` names, no more — a column
 * nobody searches gets no index.
 */
return new class extends Migration
{
    /**
     * Table => the columns `GlobalSearch` matches with ILIKE.
     *
     * @var array<string, list<string>>
     */
    private const SEARCHED = [
        'sales_orders' => ['name', 'partner_name', 'client_order_ref'],
        'invoices' => ['name', 'partner_name', 'ref'],
        'partners' => ['display_name', 'email', 'phone', 'mobile', 'vat'],
        'purchase_orders' => ['name', 'partner_name', 'partner_ref'],
        'products' => ['name', 'default_code', 'barcode'],
    ];

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::SEARCHED as $table => $columns) {
            foreach ($columns as $column) {
                DB::statement(sprintf(
                    'CREATE INDEX IF NOT EXISTS %s ON %s USING gin (%s gin_trgm_ops)',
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
                DB::statement('DROP INDEX IF EXISTS '.self::indexName($table, $column));
            }
        }

        // The extension is left installed. Dropping it would fail if anything else came to
        // depend on it, and an unused extension costs nothing.

        // An earlier draft of this migration also created two partial composite indexes on
        // `accounting_reconciliations`. They are dropped here as well, so that a database
        // migrated while that draft was live does not keep indexes nothing uses.
        DB::statement('DROP INDEX IF EXISTS accounting_reconciliations_debit_as_of_index');
        DB::statement('DROP INDEX IF EXISTS accounting_reconciliations_credit_as_of_index');
    }

    private static function indexName(string $table, string $column): string
    {
        return "{$table}_{$column}_trgm_index";
    }
};
