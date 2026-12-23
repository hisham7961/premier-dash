<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\Fixtures\DemoDatasetGenerator;
use App\Domain\Odoo\Support\FixtureStore;
use App\Jobs\RunOdooSyncCycle;
use App\Models\OdooConnection;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every connected account gets read, and a command says which account it is about.
 *
 * The scheduler used to resolve one id — `where('is_active', true)->value('id')` — and queue
 * a single cycle. A second Odoo account the owner connected was therefore never synchronised
 * at all: no incremental read, no nightly reconcile, no error. Its mirror stayed as empty as
 * the day it was added and the dashboard served that without a word.
 *
 * The console commands had the same shape from the other end: they took the connection from
 * the container, so with two accounts connected `odoo:verify-readonly` could clear a database
 * it had never contacted.
 */
final class MultiConnectionScheduleTest extends TestCase
{
    use RefreshDatabase;

    private ?string $demonstration = null;

    protected function tearDown(): void
    {
        if ($this->demonstration !== null) {
            File::deleteDirectory($this->demonstration);
        }

        parent::tearDown();
    }

    #[Test]
    public function a_cycle_is_queued_for_every_connected_account(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        Bus::fake();

        $queued = RunOdooSyncCycle::dispatchForEveryActiveConnection('incremental', true);

        self::assertSame([$alpha->id, $beta->id], $queued);

        Bus::assertDispatchedTimes(RunOdooSyncCycle::class, 2);

        foreach ([$alpha->id, $beta->id] as $id) {
            Bus::assertDispatched(
                RunOdooSyncCycle::class,
                fn (RunOdooSyncCycle $job): bool => $job->connectionId === $id && $job->mode === 'incremental' && $job->onlyDue,
            );
        }
    }

    #[Test]
    public function a_disabled_account_is_not_queued_and_does_not_stop_the_others(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['is_active' => false])->save();
        Bus::fake();

        $queued = RunOdooSyncCycle::dispatchForEveryActiveConnection('reconcile', false);

        self::assertSame([$beta->id], $queued, 'V3 §9: disabling one connection must not interrupt the others');
        Bus::assertDispatchedTimes(RunOdooSyncCycle::class, 1);
    }

    #[Test]
    public function two_accounts_cycles_are_separate_jobs_rather_than_one_suppressing_the_other(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // Uniqueness is what stops a slow cycle being overtaken by the next tick. Keyed
        // without the connection it would also stop the second account ever being read.
        self::assertNotSame(
            (new RunOdooSyncCycle($alpha->id))->uniqueId(),
            (new RunOdooSyncCycle($beta->id))->uniqueId(),
        );
    }

    #[Test]
    public function the_default_account_is_the_same_one_on_every_call(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // Without an order the answer is whatever the database returns first, which can
        // change when a row is updated. The oldest connection is the stable answer.
        self::assertSame($alpha->id, OdooConnection::active()?->id);
        $beta->forceFill(['health_state' => 'healthy'])->save();
        self::assertSame($alpha->id, OdooConnection::active()?->id);

        self::assertSame([$alpha->id, $beta->id], OdooConnection::activeConnections()->pluck('id')->all());
    }

    #[Test]
    public function a_command_refuses_to_guess_which_account_it_is_about(): void
    {
        $this->seedTwoConnections();

        $this->artisan('odoo:verify-readonly')
            ->expectsOutputToContain('2 Odoo connections are active')
            ->assertFailed();
    }

    #[Test]
    public function one_connection_is_answer_enough_on_its_own(): void
    {
        $this->theDemonstrationHasData();
        [$only] = $this->seedCompanies();

        // A single-connection install must read exactly as it did before: no --connection,
        // no refusal, and no per-account heading.
        $this->artisan('odoo:test-connection')
            ->doesntExpectOutputToContain('Name one with --connection')
            ->doesntExpectOutputToContain('── Connection #')
            ->assertSuccessful();

        // The demonstration data answered, and no connection is called healthy before an
        // authenticated read has worked.
        self::assertSame('unknown', $only->fresh()->health_state);
    }

    #[Test]
    public function a_named_account_is_the_one_worked_on(): void
    {
        $this->theDemonstrationHasData();
        [, , , $beta] = $this->seedTwoConnections();

        $this->artisan('odoo:test-connection', ['--connection' => $beta->name])
            ->expectsOutputToContain($beta->base_url)
            ->assertSuccessful();
    }

    #[Test]
    public function a_disabled_account_can_still_be_named_and_says_so(): void
    {
        $this->theDemonstrationHasData();
        [, , , $beta] = $this->seedTwoConnections();
        $beta->forceFill(['is_active' => false])->save();

        $this->artisan('odoo:test-connection', ['--connection' => (string) $beta->id])
            ->expectsOutputToContain('is disabled')
            ->assertSuccessful();
    }

    #[Test]
    public function an_account_that_does_not_exist_is_refused_rather_than_substituted(): void
    {
        [$alpha] = $this->seedTwoConnections();

        $this->artisan('odoo:test-connection', ['--connection' => 'Third account'])
            ->expectsOutputToContain("No Odoo connection matches 'Third account'")
            ->assertFailed();

        self::assertSame(
            'unknown',
            $alpha->fresh()->health_state,
            'a mistyped name must not end up testing, or stamping health on, another account',
        );
    }

    /**
     * The one failure the fan-out closure can see is now written down.
     *
     * `routes/console.php` swallows `Throwable` so that scheduling cannot break `artisan` on a
     * database that has not been migrated — and it used to swallow it without binding it and
     * without writing a line, every minute, for ever. Everything inside the fan-out already logs
     * (`RunOdooSyncCycle::dispatchForEveryActiveConnection()` wraps each per-connection dispatch
     * in its own try/catch and writes `sync.cycle_not_queued`), so what reached this catch with no
     * record was the one statement outside that loop: the select that enumerates the active
     * connections. The table is dropped here to produce exactly that — a database the enumeration
     * cannot read — which is the documented reachability of the defect.
     *
     * The `odoo` channel is pointed at a file of its own for the duration rather than mocked, so
     * what is asserted is a line an operator would actually find.
     */
    #[Test]
    public function a_fan_out_that_could_not_read_the_connections_writes_a_line(): void
    {
        $this->seedTwoConnections();

        $path = storage_path('logs/testing-fan-out-'.bin2hex(random_bytes(6)).'.log');
        config(['logging.channels.odoo' => ['driver' => 'single', 'path' => $path, 'level' => 'debug']]);
        Log::forgetChannel('odoo');

        // A savepoint of its own: the failing select below aborts the surrounding transaction, as
        // Postgres does, so the rename is undone by rolling back to here rather than by a second
        // statement that the aborted transaction would refuse.
        DB::beginTransaction();

        try {
            Bus::fake();
            // Renamed rather than dropped: every mirror table has a foreign key into this one, so
            // a drop is refused. A rename gives the enumeration the same answer a database that
            // has not been migrated gives it — the relation is not there.
            DB::statement('alter table odoo_connections rename to odoo_connections_renamed');

            $event = collect(app(Schedule::class)->events())
                ->first(static fn ($event): bool => str_contains(
                    (string) $event->description,
                    'Queue the due Odoo steps for every connected account',
                ));

            self::assertNotNull($event, 'the per-minute fan-out must still be scheduled');

            // The closure swallows the failure, so this must not throw.
            $event->run($this->app);

            self::assertFileExists($path, 'the failure left no record at all');
            $written = (string) file_get_contents($path);

            self::assertStringContainsString('sync.fan_out_failed', $written);
            self::assertStringContainsString('"mode":"incremental"', $written);
        } finally {
            DB::rollBack();

            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    #[Test]
    public function all_works_through_every_active_account(): void
    {
        $this->theDemonstrationHasData();
        [$alpha, , , $beta] = $this->seedTwoConnections();

        $this->artisan('odoo:test-connection', ['--all' => true])
            ->expectsOutputToContain("Connection #{$alpha->id}")
            ->expectsOutputToContain("Connection #{$beta->id}")
            ->assertSuccessful();

        // Neither has been asked anything but demonstration data.
        self::assertSame('unknown', $alpha->fresh()->health_state);
        self::assertSame('unknown', $beta->fresh()->health_state);
    }

    /** Of its own: what somebody once had made under storage/ is there on one machine and not on the next. */
    private function theDemonstrationHasData(): void
    {
        $this->demonstration = storage_path('framework/testing/accounts-'.uniqid());
        $store = new FixtureStore($this->demonstration);
        (new DemoDatasetGenerator($store, months: 1))->generate();
        $this->app->instance(FixtureStore::class, $store);
    }
}
