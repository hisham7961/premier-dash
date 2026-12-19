<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Jobs\RunReportExport;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The company scope of work that runs without a request behind it.
 *
 * Two places produce a report for somebody who is not there: the queue worker that builds an
 * export, and the scheduler that delivers a subscription. Neither has a request, so neither has
 * the resolved scope the middleware puts on one — `CompanyContext` is bound `scoped` and the
 * worker calls `forgetScopedInstances()` before reserving each job, so what a job resolves is
 * empty. Both filled it in by calling `CompanyContext::resolve($user)` with no ids, which returns
 * **every** company the account may see and never consults `mayCombine()`.
 *
 * That is the one direction the scope machinery does not catch, and it is V3 §58's
 * "never combine companies by default" exactly:
 *
 * > *"Never combine companies by default."*
 *
 * A reader holding two companies without `reports.view_combined` cannot ask for a combined report
 * interactively — §7 answers a silent request for one company — yet the scheduler sent them a file
 * spanning both every morning, and the export queue built one on request. Resolving through
 * `ScopeSelection` as well is what makes the two agree: the remembered choice if it is still
 * authorised, one company otherwise, and a refusal where the stored list needs a permission the
 * account has since lost.
 */
final class QueuedScopeTest extends TestCase
{
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedPermissions();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->first = $first;
        $this->second = $second;

        Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 901, 'company_id' => null,
            'name' => 'Pressure gauge', 'default_code' => 'PG-1', 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units',
            'list_price' => '9.000', 'standard_price' => '4.000', 'currency_code' => 'KWD',
            'active' => true, 'synced_at' => now(),
        ]);
    }

    // ── The export queue ───────────────────────────────────────────────────────────────

    /**
     * A queued export whose combination the account may no longer ask for is refused, not built.
     *
     * The row records the scope the request resolved to. Replaying it verbatim would hand back a
     * combined file to an account that lost the permission while the job sat in the queue, which
     * is §31's "prevent the user from recovering restricted data … through reports" in the one
     * place the download guard cannot see — the file does not exist yet.
     */
    #[Test]
    public function a_queued_export_is_refused_when_the_combination_is_no_longer_permitted(): void
    {
        $user = $this->readerOfBoth();
        $export = $this->queued($user, [$this->first->id, $this->second->id]);

        $this->onlyAllow($user, [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW]);

        app()->call([new RunReportExport($export->id), 'handle']);

        $export->refresh();

        self::assertSame(ReportExport::FAILED, $export->status);
        self::assertStringContainsString('several companies', (string) $export->error);
        self::assertNull($export->file_path, 'a file was written for a combination the account may not ask for');
    }

    /** The same job, with the permission intact, still produces the file it was queued for. */
    #[Test]
    public function a_queued_export_whose_permissions_are_unchanged_still_runs(): void
    {
        $user = $this->readerOfBoth();
        $export = $this->queued($user, [$this->first->id, $this->second->id]);

        app()->call([new RunReportExport($export->id), 'handle']);

        $export->refresh();

        self::assertSame(ReportExport::COMPLETED, $export->status, (string) $export->error);
    }

    /** Every company withdrawn: the row says so rather than coming back empty and unexplained. */
    #[Test]
    public function a_queued_export_whose_companies_are_all_withdrawn_fails_with_a_reason(): void
    {
        $user = $this->readerOfBoth();
        $export = $this->queued($user, [$this->first->id, $this->second->id]);

        $user->companies()->sync([]);

        app()->call([new RunReportExport($export->id), 'handle']);

        $export->refresh();

        self::assertSame(ReportExport::FAILED, $export->status);
        self::assertStringContainsString('no longer available', (string) $export->error);
    }

    // ── The scheduler ──────────────────────────────────────────────────────────────────

    /**
     * A schedule owned by a reader who may not combine covers one company, not all of theirs.
     *
     * A schedule stores no company list of its own, so what the file covers is decided entirely
     * by the scope resolved at delivery. §7's answer to a silent request is one company — the
     * remembered choice, or the first — and a scheduled delivery is the most silent request there
     * is.
     */
    #[Test]
    public function a_scheduled_delivery_does_not_combine_companies_the_owner_may_not_combine(): void
    {
        $user = $this->readerOfBoth(combined: false);
        $this->scheduleFor($user);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $export = ReportExport::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        self::assertSame(
            [$this->first->id],
            array_map('intval', $export->filters['companies'] ?? []),
            'the scheduled file combined every company the owner can see',
        );
    }

    /** The control: an owner who may combine, and has chosen to, still gets both. */
    #[Test]
    public function a_scheduled_delivery_keeps_a_combination_the_owner_chose_and_may_hold(): void
    {
        $user = $this->readerOfBoth();
        app(ScopeSelection::class)->remember($user, [$this->first->id, $this->second->id]);
        $this->scheduleFor($user);

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        $export = ReportExport::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        self::assertSame(
            [$this->first->id, $this->second->id],
            array_map('intval', $export->filters['companies'] ?? []),
            'the scope resolution narrowed a combination the owner is entitled to',
        );
    }

    // ── Helpers ────────────────────────────────────────────────────────────────────────

    private function readerOfBoth(bool $combined = true): User
    {
        $permissions = [Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW];

        if ($combined) {
            $permissions[] = Permissions::REPORTS_VIEW_COMBINED;
        }

        return $this->userWith($permissions, [$this->first->id, $this->second->id]);
    }

    /**
     * Replace this reader's permissions, as an administrator changing their role would.
     *
     * A fresh instance rather than a reloaded relation: `User::permissionKeys()` memoises with
     * `once()`, keyed on the object.
     *
     * @param  list<string>  $permissions
     */
    private function onlyAllow(User $user, array $permissions): void
    {
        $user->permissionOverrides()->sync(
            Permission::query()->whereIn('key', $permissions)->pluck('id')->all(),
        );
    }

    /**
     * An export row as the request that asked for it would have left one: queued, with the
     * resolved scope recorded in its filters, and no worker having touched it yet.
     *
     * @param  list<int>  $companyIds
     */
    private function queued(User $user, array $companyIds): ReportExport
    {
        // The queue driver is `sync` under test, so without this the controller's own dispatch
        // would build the file inside the request — with that request's resolved scope — and the
        // job below would find a completed row and return. Faking leaves the row exactly as a
        // real worker would find it: queued, with its scope recorded and nothing written.
        Queue::fake();

        // The controller waits a few seconds for a worker that will never come here, which is
        // three seconds of suite time per fixture for no information.
        config()->set('premier.exports.inline_wait_seconds', 0);

        $created = $this->actingAs($user)->postJson('/api/v1/exports', [
            'report' => 'products',
            'format' => 'csv',
            'companies' => implode(',', $companyIds),
            // `auto` declines to queue at all while the queue driver is `sync`, which it is
            // under test. Asking for a worker explicitly is what puts the row in the state a
            // worker would find it in.
            'mode' => 'async',
        ]);

        $created->assertStatus(202);
        Queue::assertPushed(RunReportExport::class);

        $export = ReportExport::query()->findOrFail($created->json('data.id'));

        self::assertContains($export->status, ReportExport::IN_FLIGHT, 'the fixture ran the export it meant to queue');
        self::assertSame(
            $companyIds,
            array_map('intval', $export->filters['companies'] ?? []),
            'the fixture did not record the scope it meant to replay',
        );

        return $export;
    }

    private function scheduleFor(User $user): ReportSchedule
    {
        return ReportSchedule::query()->create([
            'user_id' => $user->id,
            'name' => 'Daily products',
            'definition' => ['report' => 'products', 'range' => 'last_30_days'],
            'definition_version' => 1,
            'format' => 'csv',
            'cadence' => ReportSchedule::DAILY,
            'hour' => 0,
            'enabled' => true,
        ]);
    }
}
