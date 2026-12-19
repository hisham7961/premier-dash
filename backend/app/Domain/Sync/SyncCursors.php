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

    /**
     * Forget where one step got to, and leave the rest of them alone.
     *
     * The same bookkeeping as `reset()`, narrowed to a single step, for the case where it is one
     * model's *columns* that changed rather than the account. Incremental synchronisation reads
     * by `write_date`, so a row that has not been touched since will never be read again: a
     * column added to a mirror table after the fact stays null on the history unless the step
     * that fills it is asked to read its model whole once more.
     *
     * Nothing is deleted and nothing is issued to Odoo here. The next run of this step re-reads
     * the model and upserts over what is already held, so the figures stay answerable throughout.
     *
     * The connection-wide `initial_sync_completed_at` latch is deliberately NOT cleared: the
     * account's first full import did happen, and one step being asked to read again does not
     * unmake it.
     *
     * @return int checkpoints reset
     */
    public static function resetStep(OdooConnection $connection, string $stepKey): int
    {
        return SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', $stepKey)
            ->update([
                'cursor_write_date' => null,
                'backfill_complete' => false,
                'full_import_completed_at' => null,
                'full_import_provider' => null,
                'full_import_mode' => null,
            ]);
    }
}
