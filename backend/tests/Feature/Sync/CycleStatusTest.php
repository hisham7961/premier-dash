<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\ConnectionConcurrency;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A cycle's status must follow what ran, not only what failed.
 *
 * `RunPostSyncPasses` derived the status from `steps_failed` alone. `SyncOdooStep` has two
 * paths that return without touching either counter — the account had no free concurrency slot,
 * and the connection was deactivated mid-flight — so a cycle in which every single step took one
 * of them arrived with steps_failed = 0, steps_done = 0, and was written `succeeded`.
 *
 * The Integration Center then shows a green cycle for a read in which not one record was
 * touched, above figures the reader takes to be freshly confirmed. Both paths are on the default
 * route: `routes/console.php` fans a cycle out every minute for every active account, and slots
 * are clamped to at least one, so a manual run started while a scheduled cycle is mid-flight is
 * all it takes.
 */
final class CycleStatusTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<string> $steps */
    private function newRun(int $connectionId, array $steps): SyncRun
    {
        return SyncRun::query()->create([
            'odoo_connection_id' => $connectionId,
            'status' => 'queued',
            'mode' => 'incremental',
            'scope' => 'all',
            'steps' => $steps,
            'steps_total' => count($steps),
            'steps_done' => 0,
            'steps_failed' => 0,
        ]);
    }

    #[Test]
    public function a_cycle_in_which_every_step_was_skipped_does_not_report_success(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['max_concurrency' => 1, 'is_active' => true])->save();

        $run = $this->newRun($connection->id, ['companies', 'currencies', 'partners']);

        // The account's only slot, held across the whole chain — a manual run started while
        // the scheduled cycle is mid-flight.
        $held = ConnectionConcurrency::acquire($connection);
        self::assertNotNull($held, 'the only slot');

        foreach (['companies', 'currencies', 'partners'] as $step) {
            (new SyncOdooStep($connection->id, $step, 'incremental', $run->id))->handle();
        }

        (new RunPostSyncPasses($connection->id, $run->id))->handle();
        $held->release();

        $run->refresh();

        self::assertSame(0, (int) $run->steps_done);
        self::assertSame(0, SyncJob::query()->count(), 'no step ran at all');
        self::assertNotSame('succeeded', $run->status);
        self::assertSame('failed', $run->status);
    }

    #[Test]
    public function a_cycle_on_a_connection_deactivated_mid_flight_does_not_report_success(): void
    {
        // The second route to the same arm, and the one no slot is involved in.
        [$connection] = $this->seedCompanies();

        $run = $this->newRun($connection->id, ['companies', 'currencies']);
        $run->forceFill(['status' => 'running'])->save();

        $connection->forceFill(['is_active' => false])->save();

        foreach (['companies', 'currencies'] as $step) {
            (new SyncOdooStep($connection->id, $step, 'incremental', $run->id))->handle();
        }

        $connection->forceFill(['is_active' => true])->save();
        (new RunPostSyncPasses($connection->id, $run->id))->handle();

        $run->refresh();

        self::assertSame(0, (int) $run->steps_done);
        self::assertSame('failed', $run->status);
    }

    #[Test]
    public function a_cycle_in_which_some_steps_were_skipped_reports_partial(): void
    {
        // Not every-or-nothing: one step ran and two did not is neither a success nor a total
        // failure, and `steps_failed` alone cannot tell the difference.
        [$connection] = $this->seedCompanies();

        $run = $this->newRun($connection->id, ['companies', 'currencies', 'partners']);
        SyncRun::query()->whereKey($run->id)->update(['steps_done' => 1, 'steps_failed' => 0]);

        (new RunPostSyncPasses($connection->id, $run->id))->handle();

        self::assertSame('partial', $run->refresh()->status);
    }

    #[Test]
    public function a_cycle_whose_every_step_ran_cleanly_still_reports_success(): void
    {
        // The arm the fix must not take away.
        [$connection] = $this->seedCompanies();

        $run = $this->newRun($connection->id, ['companies', 'currencies']);
        SyncRun::query()->whereKey($run->id)->update(['steps_done' => 2, 'steps_failed' => 0]);

        (new RunPostSyncPasses($connection->id, $run->id))->handle();

        self::assertSame('succeeded', $run->refresh()->status);
    }

    #[Test]
    public function a_cycle_with_no_steps_to_run_is_untouched_by_the_step_count_arm(): void
    {
        // `RunOdooSyncCycle` closes a cycle with steps_total = 0 when nothing was due, which
        // is a real success — nothing needed reading. The arm must key on steps_total > 0.
        [$connection] = $this->seedCompanies();

        $run = $this->newRun($connection->id, []);

        (new RunPostSyncPasses($connection->id, $run->id))->handle();

        self::assertSame('succeeded', $run->refresh()->status);
    }
}
