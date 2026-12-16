<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Models\OdooConnection;
use Illuminate\Support\Facades\Log;

/**
 * Which queue an Odoo account's synchronisation runs on.
 *
 * V3 §14 asks for "per-connection scheduling, queue isolation, and rate controls", and for one
 * failed connection not to stop the others. The failure case was handled when the scheduler
 * learned to fan out; the *slow* case was not. Every sync job went to the literal queue `sync`,
 * which `config/horizon.php` runs with `maxProcesses: 1` — one worker, deliberately, so that
 * "a single Odoo connection should not be hit by several workers at once". That reasoning held
 * exactly as long as there was one connection.
 *
 * With two, the single worker is the thing that starves them. A cycle is a `Bus::chain` of 29
 * steps, each with a 1800-second timeout, so a second account's cycle sits behind the whole of
 * the first account's chain — up to fourteen hours of it in the worst case — while its own
 * `sale.order` checkpoint wants to run every sixty seconds. Nothing reported the wait: the
 * cycle had been queued, so the Integration Center said queued, and the account's data went
 * stale on the dashboard with no explanation anywhere.
 *
 * A lane is this account's queue. Horizon reads every lane, so two accounts on two lanes get a
 * worker each and neither waits on the other, while the chain inside one lane keeps a single
 * account's steps strictly in order — which is the part the single worker was right about.
 *
 * The one rule that matters here: **a lane must be a queue a worker actually reads**. A job
 * parked on a queue no supervisor is listening to is a job that never runs and never fails,
 * which is the worst of the three outcomes. So the lane list is checked against Horizon's own
 * configuration by `Tests\Architecture\SyncLaneTest`, and `for()` refuses to hand back a lane
 * that is not in it.
 */
final class SyncLane
{
    /**
     * The lanes an account may be assigned to, in assignment order.
     *
     * Four, which is past the number of separate Odoo accounts this platform was asked to
     * carry. A fifth account shares a lane — see `isShared()`, which is reported rather than
     * hidden.
     *
     * @var list<string>
     */
    public const LANES = ['sync', 'sync-2', 'sync-3', 'sync-4'];

    /** The lane used when an account has none, and the one `sync` meant before lanes existed. */
    public const DEFAULT = 'sync';

    /**
     * The queues `supervisor-sync` is configured to read.
     *
     * @return list<string>
     */
    public static function configured(): array
    {
        /** @var list<string> $queues */
        $queues = array_values((array) config('horizon.defaults.supervisor-sync.queue', [self::DEFAULT]));

        return $queues;
    }

    /** Whether a lane is one a worker reads. */
    public static function isKnown(string $lane): bool
    {
        return in_array($lane, self::LANES, true);
    }

    /**
     * The lane this account's jobs belong on.
     *
     * Falls back to the default rather than trusting an unknown value: a column edited by hand
     * to `sync-9` would otherwise send every job to a queue nothing reads.
     */
    public static function for(OdooConnection $connection): string
    {
        $lane = (string) ($connection->sync_queue ?? '');

        if ($lane === '' || ! self::isKnown($lane)) {
            if ($lane !== '') {
                Log::channel('odoo')->warning('sync.unknown_lane', [
                    'connection_id' => $connection->id,
                    'lane' => $lane,
                    'using' => self::DEFAULT,
                ]);
            }

            return self::DEFAULT;
        }

        return $lane;
    }

    /**
     * The lane for an account known only by its id.
     *
     * Deliberately not cached between calls. A cycle builds 29 step jobs at once and each one
     * asks, so a static memo is tempting — but a queue worker is a long-lived process, and a
     * memo there would keep handing out a lane the account no longer has. Twenty-nine indexed
     * lookups by primary key, once per cycle dispatch, against a read that goes on to take
     * minutes: measured against the suite, the difference did not show.
     */
    public static function forId(int $connectionId): string
    {
        $connection = OdooConnection::query()->find($connectionId);

        return $connection === null ? self::DEFAULT : self::for($connection);
    }

    /**
     * Give this account the emptiest lane and record it.
     *
     * Assigned rather than typed: the owner should not have to know what a queue is, and a
     * free-text queue name is the one mistake that makes jobs vanish silently.
     */
    public static function assign(OdooConnection $connection): string
    {
        $taken = self::occupancy();
        unset($taken[self::for($connection)][$connection->id]);

        $emptiest = self::DEFAULT;
        $fewest = PHP_INT_MAX;

        foreach (self::LANES as $lane) {
            $count = count($taken[$lane] ?? []);

            if ($count < $fewest) {
                $fewest = $count;
                $emptiest = $lane;
            }
        }

        $connection->forceFill(['sync_queue' => $emptiest])->save();

        return $emptiest;
    }

    /**
     * Which accounts are on which lane.
     *
     * Keyed lane → [connection id => connection name], every lane present even when empty, so
     * a caller can show the lanes that are free.
     *
     * @return array<string, array<int, string>>
     */
    public static function occupancy(): array
    {
        $lanes = array_fill_keys(self::LANES, []);

        foreach (OdooConnection::query()->orderBy('id')->get() as $connection) {
            $lanes[self::for($connection)][$connection->id] = (string) $connection->name;
        }

        return $lanes;
    }

    /** Whether this account shares its lane, and therefore its worker, with another. */
    public static function isShared(OdooConnection $connection): bool
    {
        return count(self::occupancy()[self::for($connection)] ?? []) > 1;
    }
}
