<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Sync\CompletenessVerifier;
use App\Domain\Sync\SyncCursors;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RefreshOdooCapabilities;
use App\Jobs\RunOdooSyncCycle;
use App\Jobs\VerifySyncCompleteness;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use App\Models\SyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * Data completeness: a sync that reports success must not be mistaken for a complete import.
 *
 * Everything here runs against {@see TableOdooProvider}, a stand-in that holds "what Odoo has"
 * as tables and answers the JSON-2 shapes the engine sends. It proves the engine's behaviour;
 * it says nothing about the owner's real database, which this environment never contacts.
 */
final class DataCompletenessTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $this->first, $this->second] = $this->seedCompanies();
        // A live account, set up: the preflight refuses to queue a cycle for one that is not, so
        // a test driving the real path has to be the account a real owner would have.
        $this->connection = $this->readyToSynchronise($connection);
    }

    // ── Full imports versus incremental runs ───────────────────────────────────────────

    #[Test]
    public function a_first_full_historical_import_is_recorded_as_complete(): void
    {
        $provider = $this->odoo(partners: 5);

        $job = (new SyncRunner($this->connection, $provider))->run('partners', 'initial');

        self::assertSame('succeeded', $job->status);
        self::assertSame(5, $this->mirrored('partners'));

        $checkpoint = $this->checkpoint('partners');
        self::assertTrue($checkpoint->backfill_complete);
        self::assertNotNull($checkpoint->full_import_completed_at);
        self::assertSame('json2', $checkpoint->full_import_provider);
        self::assertSame('initial', $checkpoint->full_import_mode);
    }

    #[Test]
    public function an_incremental_run_is_never_recorded_as_a_full_import(): void
    {
        $job = (new SyncRunner($this->connection, $this->odoo(partners: 3)))->run('partners', 'incremental');

        self::assertSame('succeeded', $job->status);
        self::assertNull($this->checkpoint('partners')->full_import_completed_at);
        self::assertFalse($this->checkpoint('partners')->backfill_complete);
    }

    #[Test]
    public function a_page_limited_import_is_partial_and_moves_nothing(): void
    {
        // Five records, two to a page, one page allowed: the read stops with three unread.
        $provider = $this->odoo(partners: 5);

        $job = (new SyncRunner($this->connection, $provider))->run('partners', 'initial', pageLimit: 1);

        self::assertSame('partial', $job->status);
        self::assertTrue($job->truncated);
        self::assertSame(2, $this->mirrored('partners'));

        $checkpoint = $this->checkpoint('partners');
        self::assertNull($checkpoint->cursor_write_date, 'A truncated read must not move the cursor past the records it never reached.');
        self::assertFalse($checkpoint->backfill_complete);
        self::assertNull($checkpoint->full_import_completed_at);

        // So the next incremental run still reads from the beginning and loses nothing.
        (new SyncRunner($this->connection, $provider))->run('partners', 'incremental');
        self::assertSame(5, $this->mirrored('partners'));
    }

    #[Test]
    public function a_cursor_left_by_the_demo_dataset_hides_older_live_records_until_it_is_reset(): void
    {
        // The state a provider switch used to leave behind: the demo run's cursor and its
        // completeness flags, sitting on a checkpoint the live server now inherits.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id, 'step_key' => 'partners', 'model' => 'res.partner',
            'company_id' => null, 'cursor_write_date' => CarbonImmutable::parse('2026-12-01 00:00:00'),
            'last_success_at' => CarbonImmutable::parse('2026-12-01 00:00:00'),
            'backfill_complete' => true, 'full_import_completed_at' => CarbonImmutable::parse('2026-12-01 00:00:00'),
            'full_import_provider' => 'mock', 'total_records' => 400,
        ]);
        $this->connection->forceFill(['initial_sync_completed_at' => now()])->save();

        // Every live record was last edited long before the demo run.
        $provider = $this->odoo(partners: 4, writeDate: '2025-03-01 08:00:00');

        $job = (new SyncRunner($this->connection, $provider))->run('partners', 'incremental');
        self::assertSame('succeeded', $job->status, 'The step reports success…');
        self::assertSame(0, $this->mirrored('partners'), '…and imports nothing: the root cause.');

        // What the switch now does: forget the cursors, keep every row.
        self::assertSame(1, SyncCursors::reset($this->connection));
        self::assertNull($this->connection->refresh()->initial_sync_completed_at);

        (new SyncRunner($this->connection, $provider))->run('partners', 'incremental');
        self::assertSame(4, $this->mirrored('partners'));
    }

    #[Test]
    public function the_provider_switch_resets_cursors_and_keeps_mirrored_rows(): void
    {
        $this->seedPermissions();
        (new SyncRunner($this->connection, $this->odoo(partners: 3)))->run('partners', 'initial');
        $this->connection->forceFill(['provider' => 'mock'])->save();
        $this->connection->setApiKey('table-test-key-not-real-000000000000');
        $this->connection->save();

        $admin = $this->userWithEverything();
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson("/api/v1/admin/odoo/{$this->connection->id}/provider", ['provider' => 'json2', 'acknowledge_demo_data_replaced' => true])
            ->assertOk();

        $checkpoint = $this->checkpoint('partners');
        self::assertNull($checkpoint->cursor_write_date);
        self::assertFalse($checkpoint->backfill_complete);
        self::assertNull($checkpoint->full_import_completed_at);
        self::assertSame(3, $this->mirrored('partners'), 'No mirrored row is touched.');
    }

    // ── Counting ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_re_read_is_counted_as_updates_and_the_unique_count_does_not_grow(): void
    {
        $provider = $this->odoo(partners: 3);

        $first = (new SyncRunner($this->connection, $provider))->run('partners', 'initial');
        $second = (new SyncRunner($this->connection, $provider))->run('partners', 'initial');

        self::assertSame([3, 0], [$first->records_inserted, $first->records_updated]);
        self::assertSame([0, 3], [$second->records_inserted, $second->records_updated]);
        self::assertSame(2, $first->pages_processed);

        // The cumulative write counter double counts; the mirror does not.
        self::assertSame(6, $this->checkpoint('partners')->total_records);
        self::assertSame(3, $this->mirrored('partners'));

        $status = $this->actingAs($this->admin())->getJson('/api/v1/admin/sync/status')->assertOk();
        $step = collect($status->json('data.steps'))->firstWhere('step_key', 'partners');
        self::assertSame(3, $step['unique_records']);
        self::assertSame(6, $step['records_written_total']);
        self::assertSame('full_import_complete', $step['coverage']);
    }

    #[Test]
    public function a_skipped_record_is_counted_and_named(): void
    {
        $provider = $this->odoo(partners: 2);
        (new SyncRunner($this->connection, $provider))->run('partners', 'initial');

        $provider->tables['sale.order'] = [
            $this->order(100, company: 1, partner: 10),
            // No currency: the mapper cannot place it on any report.
            [...$this->order(101, company: 1, partner: 10), 'currency_id' => false],
        ];

        $job = (new SyncRunner($this->connection, $provider))->run('sales_orders', 'initial');

        self::assertSame(1, $job->records_skipped);
        self::assertSame([101], $job->skipped_sample);
        self::assertSame(1, $this->mirrored('sales_orders'));
    }

    // ── Source-to-mirror verification ─────────────────────────────────────────────────

    #[Test]
    public function verification_names_missing_and_unexpected_records(): void
    {
        $provider = $this->odoo(partners: 5);

        // The mirror holds three of Odoo's five, from an incremental run, plus one row Odoo
        // does not have (left by the demo dataset).
        $only = new TableOdooProvider(['res.partner' => array_slice($provider->tables['res.partner'], 0, 3)]);
        (new SyncRunner($this->connection, $only))->run('partners', 'incremental');
        $this->localPartner(999, 'Demo Leftover');

        $rows = (new CompletenessVerifier($provider, $this->connection))->verify(['partners'])['rows'];
        $all = collect($rows)->firstWhere('company_id', null);

        self::assertSame(5, $all->source_count);
        self::assertSame(4, $all->local_count);
        self::assertTrue($all->ids_compared);
        self::assertSame(2, $all->missing_count);
        self::assertSame([13, 14], $all->missing_sample);
        self::assertSame([999], $all->unexpected_sample);
        self::assertSame('incremental_only', $all->status, 'Missing records and no full import: incomplete because only changes were read.');

        // After a full import the missing records are there; the stray row is still reported.
        (new SyncRunner($this->connection, $provider))->run('partners', 'initial');
        $after = collect((new CompletenessVerifier($provider, $this->connection))->verify(['partners'])['rows'])->firstWhere('company_id', null);
        self::assertSame(0, $after->missing_count);
        self::assertSame('diverged', $after->status);
    }

    #[Test]
    public function verification_compares_invoices_with_invoices_not_with_every_journal_entry(): void
    {
        $provider = $this->odoo(partners: 1);
        $provider->tables['account.move'] = [
            $this->move(500, 'out_invoice', company: 1),
            $this->move(501, 'out_refund', company: 2),
            $this->move(502, 'entry', company: 1),
            $this->move(503, 'entry', company: 1),
            $this->move(504, 'entry', company: 2),
        ];

        (new SyncRunner($this->connection, $provider))->run('partners', 'initial');
        (new SyncRunner($this->connection, $provider))->run('invoices', 'initial');

        $rows = collect((new CompletenessVerifier($provider, $this->connection))->verify(['invoices'])['rows']);
        $all = $rows->firstWhere('company_id', null);

        self::assertSame(2, $all->source_count, 'The invoice step counts invoices and credit notes only.');
        self::assertSame(2, $all->local_count);
        self::assertSame('complete', $all->status);

        // And per company, with the same filter.
        self::assertSame(1, $rows->firstWhere('company_id', $this->first->id)->source_count);
        self::assertSame(1, $rows->firstWhere('company_id', $this->second->id)->source_count);
    }

    #[Test]
    public function verification_reports_a_refused_model_as_restricted_not_as_zero(): void
    {
        $provider = new TableOdooProvider(['sale.order' => [$this->order(100, company: 1, partner: 10)]], forbidden: ['sale.order']);

        $row = collect((new CompletenessVerifier($provider, $this->connection))->verify(['sales_orders'])['rows'])->first();

        self::assertSame('access_restricted', $row->status);
        self::assertNull($row->source_count);
    }

    #[Test]
    public function the_classification_distinguishes_every_state(): void
    {
        self::assertSame('in_progress', CompletenessVerifier::classify(5, 0, fullImport: true, failing: false, running: true));
        self::assertSame('failed', CompletenessVerifier::classify(0, 0, fullImport: true, failing: true, running: false));
        self::assertSame('incomplete', CompletenessVerifier::classify(5, 0, fullImport: true, failing: false, running: false));
        self::assertSame('incremental_only', CompletenessVerifier::classify(5, 0, fullImport: false, failing: false, running: false));
        self::assertSame('diverged', CompletenessVerifier::classify(0, 2, fullImport: true, failing: false, running: false));
        self::assertSame('complete', CompletenessVerifier::classify(0, 0, fullImport: false, failing: false, running: false));
    }

    // ── The control centre ────────────────────────────────────────────────────────────

    #[Test]
    public function a_full_import_must_be_confirmed_and_a_second_run_is_refused(): void
    {
        // The owner's rate limit (four runs a minute) is not what this test is about.
        $this->withoutMiddleware(ThrottleRequests::class);
        Bus::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', ['mode' => 'initial'])
            ->assertStatus(422)->assertJsonPath('error', 'confirmation_required');

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', ['mode' => 'initial', 'confirm' => true])
            ->assertStatus(202);

        $run = SyncRun::query()->findOrFail($response->json('data.run_id'));
        self::assertSame('initial', $run->mode);
        Bus::assertDispatched(RunOdooSyncCycle::class, fn (RunOdooSyncCycle $job) => $job->mode === 'initial' && $job->syncRunId === $run->id && ! $job->onlyDue);

        // Anything else while it runs is refused rather than interleaved.
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', ['mode' => 'incremental'])
            ->assertStatus(409)->assertJsonPath('error', 'sync_in_progress');
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/discover')->assertStatus(409);
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/verify', ['confirm' => true])->assertStatus(409);

        // A run that stopped responding does not lock the owner out for ever.
        $run->forceFill(['heartbeat_at' => now()->subHours(2)])->save();
        $this->releaseUniqueLock(new RunOdooSyncCycle($this->connection->id));
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', ['mode' => 'incremental'])->assertStatus(202);
        self::assertSame('abandoned', $run->refresh()->status);
    }

    /**
     * What a worker does at the end of a job and `Bus::fake()` does not.
     *
     * `PendingDispatch::shouldDispatch()` takes the `ShouldBeUnique` lock before the dispatcher
     * is reached, so the lock is real even behind a fake bus — but nothing then processes the
     * job, and `CallQueuedHandler` is what releases it. A test that triggers two runs of the
     * same unique id in a row therefore has to release it between them, or the second dispatch
     * is dropped by the framework.
     *
     * This is a strengthening, not a loosening. Before `SyncController::dispatched()` existed,
     * the endpoint answered `202 {"queued": true}` for exactly that dropped dispatch, so the
     * `assertStatus(202)` below was satisfied by a job that was never queued at all — the test
     * passed *because* of the defect. Releasing the lock makes the fixture say what it means:
     * the earlier job finished, and the next trigger is genuinely queued.
     */
    private function releaseUniqueLock(object $job): void
    {
        (new UniqueLock(Cache::driver()))->release($job);
    }

    #[Test]
    public function backfill_reconcile_discovery_and_verification_are_each_queued(): void
    {
        // The owner's rate limit (four runs a minute) is not what this test is about.
        $this->withoutMiddleware(ThrottleRequests::class);
        Bus::fake();
        $admin = $this->admin();

        foreach (['backfill', 'reconcile'] as $mode) {
            $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', ['mode' => $mode, 'confirm' => true])->assertStatus(202);
            // The run finished, and so did its job: see releaseUniqueLock() above.
            SyncRun::query()->update(['status' => 'succeeded']);
            $this->releaseUniqueLock(new RunOdooSyncCycle($this->connection->id));
        }

        $this->actingAs($admin)->postJson('/api/v1/admin/sync/discover')->assertStatus(202);
        Bus::assertDispatched(RefreshOdooCapabilities::class);
        SyncRun::query()->update(['status' => 'succeeded']);

        $this->actingAs($admin)->postJson('/api/v1/admin/sync/verify', [])->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/v1/admin/sync/verify', ['confirm' => true])->assertStatus(202);
        Bus::assertDispatched(VerifySyncCompleteness::class);
    }

    #[Test]
    public function the_run_records_progress_and_finishes_with_an_honest_status(): void
    {
        $provider = $this->odoo(partners: 3);
        $this->useOdooProvider($provider);

        $run = SyncRun::query()->create(['odoo_connection_id' => $this->connection->id, 'mode' => 'initial', 'status' => 'queued']);

        // The queue runs synchronously in tests, so the whole chain completes here.
        RunOdooSyncCycle::dispatchSync($this->connection->id, ['partners'], 'initial', false, false, $run->id);

        $run->refresh();
        self::assertSame('succeeded', $run->status);
        self::assertSame(1, $run->steps_total);
        self::assertSame(1, $run->steps_done);
        self::assertNotNull($run->finished_at);
        self::assertSame($run->id, SyncJob::query()->where('step_key', 'partners')->value('sync_run_id'));

        $status = $this->actingAs($this->admin())->getJson('/api/v1/admin/sync/status')->assertOk();
        self::assertNull($status->json('data.active_run'));
        self::assertSame(3, $status->json('data.last_run.records_inserted'));
        self::assertFalse($status->json('data.historical_import.complete'), 'One step of many is not a complete historical import.');
    }

    #[Test]
    public function a_command_line_sync_invalidates_cached_figures(): void
    {
        $this->useOdooProvider($this->odoo(partners: 1));
        $before = KpiCacheVersion::current();

        $this->artisan('odoo:sync', ['--step' => ['partners'], '--mode' => 'initial', '--skip-post' => true])->assertSuccessful();

        self::assertGreaterThan($before, KpiCacheVersion::current());
    }

    #[Test]
    public function the_verification_command_reports_without_writing(): void
    {
        $provider = $this->odoo(partners: 2);
        $this->useOdooProvider($provider);

        $this->artisan('odoo:verify-completeness', ['--step' => ['partners'], '--no-companies' => true])
            ->expectsOutputToContain('do not match Odoo')
            ->assertSuccessful();

        self::assertSame(0, $this->mirrored('partners'), 'Verifying is read-only: it imports nothing.');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function odoo(int $partners = 0, string $writeDate = '2026-06-01 08:00:00'): TableOdooProvider
    {
        $rows = [];

        for ($i = 0; $i < $partners; $i++) {
            $rows[] = [
                'id' => 10 + $i,
                'name' => 'Partner '.(10 + $i),
                'display_name' => 'Partner '.(10 + $i),
                'company_id' => $i % 2 === 0 ? [1, 'First Company'] : false,
                'commercial_partner_id' => [10 + $i, 'Partner '.(10 + $i)],
                'is_company' => true,
                'customer_rank' => 1,
                'supplier_rank' => 0,
                'active' => true,
                'write_date' => $writeDate,
            ];
        }

        return new TableOdooProvider(['res.partner' => $rows]);
    }

    /** @return array<string, mixed> */
    private function order(int $id, int $company, int $partner): array
    {
        return [
            'id' => $id,
            'name' => 'SO'.$id,
            'company_id' => [$company, 'Company'],
            'partner_id' => [$partner, 'Partner'],
            'date_order' => '2026-06-05 09:00:00',
            'currency_id' => [1, 'KWD'],
            'state' => 'sale',
            'amount_untaxed' => 100.0,
            'amount_tax' => 0.0,
            'amount_total' => 100.0,
            'write_date' => '2026-06-05 09:00:00',
        ];
    }

    /** @return array<string, mixed> */
    private function move(int $id, string $type, int $company): array
    {
        return [
            'id' => $id,
            'name' => 'MOVE/'.$id,
            'move_type' => $type,
            'state' => 'posted',
            'company_id' => [$company, 'Company'],
            'partner_id' => [10, 'Partner 10'],
            'date' => '2026-06-05',
            'invoice_date' => '2026-06-05',
            'currency_id' => [1, 'KWD'],
            'amount_untaxed' => 100.0,
            'amount_total' => 100.0,
            'amount_residual' => 0.0,
            'write_date' => '2026-06-05 09:00:00',
        ];
    }

    private function localPartner(int $odooId, string $name): void
    {
        Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => $odooId, 'company_id' => $this->first->id,
            'name' => $name, 'display_name' => $name, 'commercial_partner_odoo_id' => $odooId, 'active' => true,
        ]);
    }

    private function mirrored(string $table): int
    {
        return DB::table($table)->where('odoo_connection_id', $this->connection->id)->count();
    }

    private function checkpoint(string $step): SyncCheckpoint
    {
        return SyncCheckpoint::query()->where('odoo_connection_id', $this->connection->id)->where('step_key', $step)->firstOrFail();
    }

    private function admin(): User
    {
        $this->seedPermissions();
        $admin = $this->userWithEverything();
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }
}
