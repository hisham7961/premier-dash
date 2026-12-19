<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-account queue lane and sync cadence — V3 §14.
 *
 * §14 asks for "per-connection scheduling, queue isolation, and rate controls". Two of those
 * three had nothing behind them:
 *
 *  - **Queue isolation.** Every sync job went to the single queue `sync`, which Horizon runs
 *    with one worker process. A cycle is a chain of 29 steps at up to 1800 seconds each, so a
 *    second account waited behind the whole of the first account's chain. `sync_queue` names
 *    the lane this account's jobs go on; `SyncLane` keeps that name to a list Horizon reads.
 *
 *  - **Per-connection scheduling.** `sync_checkpoints.interval_seconds` has existed since the
 *    first migration, labelled "adaptive override" — read by `SyncCheckpoint::intervalSeconds()`,
 *    printed by `odoo:sync-status`, and written by nothing at all. There was no way to say
 *    "this account is an archive, check it hourly" short of editing the database.
 *    `min_sync_interval_seconds` is that sentence, at the account level.
 *
 * The cadence column is a **floor**, not a replacement. The per-model intervals in
 * `config/odoo.php` run from 60 seconds for `sale.order` to 600 for product data, and
 * replacing them with one number would either slow the hot models down or poll all 29 of them
 * every minute. A floor says "never more often than this" and leaves the relative cadence of
 * the models alone.
 *
 * Nothing is backfilled. A null lane reads as the default lane, which is the queue every
 * existing job is already on, and a null floor means the per-model intervals apply exactly as
 * they did before — so an account that existed before this migration syncs on precisely the
 * schedule it synced on yesterday.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            // Short: a lane is one of four fixed names, not a free-text queue.
            $table->string('sync_queue', 32)->nullable()->after('page_size');

            // Seconds. Smallint caps it at 32767, a little over nine hours, which is past any
            // cadence an account that is worth connecting at all would want.
            $table->unsignedSmallInteger('min_sync_interval_seconds')->nullable()->after('sync_queue');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn(['sync_queue', 'min_sync_interval_seconds']);
        });
    }
};
