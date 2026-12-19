<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\CompletenessVerifier;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The read-only source-to-mirror verification, on the sync queue so it never competes with
 * a sync run for the same connection.
 */
class VerifySyncCompleteness implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    /**
     * @param  list<string>|null  $stepKeys
     */
    public function __construct(
        public readonly int $connectionId,
        public readonly ?array $stepKeys = null,
        public readonly ?int $syncRunId = null,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    public function uniqueId(): string
    {
        return "verify-completeness:{$this->connectionId}";
    }

    /**
     * Hold the lock no longer than the job may run, so a crashed worker cannot block forever.
     *
     * Without this, `Illuminate\Bus\UniqueLock::acquire()` resolves the duration to 0 and
     * `RedisLock::acquire()` takes its `setnx` branch, which writes the key with NO EXPIRY. A
     * worker killed without running `failed()` — OOM, container eviction, `kill -9` during a
     * deploy — then leaves that connection's lock in Redis for good, and every later run of
     * this job for that account is silently dropped until somebody flushes the key by hand.
     */
    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);
        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;

        if ($connection === null || ! $connection->is_active) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            return;
        }

        $run?->beat('verification');

        try {
            $result = (new CompletenessVerifier(app(ProviderFactory::class)->for($connection), $connection))->verify($this->stepKeys);
        } catch (\Throwable $e) {
            $run?->forceFill(['status' => 'failed', 'finished_at' => now()])->save();

            throw $e;
        }

        $run?->forceFill([
            'status' => 'succeeded',
            'steps_total' => count($result['rows']),
            'steps_done' => count($result['rows']),
            'current_step' => null,
            'finished_at' => now(),
        ])->save();
    }
}
