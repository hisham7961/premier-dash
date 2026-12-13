<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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

        /** @var OdooProvider $provider */
        $provider = app(OdooProvider::class);

        (new SyncRunner($connection, $provider))->run($this->stepKey, $this->mode);
    }
}
