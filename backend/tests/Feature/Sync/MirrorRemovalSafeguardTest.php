<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Sync\MirrorRepair;
use App\Domain\Sync\SyncRunner;
use App\Jobs\RunOdooSyncCycle;
use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\SyncError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeFieldsGet;
use Tests\TestCase;

/**
 * The two ways a reconciliation can empty a dashboard, and what now stands in the way.
 *
 * A reconciliation marks every mirrored record Odoo did not return. That is correct when the
 * records were deleted, and a catastrophe when the *read* was narrowed instead — a changed domain,
 * a permission taken off the integration user, a company unticked in the Odoo user's allowed list,
 * a saved filter. **From inside the synchroniser the two are identical.** Odoo answers fewer
 * records and every one it leaves out is, as far as the code can tell, gone.
 *
 * `markRemoved()` already refused the cliff — a pass that brought back nothing at all — and that
 * guard is exactly the right instinct applied to exactly the one case that almost never happens. A
 * permission removed from one model, or a company unticked, takes most of a table and not all of
 * it, so the pass sailed through the guard and retired the lot.
 *
 * Two safeguards, and the tests below are one apiece:
 *
 *  - a share of the table that one pass may retire, past which it retires **nothing** and reports
 *    what it would have done — which makes the refusal itself the dry run the owner's instruction
 *    asks for, since it costs the read and writes none of it;
 *  - an undo keyed on the pass's own `removed_at`, so a removal that did get through can be put
 *    back exactly, without a full re-read of the source and without touching a row some earlier,
 *    correct pass retired.
 *
 * Nothing here deletes a record and nothing here writes to Odoo.
 */
final class MirrorRemovalSafeguardTest extends TestCase
{
    use RefreshDatabase;

    /** Odoo returns one of the ten orders the mirror holds: nine would be retired, 90%. */
    #[Test]
    public function a_pass_that_would_retire_most_of_a_table_retires_nothing(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        $job = (new SyncRunner($connection, new SurvivingIdsProvider([1])))->run('sales_orders', 'reconcile');

        self::assertSame('succeeded', $job->status, (string) SyncError::query()->value('message'));
        self::assertSame(0, (int) $job->records_removed, 'nothing may be retired by a pass this size');
        self::assertSame(9, (int) $job->records_removal_refused, 'and what it would have done is recorded');
        self::assertSame(0, $this->retired($connection->id), 'the mirror is exactly as it was');
    }

    /**
     * The floor, which is what keeps the share from being absurd on a small table.
     *
     * A share alone would refuse a table of ten records losing three of them, which is an ordinary
     * Tuesday on any estate. The owner's dashboard is not protected by a guard that fires every day.
     */
    #[Test]
    public function a_removal_under_the_floor_is_not_refused_however_large_a_share_it_is(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 100]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        $job = (new SyncRunner($connection, new SurvivingIdsProvider([1])))->run('sales_orders', 'reconcile');

        self::assertSame(9, (int) $job->records_removed, '9 records is under the floor, whatever share it is');
        self::assertSame(0, (int) $job->records_removal_refused);
        self::assertSame(9, $this->retired($connection->id));
    }

    #[Test]
    public function an_authorised_pass_retires_what_the_source_says_is_gone(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        $job = (new SyncRunner($connection, new SurvivingIdsProvider([1])))
            ->allowLargeRemoval()
            ->run('sales_orders', 'reconcile');

        self::assertSame(9, (int) $job->records_removed);
        self::assertSame(0, (int) $job->records_removal_refused);
        self::assertSame(9, $this->retired($connection->id));
    }

    /**
     * One pass, named by the moment it marked, put back exactly.
     *
     * The earlier mark is the point of this test. A repair that cleared every mark on the table
     * would resurrect a record an earlier pass retired correctly, which is a second wrong figure
     * introduced while fixing the first.
     */
    #[Test]
    public function one_pass_is_restored_without_disturbing_an_earlier_one(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        // An earlier pass, correctly, retired one record. Its own moment, not this run's.
        SalesOrder::query()->withoutCompanyScope()->where('odoo_id', 10)
            ->update(['removed_at' => '2026-11-01 09:00:00']);

        (new SyncRunner($connection, new SurvivingIdsProvider([1])))
            ->allowLargeRemoval()
            ->run('sales_orders', 'reconcile');

        $passes = MirrorRepair::passes($connection, 'sales_orders');

        self::assertCount(2, $passes, 'two moments, so two passes');
        self::assertSame('sales_orders', $passes[0]['table']);
        self::assertSame(8, $passes[0]['records'], 'this run retired eight: ten less the survivor and the one already gone');
        self::assertNotNull($passes[0]['sync_job_id'], 'and names the job that was running');
        self::assertSame(1, $passes[1]['records']);

        $dry = MirrorRepair::undo($connection, 'sales_orders', $passes[0]['marked_at']);

        self::assertSame(8, $dry['records']);
        self::assertFalse($dry['applied']);
        self::assertSame(9, $this->retired($connection->id), 'a dry run changes nothing');

        $done = MirrorRepair::undo($connection, 'sales_orders', $passes[0]['marked_at'], apply: true);

        self::assertSame(8, $done['records']);
        self::assertTrue($done['applied']);
        self::assertSame(1, $this->retired($connection->id), 'the earlier pass is untouched');
        self::assertNotNull(
            SalesOrder::query()->withoutCompanyScope()->withRemoved()->where('odoo_id', 10)->first()?->removed_at,
            'the record an earlier pass retired correctly stays retired',
        );

        // Idempotent: those rows no longer carry that moment, so there is nothing left to restore.
        self::assertSame(0, MirrorRepair::undo($connection, 'sales_orders', $passes[0]['marked_at'], apply: true)['records']);
    }

    /**
     * The owner authorises a large removal from the app, not from a shell.
     *
     * Their own instruction is not to send an ordinary user to a server's environment variables
     * when a secure administrative workflow is available, and this is the same judgement one level
     * up: the person who would authorise a removal is the person looking at the figures. So the
     * authorisation is a field on the administrative route, behind the permission and the second
     * factor that route already carries, and it is recorded in the audit trail with who asked.
     */
    #[Test]
    public function the_authorisation_travels_from_the_admin_route_to_the_job(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->anOwner();

        Queue::fake();

        $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', [
            'connection_id' => $connection->id,
            'mode' => 'reconcile',
            'confirm' => true,
            'allow_large_removal' => true,
        ])->assertAccepted();

        Queue::assertPushed(RunOdooSyncCycle::class,
            static fn (RunOdooSyncCycle $cycle): bool => $cycle->largeRemovalAuthorised === true);

        self::assertTrue(
            (bool) DB::table('audit_logs')->where('action', 'admin.sync_triggered')
                ->value(DB::raw("(context::jsonb->>'large_removal_authorised')::boolean")),
            'who authorised a removal and when is the record a historical repair needs',
        );
    }

    /**
     * Only a reconciliation retires anything, so the authorisation is refused elsewhere rather than
     * ignored: accepting it on an incremental run teaches a caller that sending it is harmless, and
     * the next caller sends it with the mode that bites.
     */
    #[Test]
    public function the_authorisation_is_refused_on_a_mode_that_retires_nothing(): void
    {
        [$connection] = $this->seedCompanies();
        $admin = $this->anOwner();

        Queue::fake();

        $this->actingAs($admin)->postJson('/api/v1/admin/sync/run', [
            'connection_id' => $connection->id,
            'mode' => 'incremental',
            'allow_large_removal' => true,
        ])->assertStatus(422)->assertJsonPath('error', 'not_a_reconciliation');

        Queue::assertNothingPushed();
    }

    /** The command reports and changes nothing until it is told to. */
    #[Test]
    public function the_command_reports_a_pass_and_restores_it_only_with_apply(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        (new SyncRunner($connection, new SurvivingIdsProvider([1])))
            ->allowLargeRemoval()
            ->run('sales_orders', 'reconcile');

        $markedAt = MirrorRepair::passes($connection, 'sales_orders')[0]['marked_at'];

        $this->artisan('odoo:mirror-repair', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('sales_orders')
            ->assertSuccessful();

        $this->artisan('odoo:mirror-repair', [
            '--connection' => (string) $connection->id,
            '--table' => 'sales_orders',
            '--undo' => $markedAt,
        ])->expectsOutputToContain('Would restore 9 records')->assertSuccessful();

        self::assertSame(9, $this->retired($connection->id), 'reported, and nothing changed');

        $this->artisan('odoo:mirror-repair', [
            '--connection' => (string) $connection->id,
            '--table' => 'sales_orders',
            '--undo' => $markedAt,
            '--apply' => true,
        ])->expectsOutputToContain('Restored 9 records')->assertSuccessful();

        self::assertSame(0, $this->retired($connection->id));
    }

    /**
     * A table a reconciliation could never have retired rows in is a typo, answered in the command's
     * own words.
     *
     * Not by printing what the service threw: `ReadOnlyGuaranteeTest` forbids a raw exception
     * message reaching a terminal, because that is the path by which a credential in one gets there,
     * and a repair command is not the place to make an exception to that.
     */
    #[Test]
    public function the_command_names_the_tables_it_can_repair_when_given_one_it_cannot(): void
    {
        [$connection] = $this->seedCompanies();

        $this->artisan('odoo:mirror-repair', [
            '--connection' => (string) $connection->id,
            '--table' => 'users',
        ])->expectsOutputToContain('Repairable tables')->assertFailed();
    }

    /** A moment names one pass per table, so an undo without a table is refused rather than guessed. */
    #[Test]
    public function the_command_refuses_an_undo_that_names_no_table(): void
    {
        [$connection] = $this->seedCompanies();

        $this->artisan('odoo:mirror-repair', [
            '--connection' => (string) $connection->id,
            '--undo' => '2026-11-01 09:00:00',
        ])->assertFailed();
    }

    /** A pass that refused to retire is reported where the owner is already looking. */
    #[Test]
    public function the_command_names_a_pass_that_declined_to_retire(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);

        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);

        (new SyncRunner($connection, new SurvivingIdsProvider([1])))->run('sales_orders', 'reconcile');

        $this->artisan('odoo:mirror-repair', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('declined to retire')
            ->assertSuccessful();
    }

    /** What was allowed afterwards waits for nobody any more, and an undo that puts nothing back does not end well. */
    #[Test]
    public function a_removal_that_was_allowed_since_is_not_named_as_waiting(): void
    {
        config(['odoo.max_removal_share' => 0.25, 'odoo.max_removal_floor' => 2]);
        [$connection] = $this->seedCompanies();
        $this->tenOrders($connection->id);
        $of = ['--connection' => (string) $connection->id];

        (new SyncRunner($connection, new SurvivingIdsProvider([1])))->run('sales_orders', 'reconcile');
        $this->artisan('odoo:mirror-repair', $of)
            ->expectsOutputToContain("odoo:sync --connection={$connection->id} --step=<step> --mode=reconcile --allow-large-removal --at-most=")
            ->assertSuccessful();

        (new SyncRunner($connection, new SurvivingIdsProvider([1])))->allowLargeRemoval(9)->run('sales_orders', 'reconcile');
        $this->artisan('odoo:mirror-repair', $of)->doesntExpectOutputToContain('declined to retire')->assertSuccessful();

        $this->artisan('odoo:mirror-repair', [...$of, '--table' => 'sales_orders', '--undo' => '2001-01-01 00:00:00', '--apply' => true])->assertFailed();
        self::assertSame(9, $this->retired($connection->id));
    }

    #[Test]
    public function a_repair_refuses_a_table_a_reconciliation_could_not_have_retired(): void
    {
        [$connection] = $this->seedCompanies();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a mirror table that records an absence');

        MirrorRepair::undo($connection, 'users', '2026-11-01 09:00:00', apply: true);
    }

    private function anOwner(): User
    {
        $this->seedPermissions();
        $owner = $this->userWith(
            [Permissions::ADMIN_MANAGE_ODOO, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [],
            isOwner: true,
        );
        $owner->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $owner;
    }

    /** Ten orders, odoo ids 1 to 10, none retired. */
    private function tenOrders(int $connectionId): void
    {
        $company = Company::query()->where('odoo_id', 1)->firstOrFail();

        foreach (range(1, 10) as $odooId) {
            SalesOrder::query()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => $odooId,
                'company_id' => $company->id,
                'name' => 'SO-'.$odooId,
                'state' => 'sale',
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_total' => '100.000',
                'amount_untaxed' => '100.000',
                'amount_tax' => '0.000',
                'date_order' => '2026-12-01 00:00:00',
            ]);
        }
    }

    private function retired(int $connectionId): int
    {
        return SalesOrder::query()->withoutCompanyScope()->withRemoved()
            ->where('odoo_connection_id', $connectionId)
            ->whereNotNull('removed_at')
            ->count();
    }
}

/**
 * A provider that returns exactly the ids it was given, and nothing worth mapping.
 *
 * Unmappable on purpose — no company on the record — so the pass does the one thing these tests are
 * about: it reads a set of ids and compares the mirror against it. What a real pass would write is
 * `SyncEngineTest`'s business.
 */
final class SurvivingIdsProvider implements OdooProvider
{
    private bool $served = false;

    /** @param  list<int>  $ids */
    public function __construct(
        private readonly array $ids,
    ) {}

    public function name(): string
    {
        return 'surviving-ids';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_version' => '19.0+e'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return FakeFieldsGet::for($model);
    }

    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage {
        if ($this->served) {
            return new OdooPage(records: [], offset: $offset, limit: $limit);
        }

        $this->served = true;

        return new OdooPage(
            records: array_map(
                static fn (int $id): array => ['id' => $id, 'write_date' => '2026-12-01 00:00:00'],
                $this->ids,
            ),
            offset: $offset,
            limit: $limit,
        );
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return count($this->ids);
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        return [];
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return true;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}
