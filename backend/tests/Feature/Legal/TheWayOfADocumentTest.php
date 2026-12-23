<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AiAttachment;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A paper through its real addresses, from being filed to being retired: what a machine read in it
 * is a proposal until a person says so, and its bytes leave only with whoever may see who it names.
 *
 * The papers are invented and built in code.
 */
final class TheWayOfADocumentTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use WorksTheQueue;

    private const FILES = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS];

    private User $filer;

    private User $reader;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->keepLegalDocuments();
        $this->filer = $this->person(self::FILES);
        $this->reader = $this->person([Permissions::LEGAL_VIEW]);
        $this->stranger = $this->person(self::FILES, $this->harbour, $this->harbourBooks);
    }

    #[Test]
    public function it_is_filed_read_confirmed_by_a_person_and_retired(): void
    {
        $filed = $this->filed($this->licencePaper(), 'licence.pdf', ['title' => 'Invented licence', 'title_ar' => 'رخصة مخترعة'])
            ->assertJsonStructure(['data' => ['id', 'legal_entity_id', 'classification', 'title', 'title_ar', 'state', 'sha256', 'extraction_state', 'expires_on', 'expiry_provenance', 'values', 'readings']])
            ->assertJsonPath('data.expires_on', '2027-01-31')->assertJsonPath('data.expiry_provenance', 'ai_proposed')->assertJsonPath('data.expiry_is_authoritative', false)
            ->json('data');
        $row = LegalDocument::query()->withoutGlobalScopes()->findOrFail($filed['id']);
        self::assertSame(
            [(int) $this->cedar->id, 'commercial_licence', 'Invented licence', LegalDocument::ACTIVE, (int) $this->filer->id],
            [(int) $row->legal_entity_id, $row->classification, $row->title, $row->state, (int) $row->recorded_by],
        );

        // Kept under its own entity, sealed, and named by what it is made of.
        $kept = AiAttachment::query()->withoutGlobalScopes()->findOrFail($row->ai_attachment_id);
        self::assertSame([hash('sha256', $this->licencePaper()), $filed['sha256']], [$kept->sha256, $kept->sha256]);
        self::assertStringStartsWith('legal-documents/'.$this->cedar->id.'/', $kept->path);
        self::assertStringNotContainsString('CN-1234567', (string) Storage::disk('local')->get($kept->path));

        // What was read is a proposal, and one a person confirms becomes a fact with its line.
        $number = collect($filed['values'])->firstWhere('kind', 'licence');
        self::assertSame(['proposed', 'CN-1234567', null], [$number['state'], $number['value']['number'], $number['decided_by']]);
        $confirmed = $this->on($filed['id'], 'values/'.$number['id'].'/confirmation', ['value_sha256' => $number['value_sha256']])->assertOk()->json('data.values');
        self::assertSame('confirmed', collect($confirmed)->firstWhere('kind', 'licence')['state']);
        $fact = LegalEntityFact::query()->withoutGlobalScopes()->where('legal_document_id', $row->id)->where('fact_key', 'document_identifier')->where('provenance', 'verified')->sole();
        self::assertSame([(int) $this->cedar->id, (int) $this->filer->id, 1, 2], [(int) $fact->legal_entity_id, (int) $fact->verified_by, $fact->cited_page, $fact->cited_line]);

        $this->on($filed['id'], 'expiry-verification', ['expires_on' => '2027-01-31'])->assertOk()
            ->assertJsonPath('data.expiry_provenance', 'verified')->assertJsonPath('data.expiry_is_authoritative', true);
        $this->on($filed['id'], 'retirement', ['reason' => 'It was replaced.'])->assertOk()->assertJsonPath('data.state', LegalDocument::RETIRED);
        $this->assertDatabaseHas('legal_documents', [
            'id' => $row->id, 'state' => LegalDocument::RETIRED, 'expires_on' => '2027-01-31', 'expiry_provenance' => 'verified', 'expiry_verified_by' => $this->filer->id,
        ]);

        $this->actingAs($this->reader)->getJson($this->documentsUrl())->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['legal_entity_id', 'total', 'per_page', 'current_page', 'last_page', 'withheld_count', 'parties_visible', 'summary']])
            ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.parties_visible', false)->assertJsonPath('data.0.id', $filed['id']);

        $steps = ['legal.document.recorded', 'legal.document.value_confirmed', 'legal.document.expiry_verified', 'legal.document.retired'];
        self::assertSame(
            array_map(fn (string $step): array => [$step, $this->filer->id], $steps),
            AuditLog::query()->whereIn('action', $steps)->orderBy('id')->get()->map(static fn (AuditLog $entry): array => [$entry->action, $entry->user_id])->all(),
        );
    }

    #[Test]
    public function every_step_is_shut_to_a_reader_and_there_is_no_such_paper_for_another_company(): void
    {
        $filed = $this->filed($this->licencePaper(), 'licence.pdf')->json('data');
        $number = collect($filed['values'])->firstWhere('kind', 'licence');
        $before = LegalDocument::query()->withoutGlobalScopes()->findOrFail($filed['id'])->getAttributes();

        foreach ([
            'values/'.$number['id'].'/confirmation' => ['value_sha256' => $number['value_sha256']],
            'expiry-verification' => ['expires_on' => '2027-01-31'],
            'readings' => [],
            'retirement' => ['reason' => 'It was replaced.'],
        ] as $step => $said) {
            $this->on($filed['id'], $step, $said, $this->reader)->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
            $this->on($filed['id'], $step, $said, $this->stranger)->assertNotFound()->assertJsonPath('error', 'not_found');

            // Under their own entity's address it is not found either.
            $this->actingAs($this->stranger)->postJson($this->documentsUrl($this->harbour).'/'.$filed['id'].'/'.$step, $said)->assertNotFound();
        }

        $this->filed($this->licencePaper('28/02/2027'), 'another.pdf', by: $this->reader)->assertForbidden();
        $this->filed($this->licencePaper('28/02/2027'), 'another.pdf', by: $this->stranger)->assertNotFound();

        self::assertSame($before, LegalDocument::query()->withoutGlobalScopes()->findOrFail($filed['id'])->getAttributes());
        self::assertSame(1, LegalDocument::query()->withoutGlobalScopes()->count());
        self::assertSame(1, AiAttachment::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->stranger)->getJson($this->documentsUrl())->assertNotFound();
        $this->actingAs($this->stranger)->getJson($this->documentsUrl().'/'.$filed['id'])->assertNotFound();
        $this->actingAs($this->stranger)->getJson('/api/v1/legal/documents')->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->person([Permissions::LEGAL_MANAGE_DOCUMENTS]))->getJson($this->documentsUrl())->assertForbidden();
    }

    #[Test]
    public function its_bytes_leave_only_with_whoever_may_see_who_it_names(): void
    {
        $filed = $this->filed($this->licencePaper(), 'licence.pdf')->json('data');
        $file = $this->documentsUrl().'/'.$filed['id'].'/download';

        $this->actingAs($this->reader)->getJson($file)->assertForbidden();
        $this->actingAs($this->filer)->getJson($file)->assertForbidden()->assertJsonPath('problems', ['withheld:file']);
        $this->actingAs($this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]))->getJson($file)->assertForbidden();
        $this->actingAs($this->stranger)->getJson($file)->assertNotFound();

        $may = $this->person([...self::FILES, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        self::assertSame($this->licencePaper(), $this->actingAs($may)->get($file)->assertOk()->streamedContent());
    }

    /** Filed as a picture nothing could read, and read by a worker once something can. */
    #[Test]
    public function a_scan_is_read_by_a_worker_in_the_name_of_whoever_asked(): void
    {
        $filed = $this->filed($this->scannedPdf(), 'scan.pdf')
            ->assertJsonPath('data.extraction_state', 'no_text_layer')->assertJsonPath('data.values', [])->assertJsonPath('data.expires_on', null)
            ->json('data');
        $this->connectTextRecognition(["TRADE LICENCE\nLicence No: CN-7654321\nExpiry Date: 30/06/2027"]);
        $this->workWaits();

        $this->on($filed['id'], 'readings')->assertAccepted()
            ->assertJsonPath('data.id', $filed['id'])->assertJsonPath('data.status', 'queued')->assertJsonStructure(['meta' => ['note', 'note_ar']]);
        self::assertSame(['ReadLegalDocument'], $this->waitingWork('reading'));
        $this->seen($filed['id'])->assertJsonPath('data.extraction_state', 'no_text_layer');

        $this->aWorkerComes('reading');

        $seen = $this->seen($filed['id'])->assertJsonPath('data.extraction_state', 'extracted')
            ->assertJsonPath('data.expires_on', '2027-06-30')->assertJsonPath('data.expiry_provenance', 'ai_proposed')->json('data');
        $number = collect($seen['values'])->firstWhere('kind', 'licence');
        self::assertSame(['proposed', 'CN-7654321', true], [$number['state'], $number['value']['number'], $number['quote_withheld']]);
        self::assertSame(
            [[1, 'scanned_pages', null, (int) $this->filer->id], [2, null, 'test-recogniser', (int) $this->filer->id]],
            LegalDocumentExtraction::query()->withoutGlobalScopes()->where('legal_document_id', $filed['id'])->orderBy('version')->get()
                ->map(static fn (LegalDocumentExtraction $reading): array => [$reading->version, $reading->failure, $reading->recogniser, (int) $reading->read_by])->all(),
        );
        $this->actingAs($this->stranger)->getJson($this->documentsUrl().'/'.$filed['id'])->assertNotFound();
    }

    /** @param  array<string, mixed>  $fields */
    private function filed(string $bytes, string $name, array $fields = [], ?User $by = null): TestResponse
    {
        $answer = $this->actingAs($by ?? $this->filer)->postJson($this->documentsUrl(), ['file' => $this->paper($bytes, $name), 'classification' => 'commercial_licence'] + $fields);

        return $by === null ? $answer->assertCreated() : $answer;
    }

    /** @param  array<string, mixed>  $said */
    private function on(int $document, string $step, array $said = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->filer)->postJson($this->documentsUrl().'/'.$document.'/'.$step, $said);
    }

    private function seen(int $document): TestResponse
    {
        return $this->actingAs($this->reader)->getJson($this->documentsUrl().'/'.$document)->assertOk();
    }
}
