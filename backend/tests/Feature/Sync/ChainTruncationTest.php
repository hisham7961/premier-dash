<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\SyncRun;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\UniqueJobSkipped;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A chain link that cannot be queued must be reported, not dropped.
 *
 * `Bus::chain()` hands each link to the `dispatch()` helper. `PendingDispatch::shouldDispatch()`
 * drops a `ShouldBeUnique` job whose lock is already held — and with it the `$chained` remainder
 * the job was carrying — without raising anything the chain's `catch()` can see. So a cycle
 * whose middle step is locked loses its whole tail in silence: PostSyncPasses never runs, the
 * location tree, brand assignment and denormalised dates are not rebuilt, and an
 * owner-triggered SyncRun sits at `running` with nothing queued, which makes
 * `SyncController::busy()` answer 409 `sync_in_progress` to every further sync, discover or
 * verify until the 45-minute sweep.
 *
 * The existing `Bus::assertChained` tests (`SyncIsolationTest`, `Odoo19SyncCompatibilityTest`)
 * prove composition, which is a different claim: they pass while the real chain truncates,
 * because `Bus::fake()` replaces the dispatcher that does the dropping. This one dispatches the
 * real chain.
 */
final class ChainTruncationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_chain_dropped_because_a_step_lock_is_held_is_reported_as_a_failure(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['is_active' => true, 'max_concurrency' => 2])->save();

        config(['queue.default' => 'sync']);

        $processed = [];
        Event::listen(JobProcessed::class, static function (JobProcessed $event) use (&$processed): void {
            $processed[] = $event->job->resolveName();
        });

        // Somebody else is already reading `currencies` for this account.
        $held = new SyncOdooStep($connection->id, 'currencies', 'incremental');
        self::assertTrue((new UniqueLock(Cache::driver()))->acquire($held), 'the lock must start out held');

        $run = SyncRun::query()->create([
            'odoo_connection_id' => $connection->id,
            'status' => 'queued',
            'mode' => 'incremental',
            'scope' => 'all',
            'steps' => ['companies', 'currencies'],
            'steps_total' => 2,
            'steps_done' => 0,
            'steps_failed' => 0,
        ]);

        // The real production path: the cycle job builds and dispatches its own chain, with
        // no Bus::fake() in the way, so PendingDispatch is the thing deciding.
        (new RunOdooSyncCycle(
            connectionId: $connection->id,
            stepKeys: ['companies', 'currencies'],
            mode: 'incremental',
            onlyDue: false,
            failedOnly: false,
            syncRunId: $run->id,
        ))->handle();

        $run->refresh();

        // Either the tail ran, or the run says it did not. What must never happen is a run left
        // `running` with nothing queued and nothing said.
        if (! in_array(RunPostSyncPasses::class, $processed, true)) {
            self::assertSame(
                'failed',
                $run->status,
                'the chain was truncated and the run still reports '.$run->status
                .'; processed: '.json_encode($processed),
            );
            self::assertNotNull($run->finished_at);
        }

        self::assertNotContains($run->status, SyncRun::ACTIVE);
    }

    #[Test]
    public function the_cycles_own_handler_installs_the_watch(): void
    {
        // The listener has to exist in every process that can dispatch a link: the one that
        // starts the chain, and every worker that finishes a link and dispatches the next.
        [$connection] = $this->seedCompanies();

        self::assertFalse(Event::hasListeners(UniqueJobSkipped::class));

        Bus::fake();
        (new RunOdooSyncCycle($connection->id, ['companies'], 'incremental', false))->handle();

        self::assertTrue(Event::hasListeners(UniqueJobSkipped::class));
    }

    #[Test]
    public function a_step_handler_installs_the_watch_before_dispatching_the_next_link(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['max_concurrency' => 1])->save();

        self::assertFalse(Event::hasListeners(UniqueJobSkipped::class));

        // Even the busy-account early return installs it: the next link is dispatched after
        // handle() returns either way.
        (new SyncOdooStep($connection->id, 'companies'))->handle();

        self::assertTrue(Event::hasListeners(UniqueJobSkipped::class));
    }

    #[Test]
    public function a_dropped_job_with_no_run_behind_it_closes_nothing(): void
    {
        // The scheduled fan-out dispatches cycles with no SyncRun, and two ticks colliding on
        // one account is the normal, correct behaviour of a unique job. It must stay quiet
        // about runs it knows nothing about.
        [$connection] = $this->seedCompanies();

        $run = SyncRun::query()->create([
            'odoo_connection_id' => $connection->id,
            'status' => 'running',
            'mode' => 'incremental',
            'scope' => 'all',
            'steps' => ['companies'],
            'steps_total' => 1,
            'steps_done' => 0,
            'steps_failed' => 0,
        ]);

        RunOdooSyncCycle::watchForDroppedChainLinks();

        Event::dispatch(new UniqueJobSkipped(
            new SyncOdooStep($connection->id, 'companies'),
        ));

        self::assertSame('running', $run->refresh()->status);
    }
}
