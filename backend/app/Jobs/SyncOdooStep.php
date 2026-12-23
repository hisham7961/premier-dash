<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\ConnectionConcurrency;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncLane;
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
        /**
         * Whether a person authorised this run to retire a large share of a table.
         *
         * Carried on the job rather than read from configuration, because it is an authorisation
         * of one run and not a setting: a value in `config` would still be on tomorrow, which is
         * exactly what the owner's instruction about historical repairs forbids.
         */
        public readonly bool $largeRemovalAuthorised = false,
        /** How many records that person was shown; see SyncRunner::allowLargeRemoval(). */
        public readonly ?int $largeRemovalUpTo = null,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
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
        // This process is about to dispatch the next link of the chain, once handle() returns.
        // See RunOdooSyncCycle::watchForDroppedChainLinks().
        RunOdooSyncCycle::watchForDroppedChainLinks();

        if (MapperRegistry::step($this->stepKey) === null) {
            Log::channel('odoo')->warning('sync.unknown_step', ['step' => $this->stepKey]);

            return;
        }

        $connection = OdooConnection::find($this->connectionId);

        if ($connection === null || ! $connection->is_active) {
            Log::channel('odoo')->info('sync.skipped_inactive_connection', ['connection_id' => $this->connectionId]);

            return;
        }

        // One account, one set of slots. A targeted run started by hand while the scheduled
        // cycle is mid-flight is the case this covers: without it, `max_concurrency` would
        // still be a number on a screen that governs nothing. A step that cannot get a slot is
        // skipped rather than failed — `tries = 1` means a released job comes back as attempt
        // two and is dropped, which would report "the account is busy" as "the step failed".
        $slot = ConnectionConcurrency::acquire($connection, $this->timeout);

        if ($slot === null) {
            Log::channel('odoo')->info('sync.skipped_connection_busy', [
                'connection_id' => $connection->id,
                'step' => $this->stepKey,
                'slots' => ConnectionConcurrency::slots($connection),
            ]);

            return;
        }

        try {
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

            $runner = new SyncRunner($connection, $provider);

            if ($this->largeRemovalAuthorised) {
                // A job queued by the release before this one carries no number.
                $runner->allowLargeRemoval($this->largeRemovalUpTo ?? null);
            }

            $job = $runner->run($this->stepKey, $this->mode, null, $this->syncRunId);

            if ($run !== null) {
                SyncRun::query()->whereKey($run->id)->update([
                    'steps_done' => DB::raw('steps_done + 1'),
                    'steps_failed' => DB::raw('steps_failed + '.(in_array($job->status, ['failed', 'partial'], true) ? 1 : 0)),
                    'heartbeat_at' => now(),
                ]);
            }
        } finally {
            $slot->release();
        }
    }
}
