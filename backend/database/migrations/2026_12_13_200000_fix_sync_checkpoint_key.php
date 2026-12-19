<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sync watermark table's unique key could not do its job either.
 *
 * `sync_checkpoints_unique` covered (odoo_connection_id, step_key, company_id). Every
 * checkpoint the runner creates has company_id NULL — the per-company steps read their
 * companies inside one checkpoint — and two NULLs are not equal in SQL, so the key held for
 * none of the rows that exist. A second row for a step inserts without complaint; this
 * migration was written after confirming that against the live table.
 *
 * SyncRunner::checkpoint() reads with firstOrCreate, which is a SELECT and then an INSERT.
 * Two workers starting the same step together both find nothing and both insert, and from
 * then on the step has two watermarks. Each run advances its own, so each asks Odoo for a
 * window the other has already consumed and neither covers the gap between them: records
 * written in that gap are read twice or not at all, and "last successful sync" reads from
 * whichever row the query happened to return.
 *
 * Same fix as the exchange rates: a stored generated column mapping NULL to 0, so rows that
 * mean the same thing compare equal.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Keep the furthest-advanced watermark for each step. Taking MAX(id) would keep the
        // newest row, which is the one that has synced least; the point of a watermark is how
        // far the data goes, so the oldest cursor_write_date is the safe survivor — it
        // re-reads records rather than skipping them.
        $removed = DB::delete(<<<'SQL'
            DELETE FROM sync_checkpoints
            WHERE id NOT IN (
                SELECT DISTINCT ON (odoo_connection_id, step_key, COALESCE(company_id, 0)) id
                FROM sync_checkpoints
                ORDER BY odoo_connection_id, step_key, COALESCE(company_id, 0),
                         cursor_write_date ASC NULLS FIRST, id ASC
            )
        SQL);

        if ($removed > 0) {
            logger()->warning('Removed duplicate sync checkpoints.', ['rows' => $removed]);
        }

        DB::statement('ALTER TABLE sync_checkpoints ADD COLUMN company_key bigint GENERATED ALWAYS AS (COALESCE(company_id, 0)) STORED');

        Schema::table('sync_checkpoints', function ($table): void {
            $table->dropUnique('sync_checkpoints_unique');
            $table->unique(['odoo_connection_id', 'step_key', 'company_key'], 'sync_checkpoints_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sync_checkpoints', function ($table): void {
            $table->dropUnique('sync_checkpoints_unique');
        });

        DB::statement('ALTER TABLE sync_checkpoints DROP COLUMN company_key');

        Schema::table('sync_checkpoints', function ($table): void {
            $table->unique(['odoo_connection_id', 'step_key', 'company_id'], 'sync_checkpoints_unique');
        });
    }
};
