<?php

declare(strict_types=1);

namespace App\Jobs;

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

        Log::channel('odoo')->info('sync.post_passes', [
            'connection_id' => $connection->id,
            ...$result,
        ]);
    }
}
