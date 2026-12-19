<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Record, once, that a connection has finished its first full read of Odoo.
 *
 * The alert engine used to answer the question "is the first synchronisation still running?"
 * by asking whether ANY sync checkpoint had `backfill_complete = false`. Every checkpoint is
 * created with that column false, so adding one model to the sync registry — months after
 * go-live — silenced all twelve alert types at the next incremental tick, including the one
 * that says synchronisation has stopped. A latch cannot be un-set by a new step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->timestamp('initial_sync_completed_at')->nullable()->after('verified_at');
        });

        // A deployment that already finished its first read must not be treated as mid-read
        // the moment this column appears. "Finished" is read the same way the latch will be
        // written from now on: every checkpoint this connection has is complete.
        $completed = DB::table('odoo_connections')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('sync_checkpoints')
                ->whereColumn('sync_checkpoints.odoo_connection_id', 'odoo_connections.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('sync_checkpoints')
                ->whereColumn('sync_checkpoints.odoo_connection_id', 'odoo_connections.id')
                ->where('sync_checkpoints.backfill_complete', false))
            ->pluck('id');

        foreach ($completed as $id) {
            $at = DB::table('sync_checkpoints')
                ->where('odoo_connection_id', $id)
                ->max('last_success_at');

            DB::table('odoo_connections')->where('id', $id)
                ->update(['initial_sync_completed_at' => $at ?? now()]);
        }
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn('initial_sync_completed_at');
        });
    }
};
