<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

class OdooSync extends Command
{
    protected $signature = 'odoo:sync
                            {--step=* : Specific step keys to run (default: all, in dependency order)}
                            {--mode=incremental : initial|incremental|backfill|reconcile}
                            {--pages= : Stop after this many pages per step (for smoke tests)}
                            {--skip-post : Skip the post-sync passes}';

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

        if ($failed > 0) {
            $this->newLine();
            $this->error("{$failed} step(s) failed. See sync_errors for detail.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
