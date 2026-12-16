<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\DataSource;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OdooSync extends Command
{
    protected $signature = 'odoo:sync
                            {--step=* : Specific step keys to run (default: all, in dependency order)}
                            {--mode=incremental : initial|incremental|backfill|reconcile}
                            {--pages= : Stop after this many pages per step (for smoke tests)}
                            {--skip-post : Skip the post-sync passes}
                            {--reset-mirror : Delete this connection\'s mirrored rows first (LOCAL ONLY — never touches Odoo)}';

    protected $description = 'Synchronise Odoo data into the local mirror';

    public function handle(OdooProvider $provider, OdooConnection $connection): int
    {
        $mode = (string) $this->option('mode');

        if (! in_array($mode, ['initial', 'incremental', 'backfill', 'reconcile'], true)) {
            $this->error("Unknown mode '{$mode}'.");

            return self::FAILURE;
        }

        $steps = $this->option('step') ?: MapperRegistry::keys();
        $pageLimit = $this->option('pages') !== null ? (int) $this->option('pages') : null;

        $this->info("Syncing via '{$provider->name()}' provider, mode={$mode}.");

        if ($provider->isDemo()) {
            $this->comment('This connection serves DEMO data. Nothing here came from a real Odoo server.');
        }

        if ($this->option('reset-mirror')) {
            if (! $this->resetMirror($connection, $mode)) {
                return self::FAILURE;
            }
        }

        // A full re-read re-probes the database first. The field map decides which columns
        // are even asked for, so a stale map means a model that has since gained a field is
        // mirrored with that column empty — silently, and for as long as nobody runs the
        // probe by hand. An initial sync is the one moment it is certainly worth the calls.
        if ($mode === 'initial') {
            $this->comment('Re-reading the field map before a full sync…');
            $this->callSilently('odoo:discover');
        }

        $this->newLine();

        $runner = new SyncRunner($connection, $provider);
        $rows = [];
        $failed = 0;

        foreach ($steps as $stepKey) {
            if (MapperRegistry::step($stepKey) === null) {
                $this->warn("Skipping unknown step '{$stepKey}'.");

                continue;
            }

            $job = $runner->run($stepKey, $mode, $pageLimit);

            $rows[] = [
                $stepKey,
                $job->status,
                number_format($job->records_read),
                number_format($job->records_written),
                number_format($job->records_skipped),
                $job->duration_ms.' ms',
                $job->error_summary ? mb_substr($job->error_summary, 0, 48) : '',
            ];

            if (in_array($job->status, ['failed'], true)) {
                $failed++;
            }
        }

        $this->table(['Step', 'Status', 'Read', 'Written', 'Skipped', 'Time', 'Error'], $rows);

        if (! $this->option('skip-post')) {
            $this->newLine();
            $this->info('Running post-sync passes…');
            $passes = new PostSyncPasses($connection);
            $result = $passes->runAll();

            foreach ($result as $name => $count) {
                $this->line("  {$name}: {$count} row(s) updated");
            }
        }

        // Every cached figure was computed from rows this run may just have replaced. The
        // queued cycle does this in RunPostSyncPasses; a run from the command line has to do
        // it too, or the dashboard keeps serving the old totals until their cache expires.
        KpiCacheVersion::bump();
        DataSource::forget($connection);

        if ($pageLimit !== null) {
            $this->newLine();
            $this->warn('A page limit was set: this was a smoke test, not an import. Steps that stopped early are marked partial and NOT complete.');
        }

        if ($failed > 0) {
            $this->newLine();
            $this->error("{$failed} step(s) failed. See sync_errors for detail.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Empty the local mirror for this connection, then start again from nothing.
     *
     * Why this exists: synchronisation upserts on the Odoo id, so a record that disappears
     * from the source is never removed by a normal run. That is the right default — a
     * permission error or a narrowed domain must never be read as "these records were
     * deleted" — but it means a mirror can keep rows whose source is genuinely gone, which
     * happens when the demo dataset is regenerated or the connection is repointed at a
     * different database.
     *
     * This deletes LOCAL rows only. It issues no write of any kind to Odoo, and it is never
     * triggered automatically.
     */
    private function resetMirror(OdooConnection $connection, string $mode): bool
    {
        if ($mode !== 'initial') {
            $this->error('--reset-mirror is only allowed with --mode=initial: clearing the mirror and then reading an incremental window would leave it half empty.');

            return false;
        }

        // Child rows first, so foreign keys stay satisfied at every step.
        $tables = [
            'accounting_reconciliations', 'accounting_entry_lines', 'accounting_entries',
            'invoice_items', 'invoices', 'payments',
            'sales_order_items', 'sales_orders',
            'purchase_order_items', 'purchase_orders',
            'inventory_movements', 'shipments', 'inventory_balances', 'inventory_lots',
            'inventory_locations', 'warehouses',
            'products', 'product_categories', 'partners',
            'journals', 'accounting_accounts', 'currency_rates',
            'sync_checkpoints', 'sync_errors', 'sync_jobs',
        ];

        $counts = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $counts[$table] = DB::table($table)->where('odoo_connection_id', $connection->id)->count();
        }

        $total = array_sum($counts);

        $this->warn("This will delete {$total} mirrored row(s) for connection '{$connection->name}'.");
        $this->line('Nothing is sent to Odoo. Local brand assignments, thresholds and targets are kept.');

        if (! $this->option('no-interaction') && ! $this->confirm('Clear the local mirror and re-read everything?', false)) {
            $this->line('Left unchanged.');

            return false;
        }

        DB::transaction(function () use ($tables, $connection): void {
            foreach ($tables as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                    continue;
                }

                DB::table($table)->where('odoo_connection_id', $connection->id)->delete();
            }
        });

        $connection->forceFill(['initial_sync_completed_at' => null])->save();

        $this->info("Mirror cleared ({$total} row(s)).");

        return true;
    }
}
