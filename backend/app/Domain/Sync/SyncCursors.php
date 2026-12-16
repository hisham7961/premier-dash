<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;

/**
 * Forget where synchronisation got to, without forgetting anything it read.
 *
 * Clears the incremental cursor and every completeness claim on a connection's checkpoints,
 * so that the next run of each step reads its model whole. Mirrored rows, sync history and
 * errors are untouched: this is bookkeeping, and it issues nothing to Odoo.
 */
final class SyncCursors
{
    /**
     * @return int checkpoints reset
     */
    public static function reset(OdooConnection $connection): int
    {
        $count = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->update([
                'cursor_write_date' => null,
                'backfill_complete' => false,
                'full_import_completed_at' => null,
                'full_import_provider' => null,
                'full_import_mode' => null,
            ]);

        // The connection-wide latch follows the steps: the live server's first full read has
        // not happened yet, whatever the demo dataset completed.
        $connection->forceFill(['initial_sync_completed_at' => null])->save();

        return $count;
    }
}
