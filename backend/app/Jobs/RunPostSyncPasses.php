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
                'status' => match (true) {
                    $run->steps_failed === 0 => 'succeeded',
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
