<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Support\Redactor;
use App\Domain\Sync\MapperRegistry;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

/**
 * Runs a whole sync cycle as an ordered chain, then the post-sync passes.
 *
 * The steps are chained rather than batched because they depend on one another: lines
 * reference the orders they belong to, and invoice_items reads the mirrored invoices. A
 * chain also keeps a single connection from being hit by 24 parallel requests.
 */
class RunOdooSyncCycle implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  list<string>|null  $stepKeys  null = every step, in dependency order
     */
    public function __construct(
        public readonly int $connectionId,
        public readonly ?array $stepKeys = null,
        public readonly string $mode = 'incremental',
        public readonly bool $onlyDue = true,
    ) {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return "sync-cycle:{$this->connectionId}:".($this->stepKeys === null ? 'all' : implode(',', $this->stepKeys));
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);

        if ($connection === null || ! $connection->is_active) {
            return;
        }

        $keys = $this->stepKeys ?? MapperRegistry::keys();

        if ($this->onlyDue) {
            $keys = array_values(array_filter($keys, fn (string $key) => $this->isDue($connection, $key)));
        }

        if ($keys === []) {
            return;
        }

        $jobs = array_map(
            fn (string $key) => new SyncOdooStep($connection->id, $key, $this->mode),
            $keys,
        );

        $jobs[] = new RunPostSyncPasses($connection->id);

        Bus::chain($jobs)
            ->onQueue('sync')
            ->catch(function (\Throwable $e) use ($connection): void {
                Log::channel('odoo')->error('sync.cycle_failed', [
                    'connection_id' => $connection->id,
                    'error' => Redactor::string($e->getMessage()),
                ]);
            })
            ->dispatch();

        Log::channel('odoo')->info('sync.cycle_queued', [
            'connection_id' => $connection->id,
            'steps' => count($keys),
            'mode' => $this->mode,
        ]);
    }

    private function isDue(OdooConnection $connection, string $stepKey): bool
    {
        if (MapperRegistry::step($stepKey) === null) {
            return false;
        }

        $checkpoint = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->whereNull('company_id')
            ->first();

        return $checkpoint === null || $checkpoint->isDue();
    }
}
