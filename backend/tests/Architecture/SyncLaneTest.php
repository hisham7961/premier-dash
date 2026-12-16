<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Sync\SyncLane;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A lane must be a queue a worker reads.
 *
 * Per-account queue lanes let two Odoo accounts synchronise without queueing behind one
 * another, and they rest on one thing being true: every lane `SyncLane` can assign appears in
 * the queue list of a Horizon supervisor. A job dispatched to a queue no supervisor reads does
 * not run, does not fail, and does not appear as failed — it simply waits forever while the
 * Integration Center reports it as queued. That is the worst of the available outcomes, and it
 * would be produced by nothing more than adding a lane here and forgetting to add it there.
 *
 * So the two lists are tied together by a test rather than by a comment.
 */
final class SyncLaneTest extends TestCase
{
    #[Test]
    public function every_lane_appears_in_a_supervisors_queue_list(): void
    {
        $read = [];

        /** @var array<string, array<string, mixed>> $supervisors */
        $supervisors = (array) config('horizon.defaults', []);

        foreach ($supervisors as $name => $supervisor) {
            foreach ((array) ($supervisor['queue'] ?? []) as $queue) {
                $read[(string) $queue] = $name;
            }
        }

        foreach (SyncLane::LANES as $lane) {
            self::assertArrayHasKey(
                $lane,
                $read,
                "SyncLane can assign [{$lane}] but no Horizon supervisor reads it, so a job sent "
                .'there would never run and never fail',
            );
        }
    }

    #[Test]
    public function the_sync_supervisor_has_a_process_for_every_lane(): void
    {
        self::assertGreaterThanOrEqual(
            count(SyncLane::LANES),
            (int) config('horizon.defaults.supervisor-sync.maxProcesses'),
            'lanes without processes to work them are still accounts waiting behind accounts',
        );
    }

    #[Test]
    public function every_lane_has_a_long_wait_threshold(): void
    {
        // A cycle is a chain of 29 steps at up to 1800 seconds each, so a wait of minutes on a
        // sync queue is normal and must not page anyone. Horizon's default threshold is 60
        // seconds; a lane missing from this list would alert on every initial import.
        $waits = (array) config('horizon.waits', []);

        foreach (SyncLane::LANES as $lane) {
            self::assertArrayHasKey("redis:{$lane}", $waits, "lane [{$lane}] would alert on a normal long read");
        }
    }

    #[Test]
    public function the_default_lane_is_the_queue_the_platform_already_used(): void
    {
        // Every job queued before lanes existed went to `sync`, and a connection whose lane
        // column is null reads as the default. If that default were renamed, the work in
        // flight at the moment of deployment would be stranded.
        self::assertSame('sync', SyncLane::DEFAULT);
        self::assertSame('sync', SyncLane::LANES[0]);
    }
}
