<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Jobs\RunReportExport;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** A file of the registers that takes longer than a page may: asked for, watched, collected, and asked about again each time. */
final class FilesThatWaitTest extends TestCase
{
    use RefreshDatabase, WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-06-15 09:00:00');
        $this->seedCompanies();
        $this->entity();
        $this->permit('Fixture permit', '2026-07-01');
        $this->permit('Second permit', '2026-08-01');
        // An installation with a worker, on which two lines are one more than anybody waits for.
        config(['queue.default' => 'redis', 'premier.exports.inline_rows' => 1]);
        Queue::fake();
    }

    private function permit(string $label, string $ends, ?LegalEntity $entity = null, ?User $by = null): void
    {
        $this->record('permit', $label, ['permit_type' => 'trade_licence', 'permit_number' => 'P-1', 'covers' => 'x', 'ends_on' => $ends], entity: $entity, by: $by);
    }

    private function checker(): User
    {
        return $this->person('checker', [
            Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]);
    }

    private function asked(User $by, array $more = []): TestResponse
    {
        return $this->actingAs($by)->postJson($this->url('compliance-reports/exports'), ['dataset' => 'registers', 'format' => 'csv', 'columns' => ['label', 'ends_on'], ...$more]);
    }

    private function aWorkerComes(int $export): void
    {
        app()->forgetScopedInstances();
        app()->call([new RunReportExport($export), 'handle']);
        app()->forgetScopedInstances();
    }

    private function without(User $user, string $permission): void
    {
        $user->permissionOverrides()->detach(Permission::query()->where('key', $permission)->value('id'));
        $user->refresh();
    }

    #[Test]
    public function a_long_file_is_waited_for_and_says_how_it_stands_until_it_is_there(): void
    {
        $checker = $this->checker();
        $asked = $this->asked($checker, ['format' => 'csv'])->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')->assertJsonPath('data.download_url', null)->assertJsonPath('meta.retention_hours', 48);
        $id = (int) $asked->json('data.id');
        Queue::assertPushedOn('exports', RunReportExport::class, static fn (RunReportExport $job): bool => $job->exportId === $id);
        $this->getJson("/api/v1/exports/{$id}")->assertOk()->assertJsonPath('data.status', 'queued')->assertJsonPath('data.download_url', null);

        $this->aWorkerComes($id);

        $ready = $this->actingAs($checker)->getJson("/api/v1/exports/{$id}")->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.row_count', 2);
        $file = $this->get((string) $ready->json('data.download_url'))->assertOk()->streamedContent();
        self::assertStringContainsString('Fixture permit', $file);
        self::assertStringNotContainsString('P-1', $file, 'a column nobody asked for is in the file');
        self::assertSame(1, DB::table('audit_logs')->where('action', 'export.created')->count());
        self::assertStringNotContainsString('Fixture permit', (string) Storage::disk('local')->get(ReportExport::query()->findOrFail($id)->file_path), 'the file is not sealed');
    }

    #[Test]
    public function a_file_that_waited_holds_what_the_same_file_holds_where_nobody_waits(): void
    {
        $checker = $this->checker();
        $id = (int) $this->withHeader('X-Locale', 'ar')->asked($checker, ['status' => 'active'])->assertStatus(202)->json('data.id');
        $this->aWorkerComes($id);

        config(['premier.exports.inline_rows' => 3000]);
        $now = (int) $this->withHeader('X-Locale', 'ar')->asked($checker, ['status' => 'active'])->assertCreated()->assertJsonPath('data.status', 'completed')->json('data.id');

        $of = fn (int $export): array => [ReportExport::query()->findOrFail($export)->filters, $this->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($export)->download_token)->streamedContent()];
        self::assertSame($of($now), $of($id));
    }

    #[Test]
    public function a_short_file_and_an_installation_without_a_worker_answer_at_once(): void
    {
        config(['premier.exports.inline_rows' => 2]);
        $this->asked($this->checker())->assertCreated()->assertJsonPath('meta.rows', 2);
        $this->actingAs($this->checker())->postJson($this->url('compliance-reports/evidence-package'))->assertCreated();

        config(['premier.exports.inline_rows' => 1, 'queue.default' => 'sync']);
        $this->asked($this->checker())->assertCreated()->assertJsonPath('data.status', 'completed');
        Queue::assertNothingPushed();
    }

    #[Test]
    public function a_large_package_of_evidence_waits_in_the_same_way(): void
    {
        $checker = $this->checker();
        $id = (int) $this->actingAs($checker)->postJson($this->url('compliance-reports/evidence-package'))->assertStatus(202)->json('data.id');
        $this->aWorkerComes($id);

        $link = (string) $this->actingAs($checker)->getJson("/api/v1/exports/{$id}")->assertJsonPath('data.status', 'completed')->json('data.download_url');
        $this->get($link)->assertOk();
        // Nobody else hears of it, and whoever may no longer see what is in it does not get it.
        $this->actingAs($this->person('somebody else', [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT]))->getJson("/api/v1/exports/{$id}")->assertNotFound();
        $this->without($checker, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
        app()->forgetScopedInstances();
        $this->actingAs($checker->fresh())->get($link)->assertForbidden();
    }

    #[Test]
    public function a_permission_taken_away_while_the_file_waits_stops_it_and_says_so(): void
    {
        $checker = $this->checker();
        $id = (int) $this->actingAs($checker)->postJson($this->url('compliance-reports/evidence-package'))->assertStatus(202)->json('data.id');
        $this->without($checker, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $this->aWorkerComes($id);

        $row = ReportExport::query()->findOrFail($id);
        self::assertSame([ReportExport::FAILED, null], [$row->status, $row->file_path]);
        $this->actingAs($checker)->getJson("/api/v1/exports/{$id}")
            ->assertJsonPath('data.error', 'Your role no longer includes what this file would hold.')->assertJsonPath('data.download_url', null);
    }

    #[Test]
    public function an_entity_taken_away_while_the_file_waits_stops_it(): void
    {
        $checker = $this->checker();
        $id = (int) $this->asked($checker)->assertStatus(202)->json('data.id');
        DB::table('user_legal_entity_access')->where('user_id', $checker->id)->delete();
        self::assertSame([], array_intersect([$this->entity()->id], LegalEntityContext::grantedTo($checker->fresh())));
        $this->aWorkerComes($id);

        self::assertSame(ReportExport::FAILED, ReportExport::query()->findOrFail($id)->status);
    }

    #[Test]
    public function a_file_on_several_entities_needs_the_right_to_see_them_together_when_it_is_written(): void
    {
        $second = $this->entityIn($this->country(), 'Second Fixture LLC');
        $writer = $this->person('writer', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->grant($writer, $second);
        $this->permit('Permit of the second', '2026-07-10', $second, $writer);
        $both = $this->person('group reporter', [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED]);
        $this->grant($both, $second);
        $ask = fn (): int => (int) $this->actingAs($both)->postJson('/api/v1/legal/compliance-reports/exports', [
            'entities' => [$second->id, $this->entity()->id], 'dataset' => 'registers', 'format' => 'csv', 'columns' => ['label'],
        ])->assertStatus(202)->json('data.id');

        $id = $ask();
        $this->aWorkerComes($id);
        $file = $this->actingAs($both)->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($id)->download_token)->assertOk()->streamedContent();
        self::assertStringContainsString('Fixture permit', $file);
        self::assertStringContainsString('Permit of the second', $file);

        $later = $ask();
        $this->without($both, Permissions::REPORTS_VIEW_COMBINED);
        $this->aWorkerComes($later);
        self::assertSame(ReportExport::FAILED, ReportExport::query()->findOrFail($later)->status);
    }

    #[Test]
    public function a_worker_that_stops_leaves_a_reason_and_not_a_file_that_never_comes(): void
    {
        $checker = $this->checker();
        $id = (int) $this->asked($checker)->assertStatus(202)->json('data.id');
        (new RunReportExport($id))->failed(new RuntimeException('the machine went away'));

        $this->actingAs($checker)->getJson("/api/v1/exports/{$id}")->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'The report stopped before it finished. Run it again.')->assertJsonPath('data.error_ar', 'توقّف التقرير قبل أن يكتمل. شغّله من جديد.');
    }

    #[Test]
    public function a_file_that_waited_is_thrown_away_after_its_time(): void
    {
        $checker = $this->checker();
        $id = (int) $this->asked($checker)->assertStatus(202)->json('data.id');
        $this->aWorkerComes($id);
        $path = (string) ReportExport::query()->findOrFail($id)->file_path;
        Storage::disk('local')->assertExists($path);

        $this->travel(49)->hours();
        $this->actingAs($checker)->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($id)->download_token)->assertStatus(410);
        Artisan::call('premier:prune-exports');
        Storage::disk('local')->assertMissing($path);
    }

    #[Test]
    public function a_longer_register_asks_the_database_nothing_more_for_its_file(): void
    {
        config(['premier.exports.inline_rows' => 3000]);
        $statements = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->asked($this->checker(), ['columns' => []])->assertCreated();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $statements();
        $few = $statements();
        $row = (array) DB::table('compliance_records')->first();
        unset($row['id']);
        DB::table('compliance_records')->insert(array_fill(0, 200, $row));

        self::assertSame($few, $statements());
    }
}
