<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Analytics\Support\Freshness;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Sync\MapperRegistry;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Being absent once must not buy a step permanent silence.
 *
 * A step whose Odoo model is not installed records a `skipped` job and writes no checkpoint,
 * and excluding it from the overall freshness line is right: an uninstalled module is a
 * feature that is off, not a figure that is missing.
 *
 * Excluding every step that has EVER recorded a skipped job is not right. A module that was
 * uninstalled for an afternoon a year ago, and whose sync is erroring today, was dropped from
 * the line entirely — so a ledger thirty days cold with nine consecutive failures behind it
 * was served as `fresh`, with no banner, and the dashboard presented figures from a broken
 * sync as current. A silent wrong answer is worse than the false alarm it was avoiding.
 *
 * So the exemption is bounded on both sides: only the step that is absent NOW (its most
 * recent job is the skipped one) and that has never produced a measurement (no checkpoint
 * success behind it) stays out of the line.
 */
final class FreshnessSkipRecencyTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection] = $this->seedCompanies();
        $this->connectionId = $connection->id;
    }

    // ─── The regression: a historical skip is not a standing exemption ────────────────────

    #[Test]
    public function a_step_that_failed_after_being_skipped_is_still_reported_as_failing(): void
    {
        $this->checkpointEveryStep();
        $this->breakTheLedger();

        $before = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::FAILING, $before->state);
        self::assertContains('ledger_lines', $before->failingModels);

        // One skipped job from before the last good sync — the module was missing once, and
        // has been installed and syncing since.
        $this->job('ledger_lines', 'skipped', CarbonImmutable::now()->subDays(90));

        $after = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::FAILING, $after->state, 'a historical skip exempted a failing step');
        self::assertContains('ledger_lines', $after->failingModels);
    }

    #[Test]
    public function a_step_skipped_before_its_last_success_is_still_reported_as_stale(): void
    {
        // Same shape without the failure counter: the sync is not erroring, it has simply
        // stopped happening. That is stale data, and a historical skip must not hide it.
        $this->checkpointEveryStep();

        SyncCheckpoint::query()
            ->where('odoo_connection_id', $this->connectionId)
            ->where('step_key', 'invoices')
            ->update([
                'last_success_at' => CarbonImmutable::now()->subDays(30),
                'consecutive_failures' => 0,
            ]);

        $this->job('invoices', 'skipped', CarbonImmutable::now()->subDays(90));

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::STALE, $freshness->state);
        self::assertContains('invoices', $freshness->staleModels);
    }

    // ─── The other direction: a module this database does not have stays quiet ────────────

    #[Test]
    public function a_step_whose_only_job_is_skipped_stays_out_of_the_line(): void
    {
        // Nothing to measure and nothing to alarm about: the model is not installed, so the
        // runner skipped it and wrote no checkpoint.
        $this->checkpointEveryStep(except: ['lots']);
        $this->job('lots', 'skipped', CarbonImmutable::now()->subMinutes(5));

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::FRESH, $freshness->state);
        self::assertNotContains('lots', $freshness->neverSyncedModels);
        self::assertSame([], $freshness->neverSyncedModels);
    }

    #[Test]
    public function a_step_that_was_skipped_and_has_since_failed_is_still_counted(): void
    {
        // The module came back and the sync is now erroring without ever having succeeded.
        // The skip is no longer the current word on that step, so it is counted again.
        $this->checkpointEveryStep(except: ['lots']);
        $this->job('lots', 'skipped', CarbonImmutable::now()->subDays(7));
        $this->job('lots', 'failed', CarbonImmutable::now()->subMinutes(5));

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        self::assertSame(Freshness::NEVER_SYNCED, $freshness->state);
        self::assertContains('lots', $freshness->neverSyncedModels);
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    // ─── And the other boundary: an attempt in progress is not the step's word ────────────

    /**
     * A module Odoo does not have is skipped once a cycle — and before each of those skips the
     * runner writes a `running` row. Reading the newest row of any kind made the step
     * never-synced again for the length of every attempt, and permanently if the worker died
     * before finishing, because nothing reaps a stranded `running`. The reader would have seen
     * a danger banner naming an uninstalled module, flapping with the sync cycle.
     */
    #[Test]
    public function an_attempt_in_progress_does_not_undo_the_skip_behind_it(): void
    {
        $this->checkpointEveryStep(['lots']);
        $this->job('lots', 'skipped', CarbonImmutable::now()->subHour());

        $settled = Freshness::overall($this->connection(), app(OdooProvider::class));
        $this->assertSame([], $settled->neverSyncedModels, 'a settled skip should exempt the step');

        // The next cycle starts: `running` is written before the work, and named only at the end.
        $this->job('lots', 'running', CarbonImmutable::now());

        $midRun = Freshness::overall($this->connection(), app(OdooProvider::class));
        $this->assertSame([], $midRun->neverSyncedModels, 'an attempt in progress is not a measurement');
        $this->assertSame(Freshness::FRESH, $midRun->state);
    }

    /** A worker that died four days ago leaves a `running` row behind. Same answer. */
    #[Test]
    public function a_stranded_running_row_does_not_undo_the_skip_either(): void
    {
        $this->checkpointEveryStep(['lots']);
        $this->job('lots', 'skipped', CarbonImmutable::now()->subDays(5));
        $this->job('lots', 'running', CarbonImmutable::now()->subDays(4));

        $freshness = Freshness::overall($this->connection(), app(OdooProvider::class));

        $this->assertSame([], $freshness->neverSyncedModels);
        $this->assertSame(Freshness::FRESH, $freshness->state);
    }

    private function connection(): OdooConnection
    {
        return OdooConnection::query()->findOrFail($this->connectionId);
    }

    /** @param list<string> $except */
    private function checkpointEveryStep(array $except = []): void
    {
        foreach (MapperRegistry::steps() as $step) {
            if (in_array($step['key'], $except, true)) {
                continue;
            }

            SyncCheckpoint::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'model' => $step['model'],
                'step_key' => $step['key'],
                'last_success_at' => CarbonImmutable::now()->subMinutes(2),
                'last_attempt_at' => CarbonImmutable::now()->subMinutes(2),
                'consecutive_failures' => 0,
            ]);
        }
    }

    private function breakTheLedger(): void
    {
        SyncCheckpoint::query()
            ->where('odoo_connection_id', $this->connectionId)
            ->where('step_key', 'ledger_lines')
            ->update([
                'last_success_at' => CarbonImmutable::now()->subDays(30),
                'last_attempt_at' => CarbonImmutable::now()->subMinutes(5),
                'consecutive_failures' => 9,
            ]);
    }

    private function job(string $stepKey, string $status, CarbonImmutable $at): void
    {
        $step = MapperRegistry::step($stepKey);

        SyncJob::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => $step['model'],
            'step_key' => $stepKey,
            'mode' => 'incremental',
            'status' => $status,
            'batch_id' => (string) Str::uuid(),
            'started_at' => $at,
            'finished_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}
