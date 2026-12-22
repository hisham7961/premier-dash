<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\SanctionsListEntry;
use App\Models\SanctionsListVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/**
 * Two legal entities side by side, and somebody who may do everything in the second.
 *
 * The routes are read from the router, so one added next year is asked the same questions.
 */
final class ModuleIsolationTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    /** Every address these registers are reached at. */
    private const AREAS = '~^api/v1/legal/entities/\{entity\}/(compliance-(modules|due-items|requirements|records|notices|workflows|reports)|sanctions-(runs|matches)|internal-controls|invoice-readiness|legal-cost-entries|legal-knowledge|responsible-people)~';

    private LegalEntity $theirs;

    private User $neighbour;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');

        $this->theirs = $this->entityIn($this->country(), 'Second Fixture LLC');
        // Everything there is to be allowed, on the second entity only.
        $this->neighbour = $this->person('neighbour', array_keys(Permissions::catalogue()), $this->theirs);
    }

    #[Test]
    public function somebody_from_the_next_entity_finds_nothing_at_any_address(): void
    {
        $tried = 0;

        foreach ($this->addresses($this->oneOfEverything()) as [$method, $uri, $of]) {
            $theirs = $this->signedInAs($this->neighbour, $method, $uri, []);
            self::assertSame(404, $theirs->status(), "{$method} {$of} answered somebody of another entity: ".$theirs->getContent());
            $tried++;
        }

        self::assertGreaterThan(35, $tried, 'the routes were not found, so nothing was tried');
    }

    #[Test]
    public function a_row_is_reached_through_its_own_entity_only_even_by_somebody_who_holds_both(): void
    {
        $ids = $this->oneOfEverything();
        $both = $this->person('both', array_keys(Permissions::catalogue()));
        $this->grant($both, $this->theirs);
        $tried = 0;

        foreach ($this->addresses(['entity' => $this->theirs->id] + $ids) as [$method, $uri, $of]) {
            // A module and a report are names every entity has, not rows of one.
            if (substr_count($of, '{') < 2 || str_contains($of, '{module}') || str_contains($of, '{dataset}')) {
                continue;
            }

            $answer = $this->signedInAs($both, $method, $uri, []);
            self::assertSame(404, $answer->status(), "{$method} {$of} took a row of one entity as another's: ".$answer->getContent());
            $tried++;
        }

        self::assertGreaterThan(25, $tried);
    }

    #[Test]
    public function lists_counts_and_dates_hold_ones_own_and_nothing_else(): void
    {
        $this->oneOfEverything();

        foreach (['compliance-records', 'compliance-requirements', 'compliance-workflows', 'internal-controls', 'sanctions-runs', 'compliance-due-items', 'legal-cost-entries'] as $list) {
            $theirs = $this->actingAs($this->neighbour)->getJson($this->url($list, $this->theirs))->assertOk();
            self::assertSame([], $theirs->json('data'), $list);
            self::assertStringNotContainsString('Fixture secret', (string) $theirs->getContent(), $list);
        }

        foreach (['requirements', 'registers', 'dates', 'controls', 'evidence'] as $report) {
            $theirs = $this->getJson($this->url("compliance-reports/{$report}", $this->theirs))->assertOk();
            self::assertSame([[], 0, 0], [$theirs->json('data.rows'), $theirs->json('meta.total'), $theirs->json('meta.withheld')], $report);
        }

        // Nor by naming the first entity where several can be asked about at once.
        foreach ([[$this->entity()->id], [$this->entity()->id, $this->theirs->id]] as $named) {
            $theirs = $this->getJson('/api/v1/legal/compliance-reports/registers?'.http_build_query(['entities' => $named]))->assertUnprocessable();
            self::assertStringNotContainsString('Fixture secret', (string) $theirs->getContent());
        }

        self::assertSame([], $this->getJson($this->url('compliance-reports', $this->theirs))->assertOk()->json('data.saved'));
        self::assertSame([], $this->getJson($this->url('legal-knowledge', $this->theirs).'?q=fixture')->assertOk()->json('data.documents'));
        self::assertSame([$this->neighbour->id], array_column($this->getJson($this->url('responsible-people', $this->theirs))->json('data'), 'id'));

        // The directory of modules answers for ones own entity and has never heard of the next one.
        $this->getJson('/api/v1/legal/compliance-modules?workspace=technology&legal_entity_id='.$this->theirs->id)->assertOk();
        $this->getJson('/api/v1/legal/compliance-modules?workspace=technology&legal_entity_id='.$this->entity()->id)->assertNotFound();

        $privacy = $this->getJson($this->url('compliance-modules/privacy', $this->theirs))->assertOk();
        self::assertSame([0], array_values(array_unique(array_column($privacy->json('data.registers'), 'live'))));

        // The same questions put to the first entity do have answers, or the ones above say nothing.
        $mine = $this->actingAs($this->manager())->getJson($this->url('compliance-records'))->assertOk();
        self::assertNotSame([], $mine->json('data'));
        self::assertNotSame([], $this->getJson($this->url('compliance-due-items'))->json('data'));
    }

    #[Test]
    public function a_row_cannot_be_tied_to_somebody_elses(): void
    {
        $agreement = $this->record('processing_agreement', 'Fixture secret terms', ['counterparty' => 'Fixture Cloud', 'role' => 'processor', 'signed_version' => 'v2', 'starts_on' => '2025-01-01', 'ends_on' => '2026-12-31'], ['retain_until' => '2030-01-01']);
        $paper = $this->documentOnFile('Fixture secret paper');
        $account = $this->record('platform_account', 'Fixture secret account', ['platform' => 'apple', 'agreement_version' => '1', 'ends_on' => '2027-01-01']);

        $attempts = [
            'another record' => ['service_dependency', ['provider' => 'P', 'service_kind' => 'hosting', 'role' => 'processor', 'agreement' => [$agreement]], []],
            'a parent' => ['platform_app', ['bundle_id' => 'test.example.app', 'live_state' => 'live'], ['parent_record_id' => $account]],
            'a document' => ['security_certification', ['standard' => 'F', 'issuer' => 'B', 'starts_on' => '2026-01-01'], ['legal_document_id' => $paper->id]],
        ];

        foreach ($attempts as $what => [$kind, $fields, $more]) {
            $refused = $this->recording($kind, 'Theirs', $fields, $more, $this->theirs, $this->neighbour);
            self::assertSame(422, $refused->status(), $what.' of another entity was accepted');
            self::assertStringNotContainsString('Fixture secret', (string) $refused->getContent());
        }

        // Nor as proof.
        $requirement = (int) $this->actingAs($this->neighbour)->postJson($this->url('compliance-requirements', $this->theirs), [
            'module_key' => 'privacy', 'title' => 'Ours', 'source_class' => 'internal_policy', 'approved_by_name' => 'A Director', 'approved_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');
        $this->postJson($this->url("compliance-requirements/{$requirement}/evidence", $this->theirs), ['legal_document_id' => $paper->id])->assertUnprocessable();
    }

    #[Test]
    public function a_file_relied_on_as_evidence_is_handed_over_by_its_own_entity_only(): void
    {
        Storage::fake('local');
        $paper = $this->documentOnFile('Fixture secret paper');
        Storage::disk('local')->put('legal-documents/fixture.pdf', 'fixture evidence');
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity()->id, 'user_id' => $this->manager()->id, 'company_ids' => [], 'original_name' => 'fixture-secret.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => 16, 'sha256' => hash('sha256', 'fixture evidence'),
            'path' => 'legal-documents/fixture.pdf', 'kind' => 'pdf', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);
        $paper->forceFill(['ai_attachment_id' => $file->id])->save();
        $incident = $this->record('breach', 'Fixture secret incident', ['detected_at' => '2026-06-10T08:00:00+00:00']);
        $this->postJson($this->url("compliance-records/{$incident}/evidence"), ['legal_document_id' => $paper->id])->assertCreated();
        $given = static fn (): int => AuditLog::query()->where('action', 'legal.document.downloaded')->count();

        // Under the first entity's address, and with the same number under their own.
        foreach ([$this->entity(), $this->theirs] as $entity) {
            $this->actingAs($this->neighbour)->get($this->url("documents/{$paper->id}/download", $entity))->assertNotFound();
        }

        // Nor may somebody let into both take it as the second one's.
        $both = $this->person('both', array_keys(Permissions::catalogue()));
        $this->grant($both, $this->theirs);
        $this->app['auth']->forgetGuards();
        $this->actingAs($both)->get($this->url("documents/{$paper->id}/download", $this->theirs))->assertNotFound();
        self::assertSame(0, $given());

        $this->app['auth']->forgetGuards();
        self::assertSame('fixture evidence', $this->actingAs($this->manager())->get($this->url("documents/{$paper->id}/download"))->assertOk()->streamedContent());
        self::assertSame(1, $given());
    }

    #[Test]
    public function every_change_of_status_leaves_a_line_naming_its_entity(): void
    {
        $id = $this->record('breach', 'Fixture secret incident', ['detected_at' => '2026-06-10T08:00:00+00:00']);
        $this->patchJson($this->url("compliance-records/{$id}/status"), ['status' => 'in_progress'])->assertOk();
        $this->patchJson($this->url("compliance-records/{$id}/status"), ['status' => 'closed'])->assertOk();

        $moves = AuditLog::query()->where('subject_id', $id)->where('action', 'like', 'legal.record.%')->orderBy('id')->get()
            ->filter(static fn (AuditLog $row): bool => isset($row->changes['status']))
            ->map(static fn (AuditLog $row): array => [$row->changes['status']['from'], $row->changes['status']['to']])->values()->all();
        self::assertSame([[null, 'open'], ['open', 'in_progress'], ['in_progress', 'closed']], $moves);

        foreach (AuditLog::query()->where('subject_id', $id)->where('action', 'like', 'legal.record.%')->get() as $row) {
            self::assertSame($this->entity()->id, $row->context['legal_entity_id'] ?? null, $row->action);
            self::assertSame($this->manager()->id, $row->user_id);
        }
    }

    /**
     * @param  array<string, int|string>  $ids
     * @return iterable<array{0: string, 1: string, 2: string}> Method, address and the pattern it came from.
     */
    private function addresses(array $ids): iterable
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match(self::AREAS, $route->uri()) !== 1) {
                continue;
            }

            $uri = preg_replace_callback(
                '/\{(\w+)\}/',
                fn (array $part): string => (string) ($ids[$part[1]] ?? self::fail("No fixture for {$part[1]} in {$route->uri()}.")),
                $route->uri(),
            );

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                yield [$method, '/'.$uri, $route->uri()];
            }
        }
    }

    /** @return array<string, int|string> A row of every sort in the first entity, by the name its address gives it. */
    private function oneOfEverything(): array
    {
        $manager = $this->manager();
        $breach = $this->record('breach', 'Fixture secret incident', ['detected_at' => '2026-06-10T08:00:00+00:00', 'aware_at' => '2026-06-12T06:00:00+00:00']);
        $this->record('permit', 'Fixture secret permit', ['permit_type' => 'trade_licence', 'permit_number' => '1', 'covers' => 'x', 'ends_on' => '2026-07-01']);
        $paper = $this->documentOnFile('Fixture secret paper');

        $requirement = $this->actingAs($manager)->postJson($this->url('compliance-requirements'), [
            'module_key' => 'privacy', 'title' => 'Fixture secret requirement', 'source_class' => 'internal_policy',
            'approved_by_name' => 'A Director', 'approved_on' => '2026-01-01', 'due_on' => '2026-06-20',
        ])->assertCreated()->json('data.id');
        $this->postJson($this->url("compliance-requirements/{$requirement}/evidence"), ['legal_document_id' => $paper->id])->assertCreated();
        $this->postJson($this->url("compliance-records/{$breach}/evidence"), ['legal_document_id' => $paper->id])->assertCreated();

        $notice = $this->postJson($this->url("compliance-records/{$breach}/notices"), [
            'purpose' => 'authority_notice', 'language' => 'en', 'recipient' => 'Fixture secret office', 'body' => 'Fixture secret text',
        ])->assertCreated()->json('data.id');
        $workflow = $this->postJson($this->url('compliance-workflows'), [
            'title' => 'Fixture secret workflow', 'module_key' => 'internal_controls', 'steps' => [['title' => 'Fixture secret step']],
        ])->assertCreated()->json('data.id');
        $run = $this->postJson($this->url("compliance-workflows/{$workflow}/runs"))->assertCreated();
        $control = $this->postJson($this->url('internal-controls'), ['control_key' => 'IC-1', 'title' => 'Fixture secret control'])->assertCreated()->json('data.id');
        $this->postJson($this->url("compliance-requirements/{$requirement}/controls"), ['compliance_control_id' => $control])->assertSuccessful();
        $failure = $this->postJson($this->url("internal-controls/{$control}/tests"), [
            'result' => 'ineffective', 'severity' => 'high', 'examined' => ['x'], 'period_start' => '2026-05-01', 'period_end' => '2026-05-31',
        ])->assertCreated()->json('data.exceptions.0.id');

        $list = SanctionsListVersion::query()->create([
            'source_key' => 'sanctions_lists', 'list_key' => 'fixture', 'publisher' => 'F', 'publisher_ar' => 'ف', 'published_at' => '2026-06-14',
            'retrieved_at' => now(), 'entry_count' => 1, 'content_digest' => str_repeat('b', 64),
        ]);
        SanctionsListEntry::query()->create([
            'sanctions_list_version_id' => $list->id, 'entry_reference' => 'L-1', 'entry_kind' => 'person', 'name' => 'Fixture secret person',
            'compared_name' => 'fixture person secret', 'is_alias' => false,
        ]);
        $this->fact(LegalFactKey::DIRECTOR, ['name' => 'Fixture secret person']);
        $match = $this->postJson($this->url('sanctions-runs'), ['everybody_on_file' => true])->assertCreated()->json('data.0.matches.0.id');
        $report = $this->postJson($this->url('compliance-reports/saved'), ['name' => 'Fixture secret report', 'dataset' => 'registers'])->assertCreated()->json('data.id');
        $payer = $this->person('payer', [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $cost = $this->actingAs($payer)->postJson($this->url('legal-cost-entries'), [
            'category' => 'advisor_fee', 'state' => 'incurred', 'amount' => '10', 'currency' => 'AED', 'on_date' => '2026-05-10', 'description' => 'Fixture secret fee',
        ])->assertCreated()->json('data.id');

        return [
            'entity' => $this->entity()->id, 'module' => 'privacy', 'record' => $breach, 'requirement' => $requirement, 'notice' => $notice,
            'workflow' => $workflow, 'run' => $run->json('data.id'), 'step' => $run->json('data.steps.0.id'), 'control' => $control, 'exception' => $failure,
            'match' => $match, 'report' => $report, 'cost' => $cost, 'dataset' => 'registers', 'evidence' => (int) DB::table('compliance_evidence')->where('compliance_requirement_id', $requirement)->value('id'),
        ];
    }
}
