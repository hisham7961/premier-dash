<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\VerifySyncCompleteness;
use App\Models\SyncRun;
use App\Models\User;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A trigger endpoint says "queued" only for a job the queue actually took.
 *
 * All three trigger endpoints dispatch a `ShouldBeUnique` job, and
 * `PendingDispatch::shouldDispatch()` drops such a job in silence when its lock is already
 * held — no exception, no return value. The endpoints used to create the `SyncRun` row, write
 * the audit entry and answer `202 {"queued": true}` before dispatching, so a held lock produced
 * an owner who had been told their run was queued, an audit trail that said so, nothing running,
 * and — because the row is what `busy()` reads — a 409 on every later sync of that connection
 * until the 45-minute stale sweep closed a run that never started.
 *
 * The lock is held here the way a killed worker leaves it: taken by `UniqueLock` and never
 * released. `uniqueFor()` now bounds how long that can last (see `UniqueLockExpiryTest` and
 * `tests/Architecture/UniqueJobExpiryTest.php`), which is the other half of the same defect;
 * this is about what the endpoint says while it is held.
 */
final class SyncTriggerHonestyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seedPermissions();
        $admin = $this->userWith(
            [Permissions::ADMIN_MANAGE_ODOO, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [],
            isOwner: true,
        );
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }

    #[Test]
    public function discover_does_not_report_queued_when_the_job_was_dropped(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->admin();

        self::assertTrue(
            (new UniqueLock(Cache::driver()))->acquire(new RefreshOdooCapabilities($connection->id)),
            'the orphaned lock a killed worker leaves behind has to be takeable for this to be the case under test',
        );

        Queue::fake();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/admin/sync/discover', ['connection_id' => $connection->id]);

        Queue::assertNothingPushed();

        $response->assertStatus(409)->assertJsonPath('error', 'sync_lock_held');
        self::assertNotSame(true, $response->json('data.queued'), 'nothing was queued, so nothing may say it was');

        self::assertSame(0, SyncRun::query()->count(),
            'a run row for a job that was never queued is what locks the connection out of every later sync');
        self::assertSame(
            [],
            DB::table('audit_logs')->where('action', 'admin.sync_discovery_refreshed')->pluck('action')->all(),
            'the audit trail may not record a discovery that did not happen',
        );
    }

    #[Test]
    public function verify_does_not_report_queued_when_the_job_was_dropped(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->admin();

        (new UniqueLock(Cache::driver()))->acquire(new VerifySyncCompleteness($connection->id));

        Queue::fake();

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/sync/verify', [
            'connection_id' => $connection->id,
            'confirm' => true,
        ]);

        Queue::assertNothingPushed();

        $response->assertStatus(409)->assertJsonPath('error', 'sync_lock_held');
        self::assertSame(0, SyncRun::query()->count());
        self::assertSame(
            [],
            DB::table('audit_logs')->where('action', 'admin.sync_verification_requested')->pluck('action')->all(),
        );
    }

    #[Test]
    public function a_run_does_not_report_queued_when_the_cycle_was_dropped(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->admin();

        // The lock the cycle itself takes, for the same step set the request below asks for.
        (new UniqueLock(Cache::driver()))->acquire(new RunOdooSyncCycle($connection->id));

        Queue::fake();

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', [
            'connection_id' => $connection->id,
            'mode' => 'incremental',
        ]);

        Queue::assertNothingPushed();

        $response->assertStatus(409)->assertJsonPath('error', 'sync_lock_held');
        self::assertSame(0, SyncRun::query()->count());
        self::assertSame(
            [],
            DB::table('audit_logs')->where('action', 'admin.sync_triggered')->pluck('action')->all(),
        );
    }

    #[Test]
    public function a_trigger_whose_job_was_taken_still_answers_queued(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->admin();

        Queue::fake();

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/sync/discover', ['connection_id' => $connection->id])
            ->assertStatus(202)
            ->assertJsonPath('data.queued', true);

        Queue::assertPushed(RefreshOdooCapabilities::class);

        self::assertSame(1, SyncRun::query()->where('mode', 'discovery')->count());
        self::assertSame(
            1,
            DB::table('audit_logs')->where('action', 'admin.sync_discovery_refreshed')->count(),
        );
    }

    /**
     * The other half: a lock that cannot expire makes the dishonest 202 permanent rather than
     * temporary, so the declaration is asserted here too, beside the behaviour it bounds.
     */
    #[Test]
    public function both_trigger_jobs_bound_how_long_their_lock_can_be_held(): void
    {
        foreach ([new RefreshOdooCapabilities(1), new VerifySyncCompleteness(1)] as $job) {
            self::assertTrue(method_exists($job, 'uniqueFor'),
                $job::class.' must declare uniqueFor(), or UniqueLock::acquire() takes its key with no expiry at all');
            self::assertGreaterThanOrEqual($job->timeout, $job->uniqueFor(),
                $job::class.' must hold its lock at least as long as it may run');
        }
    }
}
