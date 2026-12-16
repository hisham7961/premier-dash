<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Sync\PostSyncPasses;
use App\Models\OdooConnection;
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

    public function __construct(public readonly int $connectionId)
    {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return "post-sync:{$this->connectionId}";
    }

    public function handle(): void
    {
        $connection = OdooConnection::find($this->connectionId);

        if ($connection === null) {
            return;
        }

        $result = (new PostSyncPasses($connection))->runAll();

        // The rows every cached figure was computed from have just been replaced, and so may the
        // exchange rates have been. Bumping the version makes those figures unaddressable now
        // rather than when their minute runs out; it deletes nothing, so unrelated cached work
        // is untouched and the old entries fall out on their own TTL.
        KpiCacheVersion::bump();

        Log::channel('odoo')->info('sync.post_passes', [
            'connection_id' => $connection->id,
            ...$result,
        ]);
    }
}
