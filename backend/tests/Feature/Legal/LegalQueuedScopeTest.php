<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Jobs\RunReportExport;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The legal scope of work that runs with nobody at the screen.
 *
 * A worker drops the scope of the job before it and starts with none. What it reads is then nothing,
 * which is safe and not right: a report about a legal entity has to be made as the person it is for,
 * with the access they hold on the day it runs.
 */
final class LegalQueuedScopeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private LegalEntity $strangers;

    private User $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Falconry Holding', 'country_code' => 'KW']);
        $this->strangers = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Saltmarsh Holding', 'country_code' => 'KW']);
        $this->adviser = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::LEGAL_VIEW], [$this->company->id]);
        UserLegalEntityAccess::query()->create([
            'user_id' => $this->adviser->id, 'legal_entity_id' => $this->entity->id, 'granted_by' => $this->adviser->id, 'kind' => 'advisor',
            'purpose' => 'To review the filings of one year', 'expires_at' => now()->addMonth(),
        ]);

        foreach ([$this->entity, $this->strangers] as $entity) {
            LegalRisk::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'title' => $entity->name, 'title_ar' => 'خطر', 'description' => 'Invented', 'description_ar' => 'تجربة',
                'severity' => 'low', 'likelihood' => 'rare', 'provenance' => 'observed', 'detected_on' => '2026-06-01', 'recorded_at' => now(),
            ]);
        }
    }

    #[Test]
    public function a_worker_begins_with_no_legal_entity_and_reads_nothing_until_it_is_told_for_whom(): void
    {
        $this->workerPicksUp();

        self::assertSame([], $this->app->make(LegalEntityContext::class)->ids());
        self::assertSame(0, LegalRisk::query()->count());

        // The report is made as the person who asked for it, and reads what is theirs.
        $this->worked($this->queued());
        self::assertSame(['Falconry Holding'], LegalRisk::query()->pluck('title')->all());

        // And the next job does not inherit it.
        $this->workerPicksUp();
        self::assertSame(0, LegalRisk::query()->count());
    }

    #[Test]
    public function a_report_about_an_entity_is_not_made_once_the_access_has_ended_while_it_waited(): void
    {
        $waiting = $this->queued(['legal_entity_id' => $this->entity->id]);
        self::assertSame(ReportExport::COMPLETED, $this->worked($this->queued(['legal_entity_id' => $this->entity->id]))->status);

        $this->travel(2)->months();

        $made = $this->worked($waiting);
        self::assertSame(ReportExport::FAILED, $made->status);
        self::assertStringContainsString('no longer available', (string) $made->error);
        self::assertNull($made->file_path, 'a file was written about an entity the reader has lost');
    }

    #[Test]
    public function a_scheduled_report_is_made_with_the_legal_scope_of_its_owner_and_not_of_whoever_ran_before(): void
    {
        $this->app->make(CompanyContext::class)->resolve($owner = $this->userWith([], [], true));
        $this->app->make(LegalEntityContext::class)->resolve($owner);
        self::assertSame(2, LegalRisk::query()->count());

        ReportSchedule::query()->create([
            'user_id' => $this->adviser->id, 'name' => 'Daily products', 'format' => 'csv', 'cadence' => ReportSchedule::DAILY, 'hour' => 0, 'enabled' => true,
            'definition' => ['report' => 'products', 'range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-01-31'], 'definition_version' => 1,
        ]);
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        self::assertSame(ReportExport::COMPLETED, ReportExport::query()->where('user_id', $this->adviser->id)->sole()->status, 'a schedule with dates of its own was not delivered');
        self::assertSame(['Falconry Holding'], LegalRisk::query()->pluck('title')->all());
    }

    /** What a worker does before each job it reserves. */
    private function workerPicksUp(): void
    {
        $this->app->forgetScopedInstances();
    }

    /** @param  array<string, mixed>  $about */
    private function queued(array $about = []): ReportExport
    {
        return ReportExport::query()->create([
            'user_id' => $this->adviser->id, 'report_key' => 'products', 'format' => 'csv', 'status' => ReportExport::QUEUED, 'download_token' => bin2hex(random_bytes(20)),
            'filters' => ['companies' => [$this->company->id], 'from' => '2026-01-01', 'to' => '2026-01-31', ...$about], 'expires_at' => now()->addYear(),
        ]);
    }

    private function worked(ReportExport $export): ReportExport
    {
        $this->workerPicksUp();
        $this->app->call([new RunReportExport($export->id), 'handle']);

        return $export->refresh();
    }
}
