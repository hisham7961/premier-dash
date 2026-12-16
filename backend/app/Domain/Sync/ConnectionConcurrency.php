<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Models\OdooConnection;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * How many synchronisation jobs may be reading one Odoo account at the same time.
 *
 * `odoo_connections.max_concurrency` has been validated (1–8), stored, and shown in the
 * administration payload since the connection table was created, and **nothing has ever read
 * it**. Not the client, not the runner, not the queue. It sat next to `timeout_seconds`,
 * `max_retries` and `page_size` as though it were another HTTP setting, which is how it reads,
 * but the reader has no parallelism of any kind: `SyncRunner::paginate()` walks offsets in a
 * serial `while` loop, one request at a time. A number on the screen that governs nothing is
 * worse than no number, because the owner reads it as a promise about their server's load.
 *
 * Building parallel page fetching to justify the field would be the wrong way round, and §14
 * asks for "rate controls", not for more requests per second against a server the owner pays
 * for. So the field now limits what this platform can actually limit, and what §14 actually
 * asks for: how many sync jobs may be working on one account at once.
 *
 * In the ordinary course that number is already one. A cycle is a `Bus::chain`, which is
 * strictly serial, and an account's chain has a lane to itself. The gate exists for the case
 * the chain does not cover — an administrator running a targeted sync while the scheduled cycle
 * is mid-flight — and for the case where an owner with more accounts than lanes has put two on
 * one lane.
 *
 * **A job that cannot get a slot is skipped, not failed and not re-queued.** Every sync job
 * sets `tries = 1`, because `SyncRunner` records its own failure state and a blind queue retry
 * would re-read the same window; releasing the job back would come back as attempt two and be
 * dropped as max-attempts-exceeded, turning "the account is busy" into "the step failed". The
 * scheduler comes round again on the step's own interval, which is the right retry and already
 * exists.
 *
 * The slot TTL is the job's own timeout, so a worker killed mid-step cannot hold a slot for
 * longer than the step itself could have run.
 */
final class ConnectionConcurrency
{
    /** The most a slot may be held, matching the step timeout. */
    public const TTL_SECONDS = 1800;

    /**
     * Jobs allowed to work on this account at once.
     *
     * Clamped to the same 1–8 the endpoint validates, so a column edited by hand cannot open
     * the gate wider than the platform ever agreed to.
     */
    public static function slots(OdooConnection $connection): int
    {
        return max(1, min(8, (int) ($connection->max_concurrency ?: 1)));
    }

    /**
     * Take a slot on this account, or nothing if every slot is taken.
     *
     * The caller must release what it is given. Slots are numbered rather than counted because
     * a named lock per slot is atomic on every cache store the platform runs on, and a counter
     * would need a read, an increment and a write that another worker can interleave with.
     */
    public static function acquire(OdooConnection $connection, ?int $ttlSeconds = null): ?Lock
    {
        $slots = self::slots($connection);
        $ttl = $ttlSeconds ?? self::TTL_SECONDS;

        for ($slot = 1; $slot <= $slots; $slot++) {
            $lock = Cache::lock(self::key($connection, $slot), $ttl);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /** How many slots are in use on this account right now. */
    public static function inUse(OdooConnection $connection): int
    {
        $used = 0;

        for ($slot = 1; $slot <= self::slots($connection); $slot++) {
            // Acquiring and immediately releasing is the only portable way to ask a cache lock
            // whether it is held. Taken and given straight back, so this neither blocks a
            // worker nor reports a slot it has itself just occupied.
            $lock = Cache::lock(self::key($connection, $slot), 1);

            if ($lock->get()) {
                $lock->release();
            } else {
                $used++;
            }
        }

        return $used;
    }

    private static function key(OdooConnection $connection, int $slot): string
    {
        return "odoo:sync:{$connection->id}:slot:{$slot}";
    }
}
