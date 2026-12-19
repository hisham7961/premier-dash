<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Sync\DataSource;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncLane;
use App\Models\OdooConnection;
use App\Models\SyncRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Derivations that need the whole mirror in place: the location tree, brand assignment and
 * the denormalised dates the analytics queries index on.
 */
class RunPostSyncPasses implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $connectionId,
        public readonly ?int $syncRunId = null,
    ) {
        // This account's own lane, so a long chain on one account does not hold up another.
        $this->onQueue(SyncLane::forId($this->connectionId));
    }

    public function uniqueId(): string
    {
        // A tracked run finalises itself here, so its post-sync pass must not be swallowed by
        // a scheduled one that happens to be queued at the same moment.
        return "post-sync:{$this->connectionId}".($this->syncRunId !== null ? ":run-{$this->syncRunId}" : '');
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
        return 900;
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);

        if ($connection === null) {
            return;
        }

        $run = $this->syncRunId !== null ? SyncRun::find($this->syncRunId) : null;
        $run?->beat('post_sync_passes');

        $result = (new PostSyncPasses($connection))->runAll();

        // The rows every cached figure was computed from have just been replaced, and so may the
        // exchange rates have been. Bumping the version makes those figures unaddressable now
        // rather than when their minute runs out; it deletes nothing, so unrelated cached work
        // is untouched and the old entries fall out on their own TTL.
        KpiCacheVersion::bump();
        DataSource::forget($connection);

        if ($run !== null) {
            $run->refresh();
            $run->forceFill([
                // The status is read from `steps_done` as well as `steps_failed`, because a
                // step that never ran increments NEITHER counter.
                //
                // `SyncOdooStep` returns early, without touching either, when the account has
                // no free concurrency slot and when the connection has been deactivated
                // mid-flight. A cycle in which every step took one of those paths therefore
                // arrived here with steps_failed = 0 and steps_done = 0 and was reported
                // `succeeded` — a green cycle in which not one record was read, above figures
                // the Integration Center then presents as freshly confirmed.
                //
                // Nothing ran is a failure. Some of it ran is partial. Only a cycle whose every
                // step ran and none of them failed is a success.
                'status' => match (true) {
                    $run->steps_total > 0 && $run->steps_done === 0 => 'failed',
                    $run->steps_failed === 0 && $run->steps_done >= $run->steps_total => 'succeeded',
                    $run->steps_failed >= $run->steps_total => 'failed',
                    default => 'partial',
                },
                'current_step' => null,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ])->save();
        }

        Log::channel('odoo')->info('sync.post_passes', [
            'connection_id' => $connection->id,
            ...$result,
        ]);
    }
}
