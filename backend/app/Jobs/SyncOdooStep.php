<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Synchronises one registry step.
 *
 * Unique per (connection, step): a slow sync can never be overtaken by the next tick of the
 * scheduler, which would double-read the same window and waste the connection's rate budget.
 */
class SyncOdooStep implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public readonly int $connectionId,
        public readonly string $stepKey,
        public readonly string $mode = 'incremental',
        public readonly ?int $syncRunId = null,
    ) {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return "sync:{$this->connectionId}:{$this->stepKey}";
    }

    /** Hold the lock no longer than the job may run, so a crashed worker cannot block forever. */
    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(): void
    {
        if (MapperRegistry::step($this->stepKey) === null) {
            Log::channel('odoo')->warning('sync.unknown_step', ['step' => $this->stepKey]);

            return;
        }

        $connection = OdooConnection::find($this->connectionId);

        if ($connection === null || ! $connection->is_active) {
            Log::channel('odoo')->info('sync.skipped_inactive_connection', ['connection_id' => $this->connectionId]);

            return;
        }

        // The reader for THIS account. Asking the container for "the" provider would hand
        // back whichever connection `active()` returns, and this job would then write that
        // account's records into the mirror under this one's id.
        $provider = app(ProviderFactory::class)->for($connection);
        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($run !== null && ! in_array($run->status, SyncRun::ACTIVE, true)) {
            // The run was closed (abandoned after a stall); its remaining steps do nothing.
            return;
        }

        $run?->beat($this->stepKey);

        $job = (new SyncRunner($connection, $provider))->run($this->stepKey, $this->mode, null, $this->syncRunId);

        if ($run !== null) {
            SyncRun::query()->whereKey($run->id)->update([
                'steps_done' => DB::raw('steps_done + 1'),
                'steps_failed' => DB::raw('steps_failed + '.(in_array($job->status, ['failed', 'partial'], true) ? 1 : 0)),
                'heartbeat_at' => now(),
            ]);
        }
    }
}
