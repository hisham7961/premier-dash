<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Sync\SyncLane;
use Laravel\Horizon\ProvisioningPlan;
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
        // Asserted on the MERGED plan, not on `horizon.defaults`.
        //
        // Horizon merges `environments.<env>` over `defaults` supervisor by supervisor
        // (ProvisioningPlan::applyDefaultOptions), so the defaults block is not what any
        // deployment runs. This test read `horizon.defaults.supervisor-sync.maxProcesses` and
        // was green on 4 while every environment block set the same key to 1 — four lanes, one
        // process, and three accounts whose jobs sat in Redis reporting `queued` for ever.
        //
        // `ProvisioningPlan::get('master')->parsed` is what Horizon provisions, which is the
        // only thing worth asserting on.
        $plan = ProvisioningPlan::get('master');
        $checked = [];

        foreach ($plan->parsed as $environment => $supervisors) {
            if (! isset($supervisors['supervisor-sync'])) {
                continue;
            }

            $checked[] = $environment;

            self::assertGreaterThanOrEqual(
                count(SyncLane::LANES),
                (int) $supervisors['supervisor-sync']->maxProcesses,
                "[{$environment}] provisions supervisor-sync with fewer processes than there are "
                .'lanes; lanes without processes to work them are still accounts waiting behind '
                .'accounts, and Horizon reports neither a failure nor a stall',
            );
        }

        self::assertContains('production', $checked, 'the merged plan declares no production environment');
        self::assertGreaterThanOrEqual(
            count(SyncLane::LANES),
            (int) config('horizon.defaults.supervisor-sync.maxProcesses'),
            'and the defaults an unnamed environment falls back to',
        );
    }

    #[Test]
    public function every_environment_that_names_the_sync_supervisor_reads_every_lane(): void
    {
        // The other half of the merge: an environment block that narrowed `queue` would strand
        // the lanes it dropped just as completely as too few processes does.
        foreach (ProvisioningPlan::get('master')->parsed as $environment => $supervisors) {
            if (! isset($supervisors['supervisor-sync'])) {
                continue;
            }

            // SupervisorOptions keeps the queue list as one comma-joined string.
            $queues = array_map(trim(...), explode(',', implode(',', (array) $supervisors['supervisor-sync']->queue)));

            foreach (SyncLane::LANES as $lane) {
                self::assertContains($lane, $queues, "[{$environment}] does not read lane [{$lane}]");
            }
        }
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
