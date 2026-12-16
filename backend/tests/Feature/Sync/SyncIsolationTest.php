<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Domain\Sync\ConnectionConcurrency;
use App\Domain\Sync\SyncLane;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\RunPostSyncPasses;
use App\Jobs\SyncOdooStep;
use App\Jobs\VerifySyncCompleteness;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Per-account queue lanes, cadence and concurrency — V3 §14.
 *
 * §14 asks for "per-connection scheduling, queue isolation, and rate controls", and for one
 * failed connection not to stop the others. The failure case was fixed when the scheduler
 * learned to fan out. These are the other three, each of which was a control that existed on
 * screen and governed nothing underneath:
 *
 *  1. **Queue isolation.** Every sync job went to the literal queue `sync`, which Horizon ran
 *     with one worker process, so a second account's cycle waited behind the whole of the
 *     first account's chain of 29 steps at up to 1800 seconds each.
 *  2. **Per-connection scheduling.** `sync_checkpoints.interval_seconds` had no writer in the
 *     entire codebase, and the connection carried no cadence of its own.
 *  3. **Rate controls.** `odoo_connections.max_concurrency` was validated, stored, displayed —
 *     and read by nothing.
 */
final class SyncIsolationTest extends TestCase
{
    use RefreshDatabase;

    // ── Queue isolation ───────────────────────────────────────────────────────────────

    #[Test]
    public function two_accounts_do_not_share_a_lane(): void
    {
        [$alpha] = $this->seedCompanies();
        SyncLane::assign($alpha);
        $beta = SyncLane::assign($this->secondConnection());

        self::assertNotSame(
            SyncLane::for($alpha->fresh()),
            $beta,
            'two accounts on one lane are two accounts taking turns at one worker',
        );
    }

    #[Test]
    public function a_cycle_and_its_steps_run_on_the_accounts_own_lane(): void
    {
        [$alpha] = $this->seedCompanies();
        $beta = $this->secondConnection();
        SyncLane::assign($alpha);
        SyncLane::assign($beta);

        $alphaLane = SyncLane::for($alpha->fresh());
        $betaLane = SyncLane::for($beta->fresh());

        self::assertSame($alphaLane, (new RunOdooSyncCycle($alpha->id))->queue);
        self::assertSame($alphaLane, (new SyncOdooStep($alpha->id, 'partners'))->queue);
        self::assertSame($alphaLane, (new RefreshOdooCapabilities($alpha->id))->queue);
        self::assertSame($alphaLane, (new VerifySyncCompleteness($alpha->id))->queue);

        self::assertSame($betaLane, (new RunOdooSyncCycle($beta->id))->queue);
        self::assertSame($betaLane, (new SyncOdooStep($beta->id, 'partners'))->queue);
    }

    #[Test]
    public function the_chained_steps_of_a_cycle_stay_on_the_accounts_lane(): void
    {
        [$alpha] = $this->seedCompanies();
        $beta = $this->secondConnection();
        SyncLane::assign($alpha);
        SyncLane::assign($beta);

        $betaLane = SyncLane::for($beta->fresh());
        self::assertNotSame(
            SyncLane::for($alpha->fresh()),
            $betaLane,
            'the two accounts should be on different lanes before this proves anything',
        );

        Bus::fake();
        (new RunOdooSyncCycle($beta->id, ['partners'], 'incremental', false))->handle();

        // The chain carries the lane, not only the first job: a chain dispatched onto `sync`
        // would put every one of the 29 steps back on the shared queue.
        Bus::assertChained([SyncOdooStep::class, RunPostSyncPasses::class]);
        Bus::assertDispatched(SyncOdooStep::class, fn (SyncOdooStep $job): bool => $job->queue === $betaLane);
    }

    #[Test]
    public function an_unknown_lane_falls_back_to_one_a_worker_reads(): void
    {
        [$connection] = $this->seedCompanies();

        // A column edited by hand, or left over from a lane list that has since shrunk. A job
        // parked on a queue no supervisor reads neither runs nor fails, which is the worst of
        // the three outcomes, so the unknown name is not trusted.
        $connection->forceFill(['sync_queue' => 'sync-99'])->save();

        self::assertSame(SyncLane::DEFAULT, SyncLane::for($connection->fresh()));
        self::assertContains(SyncLane::for($connection->fresh()), SyncLane::configured());
    }

    #[Test]
    public function every_lane_a_connection_can_be_given_is_a_queue_a_worker_reads(): void
    {
        // The invariant the whole lane idea rests on. Asserted here as well as in the
        // architecture suite because this is the file that assigns them.
        foreach (SyncLane::LANES as $lane) {
            self::assertContains($lane, SyncLane::configured(), "no Horizon supervisor reads [{$lane}]");
        }

        self::assertGreaterThanOrEqual(
            count(SyncLane::LANES),
            (int) config('horizon.defaults.supervisor-sync.maxProcesses'),
            'four lanes with fewer than four processes is still accounts queueing behind accounts',
        );
    }

    #[Test]
    public function an_added_account_is_given_a_lane_of_its_own(): void
    {
        [$alpha] = $this->seedCompanies();
        SyncLane::assign($alpha);

        // The host guard is the first thing the endpoint does, and it is tested in its own
        // right in `ConnectionRetentionTest`; here the host just has to get past it.
        config(['odoo.allowed_hosts' => ['second.odoo.example'], 'odoo.resolve_dns' => false]);

        $response = $this->actingAs($this->admin())->postJson('/api/v1/admin/odoo', [
            'name' => 'Second account',
            'base_url' => 'https://second.odoo.example',
        ])->assertCreated();

        self::assertNotSame(
            SyncLane::for($alpha->fresh()),
            $response->json('data.sync.lane'),
            'an account added through the Integration Center gets its own worker, not a queue position',
        );
        self::assertFalse($response->json('data.sync.shares_lane'));
    }

    #[Test]
    public function sharing_a_lane_is_reported_rather_than_hidden(): void
    {
        [$alpha] = $this->seedCompanies();
        $beta = $this->secondConnection();

        // More accounts than lanes, or an owner who put two on one deliberately.
        $alpha->forceFill(['sync_queue' => 'sync-2'])->save();
        $beta->forceFill(['sync_queue' => 'sync-2'])->save();

        self::assertTrue(SyncLane::isShared($alpha->fresh()));
        self::assertTrue(SyncLane::isShared($beta->fresh()));

        $this->actingAs($this->admin())
            ->getJson("/api/v1/admin/odoo/{$alpha->id}")
            ->assertOk()
            ->assertJsonPath('data.sync.shares_lane', true)
            ->assertJsonPath('data.sync.lane', 'sync-2');
    }

    // ── Per-connection scheduling ─────────────────────────────────────────────────────

    #[Test]
    public function the_accounts_floor_slows_a_step_down_without_speeding_any_up(): void
    {
        [$connection] = $this->seedCompanies();

        // 60 seconds in configuration; the hottest model there is.
        $orders = $this->checkpoint($connection, 'sales_orders', 'sale.order');
        $products = $this->checkpoint($connection, 'products', 'product.product');

        self::assertSame(60, $orders->intervalSeconds());
        self::assertSame(600, $products->intervalSeconds());

        $connection->forceFill(['min_sync_interval_seconds' => 900])->save();

        // Re-read, as any request would: a checkpoint remembers the floor it was told once,
        // and the instances above were handed the connection as it stood before the change.
        $orders = $this->withConnection($orders->fresh(), $connection->fresh());
        $products = $this->withConnection($products->fresh(), $connection->fresh());

        self::assertSame(900, $orders->intervalSeconds(), 'the floor raises the hot model');
        self::assertSame(900, $products->intervalSeconds(), 'and the slow one, to the same floor');
    }

    #[Test]
    public function a_floor_below_the_model_interval_changes_nothing(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['min_sync_interval_seconds' => 120])->save();

        $products = $this->withConnection(
            $this->checkpoint($connection, 'products', 'product.product'),
            $connection->fresh(),
        );

        // A floor is "never more often than", not "check this often": it cannot make the
        // platform read product data every two minutes.
        self::assertSame(600, $products->intervalSeconds());
    }

    #[Test]
    public function one_accounts_cadence_is_not_another_accounts(): void
    {
        [$alpha] = $this->seedCompanies();
        $beta = $this->secondConnection();

        $alpha->forceFill(['min_sync_interval_seconds' => 3600])->save();

        $alphaOrders = $this->withConnection($this->checkpoint($alpha, 'sales_orders', 'sale.order'), $alpha->fresh());
        $betaOrders = $this->withConnection($this->checkpoint($beta, 'sales_orders', 'sale.order'), $beta->fresh());

        self::assertSame(3600, $alphaOrders->intervalSeconds());
        self::assertSame(60, $betaOrders->intervalSeconds());
    }

    #[Test]
    public function the_per_step_override_outranks_the_floor(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['min_sync_interval_seconds' => 3600])->save();

        $orders = $this->checkpoint($connection, 'sales_orders', 'sale.order');
        $orders->forceFill(['interval_seconds' => 300])->save();
        $orders = $this->withConnection($orders, $connection->fresh());

        // The most specific statement wins: this model, on this account, at this cadence.
        self::assertSame(300, $orders->intervalSeconds());
    }

    #[Test]
    public function the_cadence_override_can_finally_be_written(): void
    {
        [$connection] = $this->seedCompanies();
        $this->checkpoint($connection, 'sales_orders', 'sale.order');

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/sync/cadence', ['step_key' => 'sales_orders', 'interval_seconds' => 1200])
            ->assertOk()
            ->assertJsonPath('data.interval_override_seconds', 1200)
            ->assertJsonPath('data.interval_seconds', 1200)
            ->assertJsonPath('data.interval_source', 'override');

        self::assertSame(1200, (int) SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', 'sales_orders')
            ->value('interval_seconds'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.sync_cadence_changed']);
    }

    #[Test]
    public function clearing_the_override_returns_the_step_to_its_model_interval(): void
    {
        [$connection] = $this->seedCompanies();
        $this->checkpoint($connection, 'sales_orders', 'sale.order')->forceFill(['interval_seconds' => 1200])->save();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/sync/cadence', ['step_key' => 'sales_orders', 'interval_seconds' => null])
            ->assertOk()
            ->assertJsonPath('data.interval_override_seconds', null)
            ->assertJsonPath('data.interval_seconds', 60)
            ->assertJsonPath('data.interval_source', 'model');
    }

    #[Test]
    public function the_status_page_says_where_each_interval_came_from(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['min_sync_interval_seconds' => 900])->save();
        $this->checkpoint($connection, 'sales_orders', 'sale.order');
        $this->checkpoint($connection, 'products', 'product.product')->forceFill(['interval_seconds' => 150])->save();

        $steps = collect($this->actingAs($this->admin())
            ->getJson('/api/v1/admin/sync/status')
            ->assertOk()
            ->json('data.steps'))->keyBy('step_key');

        self::assertSame('connection_floor', $steps['sales_orders']['interval_source']);
        self::assertSame(900, $steps['sales_orders']['interval_seconds']);
        self::assertNull($steps['sales_orders']['interval_override_seconds']);

        self::assertSame('override', $steps['products']['interval_source']);
        self::assertSame(150, $steps['products']['interval_seconds']);
    }

    #[Test]
    public function a_cadence_cannot_be_set_for_a_step_that_has_never_run(): void
    {
        $this->seedCompanies();

        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/sync/cadence', ['step_key' => 'sales_orders', 'interval_seconds' => 1200])
            ->assertStatus(422)
            ->assertJsonPath('error', 'step_has_never_run');
    }

    #[Test]
    public function a_cadence_faster_than_the_tightest_interval_is_refused(): void
    {
        [$connection] = $this->seedCompanies();
        $this->checkpoint($connection, 'sales_orders', 'sale.order');

        // Below 60 seconds the platform would ask Odoo for the same window again and again,
        // spending the owner's API budget to be told the same rows.
        $this->actingAs($this->admin())
            ->putJson('/api/v1/admin/sync/cadence', ['step_key' => 'sales_orders', 'interval_seconds' => 5])
            ->assertStatus(422)
            ->assertJsonValidationErrors('interval_seconds');
    }

    // ── Rate controls ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_second_job_on_a_busy_account_is_skipped_not_failed(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['max_concurrency' => 1, 'is_active' => true])->save();

        $held = ConnectionConcurrency::acquire($connection);
        self::assertNotNull($held, 'the only slot');

        // Skipped, deliberately: every sync job sets tries = 1, so releasing it back would
        // come round as attempt two and be dropped as max-attempts-exceeded — "the account is
        // busy" reported as "the step failed".
        (new SyncOdooStep($connection->id, 'partners'))->handle();

        $this->assertDatabaseCount('sync_jobs', 0);
        $held->release();
    }

    #[Test]
    public function the_slot_is_given_back_when_the_step_finishes(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['max_concurrency' => 1])->save();

        self::assertSame(0, ConnectionConcurrency::inUse($connection));

        $first = ConnectionConcurrency::acquire($connection);
        self::assertSame(1, ConnectionConcurrency::inUse($connection));
        self::assertNull(ConnectionConcurrency::acquire($connection), 'one slot means one');

        $first?->release();
        self::assertSame(0, ConnectionConcurrency::inUse($connection));
        self::assertNotNull(ConnectionConcurrency::acquire($connection));
    }

    #[Test]
    public function one_accounts_slots_are_not_anothers(): void
    {
        [$alpha] = $this->seedCompanies();
        $beta = $this->secondConnection();
        $alpha->forceFill(['max_concurrency' => 1])->save();
        $beta->forceFill(['max_concurrency' => 1])->save();

        $held = ConnectionConcurrency::acquire($alpha->fresh());
        self::assertNotNull($held);

        self::assertNotNull(
            ConnectionConcurrency::acquire($beta->fresh()),
            'a busy account must not stop a different account from being read',
        );
    }

    #[Test]
    public function the_slot_count_is_clamped_to_what_the_endpoint_allows(): void
    {
        [$connection] = $this->seedCompanies();

        foreach ([[0, 1], [1, 1], [4, 4], [8, 8], [99, 8]] as [$stored, $expected]) {
            $connection->forceFill(['max_concurrency' => $stored])->save();
            self::assertSame($expected, ConnectionConcurrency::slots($connection->fresh()));
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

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

    private function secondConnection(): OdooConnection
    {
        return OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second.odoo.com',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);
    }

    /** A checkpoint that already knows its account, the way every real caller hands it over. */
    private function withConnection(SyncCheckpoint $checkpoint, OdooConnection $connection): SyncCheckpoint
    {
        $checkpoint->setRelation('connection', $connection);

        return $checkpoint;
    }

    private function checkpoint(OdooConnection $connection, string $stepKey, string $model): SyncCheckpoint
    {
        return SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id,
            'step_key' => $stepKey,
            'model' => $model,
            'consecutive_failures' => 0,
            'backfill_complete' => false,
            'total_records' => 0,
        ]);
    }
}
