<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalCorrespondence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A letter through its real addresses, from the day it arrives to the receipt for its answer: one
 * person writes, another lets it go, and a third reads that there is one and not what it says.
 *
 * The authority and its letter are invented. The platform hands nothing over by itself.
 */
final class TheWayOfALetterTest extends TestCase
{
    use HandlesLetters;
    use RefreshDatabase;
    use WorksTheQueue;

    private const WRITES = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS];

    private const WORDS = ['paragraphs' => [[
        'kind' => 'statement',
        'text' => 'We refer to your letter and will answer it in full.',
        'text_ar' => 'نشير إلى كتابكم وسنجيب عليه كاملاً.',
        'rests_on' => [['kind' => 'letter']],
    ]]];

    private User $writer;

    private User $reader;

    private User $stranger;

    /** May let a letter go out, and does not see who it names. */
    private User $releases;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->handleLetters();
        $this->writer = $this->person(self::WRITES);
        $this->reader = $this->person([Permissions::LEGAL_VIEW]);
        $this->releases = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->stranger = $this->person([...self::WRITES, Permissions::LEGAL_APPROVE_ACTIONS], $this->harbour, $this->harbourBooks);
    }

    #[Test]
    public function it_arrives_is_answered_and_the_answer_goes_out_on_another_persons_word(): void
    {
        $letter = $this->letterArrives(by: $this->writer);
        self::assertSame(['incoming', 'received', DocumentDisclosure::MASK, true, 'blocked', false], [
            $letter['direction'], $letter['state'], $letter['subject'], $letter['masked'], $letter['transmission'], $letter['deadline_actionable'],
        ]);
        $this->assertDatabaseHas('legal_correspondence', [
            'id' => $letter['id'], 'legal_entity_id' => $this->cedar->id, 'direction' => 'incoming', 'subject' => 'Audited statements for 2026',
            'recorded_by' => $this->writer->id, 'legal_document_id' => $letter['legal_document_id'],
        ]);

        // The day the machine read counts for nothing until somebody who read the letter says so.
        $this->steps($letter['id'], 'extraction-review', ['field' => 'response_due_at', 'value' => '2027-02-28', 'zone' => 'Asia/Kuwait'])->assertOk()
            ->assertJsonPath('data.deadline_actionable', true)->assertJsonPath('data.deadline.on', '2027-02-28');
        $this->steps($letter['id'], 'requirements', ['title' => 'The audited statements for 2026'])->assertCreated();

        $reply = $this->steps($letter['id'], 'reply')->assertCreated()->assertJsonPath('data.direction', 'outgoing')
            ->assertJsonPath('data.state', 'internal_draft')->assertJsonPath('data.replies_to_id', $letter['id'])->json('data');
        $this->steps($reply['id'], 'drafts', self::WORDS + ['based_on_version' => $reply['draft']['version']])->assertCreated()->assertJsonPath('data.draft.version', 2);
        $asked = $this->steps($reply['id'], 'approval-request')->assertCreated()
            ->assertJsonPath('data.operation', 'legal.correspondence.send')->assertJsonPath('data.status', Approval::PENDING)->assertJsonPath('meta.transmission', 'blocked')
            ->json('data');

        $sent = ['to' => 'sent', 'approval_id' => $asked['approval_id'], ...self::RECEIPT, 'proof_received_on' => '2027-01-20'];
        $this->steps($reply['id'], 'state', $sent)->assertUnprocessable();
        $this->agrees($asked, $this->writer)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        $this->agrees($asked, $this->releases)->assertOk()->assertJsonPath('data.status', Approval::APPROVED);
        $this->steps($reply['id'], 'state', $sent)->assertOk()->assertJsonPath('data.state', 'sent')->assertJsonPath('data.transmission', 'blocked');

        // Handed over by a person, on one approval, and only once.
        $this->steps($reply['id'], 'state', $sent)->assertUnprocessable();
        $approval = Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval_id']);
        self::assertSame(
            [(int) $this->writer->id, (int) $this->releases->id, (int) $this->writer->id],
            [(int) $approval->requested_by, (int) $approval->decided_by, (int) $approval->consumed_by],
        );
        $this->assertDatabaseHas('legal_correspondence', ['id' => $reply['id'], 'direction' => 'outgoing', 'state' => 'sent', 'replies_to_id' => $letter['id']]);
        $this->assertDatabaseHas('legal_correspondence', ['id' => $letter['id'], 'response_due_reviewed_by' => $this->writer->id]);

        $list = $this->actingAs($this->reader)->getJson($this->lettersUrl())->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['legal_entity_id', 'total', 'per_page', 'current_page', 'last_page', 'withheld_count', 'parties_visible', 'summary', 'next_to_answer', 'transmission']])
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.parties_visible', false);
        self::assertStringNotContainsString('Audited statements', (string) $list->getContent());

        $wrote = ['legal.correspondence.opened', 'legal.correspondence.extraction_reviewed', 'legal.correspondence.requirement_added', 'legal.correspondence.approval_requested'];
        self::assertSame([], array_diff($wrote, AuditLog::query()->where('user_id', $this->writer->id)->pluck('action')->all()));
        self::assertSame([$this->releases->id], AuditLog::query()->where('action', 'legal.approval.granted')->pluck('user_id')->all());
    }

    #[Test]
    public function every_step_is_shut_to_a_reader_and_there_is_no_such_letter_for_another_company(): void
    {
        $letter = $this->letterArrives(by: $this->writer);
        $reply = $this->steps($letter['id'], 'reply')->assertCreated()->json('data');
        $words = self::WORDS + ['based_on_version' => $reply['draft']['version']];
        $stored = fn (): array => DB::table('legal_correspondence')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
        $before = $stored();

        foreach ([
            [$letter['id'], 'extraction-review', ['field' => 'response_due_at', 'value' => '2027-02-28', 'zone' => 'Asia/Kuwait']],
            [$letter['id'], 'requirements', ['title' => 'The audited statements for 2026']],
            [$letter['id'], 'state', ['to' => 'under_review']],
            [$letter['id'], 'reply', []],
            [$reply['id'], 'drafts', $words],
            [$reply['id'], 'approval-request', []],
        ] as [$which, $step, $said]) {
            $this->steps($which, $step, $said, $this->reader)->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
            $this->steps($which, $step, $said, $this->releases)->assertForbidden();
            $this->steps($which, $step, $said, $this->stranger)->assertNotFound()->assertJsonPath('error', 'not_found');
        }

        $another = ['direction' => 'incoming', 'classification' => 'information_request', 'subject' => 'Another letter', 'subject_ar' => 'كتاب آخر', 'received_on' => '2027-01-15'] + self::RECEIPT;
        $this->actingAs($this->reader)->postJson($this->lettersUrl(), $another)->assertForbidden();
        $this->actingAs($this->stranger)->postJson($this->lettersUrl(), $another)->assertNotFound();
        self::assertSame($before, $stored());

        // Letting it go is one person's of this company, and another company's approver finds nothing to decide.
        $this->steps($reply['id'], 'drafts', $words)->assertCreated();
        $asked = $this->steps($reply['id'], 'approval-request')->assertCreated()->json('data');
        $this->agrees($asked, $this->reader)->assertForbidden();
        $this->agrees($asked, $this->stranger)->assertNotFound();
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval_id'])->status);

        $this->actingAs($this->stranger)->getJson($this->lettersUrl())->assertNotFound();
        $this->actingAs($this->stranger)->getJson($this->lettersUrl().'/'.$letter['id'])->assertNotFound();
        $this->actingAs($this->stranger)->getJson('/api/v1/legal/correspondence')->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->person([Permissions::LEGAL_MANAGE_DOCUMENTS]))->getJson($this->lettersUrl())->assertForbidden();
    }

    /** Recorded beside a picture nothing could read, and told by when to answer once a worker has read it. */
    #[Test]
    public function what_a_worker_reads_in_a_scanned_letter_is_put_beside_it_and_decides_nothing(): void
    {
        $letter = $this->letterArrives($this->scannedPdf(), by: $this->writer);
        self::assertSame(['not_read', null, false], [$letter['response_due_state'], $letter['response_due_at'], $letter['deadline_actionable']]);
        $this->connectTextRecognition(["Letter No: STO/2027/0412\nPlease provide the ledger of 2026.\nPlease reply no later than 28 February 2027."]);
        $this->workWaits();

        $this->actingAs($this->writer)->postJson($this->documentsUrl().'/'.$letter['legal_document_id'].'/readings')->assertAccepted();
        self::assertSame(['ReadLegalDocument'], $this->waitingWork('reading'));
        self::assertSame('not_read', $this->letter($letter['id'], $this->reader)['response_due_state']);

        $this->aWorkerComes('reading');

        $read = $this->letter($letter['id'], $this->reader);
        self::assertSame(
            ['stated', '2027-02-28', 'unconfirmed', 'page 1, line 3', false, 'received'],
            [$read['response_due_state'], $read['deadline']['on'], $read['deadline']['position'], $read['response_due_citation'], $read['deadline_actionable'], $read['state']],
        );
        $row = LegalCorrespondence::query()->withoutGlobalScopes()->findOrFail($letter['id']);
        self::assertSame(['Please provide the ledger of 2026.', 'STO/2027/0412', null], [$row->requested_action, $row->authority_reference, $row->response_due_reviewed_by]);
        $this->actingAs($this->stranger)->getJson($this->lettersUrl().'/'.$letter['id'])->assertNotFound();
    }

    /** @param  array<string, mixed>  $said */
    private function steps(int $letter, string $step, array $said = [], ?User $by = null): TestResponse
    {
        return $this->onLetter($letter, $step, $said, $by ?? $this->writer);
    }

    /** @param  array<string, mixed>  $asked */
    private function agrees(array $asked, User $who): TestResponse
    {
        return $this->decide(['id' => $asked['approval_id'], 'digest' => $asked['payload_digest']], by: $who);
    }
}
