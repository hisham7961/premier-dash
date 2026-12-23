<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalCorrespondence;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/** What a letter gives people to do, the papers in its file, and the trail all of it leaves. */
final class CorrespondenceWorkTest extends TestCase
{
    use HandlesLetters, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handleLetters();
    }

    /* ── What has to be found to send ──────────────────────────────────────────────────────── */

    #[Test]
    public function an_empty_list_is_not_a_complete_one(): void
    {
        self::assertSame(
            ['required' => 0, 'satisfied' => 0, 'missing' => 0, 'outstanding' => 0, 'complete' => null],
            $this->letterRecorded()['checklist'],
        );
    }

    #[Test]
    public function the_list_is_complete_only_when_everything_required_has_a_paper(): void
    {
        $letter = $this->letterRecorded()['id'];
        $licence = $this->file($this->licencePaper(), 'licence.pdf');
        $first = $this->lists($letter, 'Trade licence');
        $second = $this->lists($letter, 'Audited statements');
        $this->lists($letter, 'A covering note', false);

        $this->settles($letter, $first, 'satisfied', $licence['id'])->assertOk();
        self::assertSame(['required' => 2, 'satisfied' => 1, 'missing' => 0, 'outstanding' => 1, 'complete' => false], $this->letter($letter)['checklist']);

        // Saying there is none is an answer, and it is not the paper.
        $this->settles($letter, $second, 'missing', null, 'The auditor has not signed them yet.')->assertOk();
        self::assertSame(['required' => 2, 'satisfied' => 1, 'missing' => 1, 'outstanding' => 0, 'complete' => false], $this->letter($letter)['checklist']);

        $this->settles($letter, $second, 'satisfied', $licence['id'])->assertOk();
        self::assertTrue($this->letter($letter)['checklist']['complete'], 'the optional one is still open and does not hold it up');
    }

    #[Test]
    public function a_paper_that_stops_being_current_stops_answering(): void
    {
        $letter = $this->letterRecorded()['id'];
        $licence = $this->file($this->licencePaper(), 'licence.pdf');
        $item = $this->lists($letter, 'Trade licence');
        $this->settles($letter, $item, 'satisfied', $licence['id'])->assertOk();
        self::assertTrue($this->letter($letter)['checklist']['complete']);

        $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$licence['id'].'/retirement', ['reason' => 'Replaced'])->assertOk();

        $seen = $this->letter($letter);
        self::assertFalse($seen['checklist']['complete']);
        self::assertFalse($seen['requirements'][0]['is_answered']);
        self::assertSame('satisfied', $seen['requirements'][0]['state'], 'what somebody decided is still what they decided');
    }

    #[Test]
    public function an_item_is_found_only_by_a_paper_that_is_there(): void
    {
        $this->connectAScanner();
        $letter = $this->letterRecorded()['id'];
        $item = $this->lists($letter, 'Trade licence');
        $aside = $this->file($this->pdf(['X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*']), 'bad.pdf');

        foreach ([
            [['state' => 'satisfied'], 'required:document'],
            [['state' => 'missing', 'legal_document_id' => $aside['id']], 'unexpected:document'],
            [['state' => 'satisfied', 'legal_document_id' => 999999], 'unknown:document'],
            [['state' => 'satisfied', 'legal_document_id' => $aside['id']], 'quarantined:file'],
        ] as [$body, $problem]) {
            $this->onLetter($letter, 'requirements/'.$item, $body, null, 'PATCH')->assertStatus(422)->assertJsonPath('problems', [$problem]);
        }

        // The same paper as the letter itself, or as a receipt, proves nothing either.
        $this->actingAs($this->clerk())->postJson($this->lettersUrl(), [
            'direction' => 'incoming', 'classification' => 'other', 'subject' => 'x', 'received_on' => '2027-01-15', 'proof_document_id' => $aside['id'],
        ])->assertStatus(422)->assertJsonPath('problems', ['quarantined:file']);
    }

    #[Test]
    public function a_paper_set_aside_cannot_be_put_up_to_go_out(): void
    {
        $this->connectAScanner();
        $aside = $this->file($this->pdf(['X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*']), 'bad.pdf');
        $ours = $this->actingAs($this->clerk())->postJson($this->lettersUrl(), [
            'direction' => 'outgoing', 'classification' => 'other', 'subject' => 'Our letter', 'legal_document_id' => $aside['id'],
        ])->assertCreated()->json('data.id');

        $this->onLetter($ours, 'approval-request')->assertStatus(422)->assertJsonPath('problems', ['quarantined:file']);
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->count());
    }

    /** What an authority asked for is the last thing to lose before somebody has answered it. */
    #[Test]
    public function the_papers_of_an_open_letter_outlive_their_day_and_go_once_it_is_finished_with(): void
    {
        $receipt = $this->file($this->pdf(['Handed in at the counter']), 'receipt.pdf')['id'];
        $cited = $this->file($this->pdf(['The auditor is Example Auditors.']), 'engagement.pdf')['id'];
        $licence = $this->file($this->licencePaper(), 'licence.pdf')['id'];
        $notice = $this->letterArrives(null, ['proof_document_id' => $receipt]);
        $item = $this->onLetter($notice['id'], 'requirements', ['title' => 'Trade licence', 'finding_id' => $notice['paper']['demands'][1]['id']])
            ->assertCreated()->json('data.requirements.0');
        $this->settles($notice['id'], $item['id'], 'satisfied', $licence)->assertOk();
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data.id');
        $this->writes($reply, [[
            'kind' => 'statement', 'text' => 'Our auditor is Example Auditors.', 'text_ar' => 'مدققنا هو Example Auditors.',
            'rests_on' => [['kind' => 'document', 'document_id' => $cited, 'quote' => 'The auditor is Example Auditors.']],
        ]])->assertCreated();
        $asked = $this->putUp($reply);
        $this->decide($asked)->assertOk();

        $waitFor = fn (): array => array_map(
            fn (int $id): ?string => $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$id)->json('data.removal_waits_for'),
            ['its words' => $notice['paper']['document']['id'], 'proof it came' => $receipt, 'goes with the answer' => $licence, 'cited in it' => $cited],
        );
        $all = static fn (?string $for): array => array_fill_keys(['its words', 'proof it came', 'goes with the answer', 'cited in it'], $for);
        self::assertSame($all(null), $waitFor());
        DB::table('legal_documents')->update(['retain_until' => '2027-01-18']);
        self::assertSame($all('letter'), $waitFor());

        $this->artisan('premier:prune-legal-documents', ['--dry-run' => true])
            ->expectsOutputToContain('0 file(s) past their retention would be removed; 0 kept by a legal hold, 4 for a letter still open.')->assertSuccessful();
        $this->artisan('premier:prune-legal-documents')
            ->expectsOutputToContain('0 file(s) past their retention removed; 0 kept by a legal hold, 4 for a letter still open.')->assertSuccessful();

        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $asked['id']] + self::RECEIPT)->assertOk();
        self::assertSame($all('purge'), $waitFor());
        $this->artisan('premier:prune-legal-documents')
            ->expectsOutputToContain('4 file(s) past their retention removed; 0 kept by a legal hold, 0 for a letter still open.')->assertSuccessful();
        self::assertSame($all(null), $waitFor());

        // Two of its lines were copied into the letter: one nobody confirmed, one an item was taken from.
        self::assertStringContainsString('audited financial statements', (string) $notice['requested_action']);
        self::assertStringContainsString('trade licence', (string) $item['quote']);
        $after = $this->letter($notice['id']);
        self::assertSame([null, null, null], [$after['requested_action'], $after['requested_action_citation'], $after['requested_action_confidence']]);
        self::assertSame(['Trade licence', null, 2], [$after['requirements'][0]['title'], $after['requirements'][0]['quote'], $after['requirements'][0]['cited_page']]);
    }

    #[Test]
    public function a_letter_of_ours_keeps_its_paper_until_it_is_sent_or_withdrawn_and_what_somebody_confirmed_stays(): void
    {
        $text = $this->file($this->pdf(['Our letter']), 'ours.pdf')['id'];
        $ours = $this->letterRecorded(['direction' => 'outgoing', 'legal_document_id' => $text, 'received_on' => null])['id'];
        $theirs = $this->letterArrives();
        $this->onLetter($theirs['id'], 'extraction-review', ['field' => 'requested_action', 'value' => $theirs['requested_action']])->assertOk();
        DB::table('legal_documents')->update(['retain_until' => '2027-01-18']);

        $this->artisan('premier:prune-legal-documents')->expectsOutputToContain('0 file(s) past their retention removed; 0 kept by a legal hold, 2 for')->assertSuccessful();

        $this->onLetter($ours, 'state', ['to' => 'withdrawn'])->assertOk();
        $this->onLetter($theirs['id'], 'state', ['to' => 'closed'])->assertOk();
        $this->artisan('premier:prune-legal-documents')->expectsOutputToContain('2 file(s) past their retention removed')->assertSuccessful();
        self::assertSame($theirs['requested_action'], $this->letter($theirs['id'])['requested_action']);
    }

    #[Test]
    public function an_item_taken_from_the_letter_keeps_its_place_there(): void
    {
        $letter = $this->letterArrives();
        $demand = $letter['paper']['demands'][1];

        $item = $this->onLetter($letter['id'], 'requirements', ['title' => 'Trade licence', 'finding_id' => $demand['id']])
            ->assertCreated()->json('data.requirements.0');

        self::assertSame('Kindly submit a copy of the current trade licence.', $item['quote']);
        self::assertSame([2, 2], [$item['cited_page'], $item['cited_line']]);

        $other = $this->letterRecorded()['id'];
        $this->onLetter($other, 'requirements', ['title' => 'x', 'finding_id' => $demand['id']])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:passage']);
        // An item belongs to its letter, whatever address it is asked for at.
        $this->onLetter($other, 'requirements/'.$item['id'], ['state' => 'missing'], null, 'PATCH')->assertNotFound();
        $this->onLetter($other, 'requirements/'.$item['id'], [], null, 'DELETE')->assertNotFound();
    }

    /* ── Work on the shared board ──────────────────────────────────────────────────────────── */

    #[Test]
    public function a_task_from_a_letter_is_on_the_shared_board_with_who_and_by_when(): void
    {
        $letter = $this->letterRecorded()['id'];
        $this->deadlineConfirmed($letter, '2027-02-10');
        $colleague = $this->colleague();

        $this->onLetter($letter, 'tasks', ['title' => 'Get the statements signed', 'target_on' => '2027-02-01', 'assign_to' => $colleague->id])->assertCreated();

        $task = $this->board($colleague)->json('data.0');
        self::assertSame('correspondence_action', $task['kind']);
        self::assertSame([$colleague->id, $colleague->name], [$task['assigned_to'], $task['assignee_name']]);
        self::assertSame(['2027-02-01', '2027-02-10', null], [$task['target_on'], $task['statutory_due_on'], $task['deadline_absence']]);
        self::assertSame($letter, $task['subject']['id']);
        self::assertSame([$task['id']], array_column($this->letter($letter)['tasks'], 'id'));

        // It is on the letter's own page too, and says who on the timeline.
        self::assertContains('task_opened', array_column($this->letter($letter)['timeline'], 'kind'));
    }

    #[Test]
    public function a_day_nobody_confirmed_gives_a_task_no_deadline(): void
    {
        $letter = $this->letterArrives()['id'];
        $this->onLetter($letter, 'tasks', ['title' => 'Read it'])->assertCreated();

        $task = $this->board($this->clerk())->json('data.0');
        self::assertNull($task['statutory_due_on']);
        self::assertSame('the_date_was_read_and_nobody_confirmed_it', $task['deadline_absence']);

        $this->deadlineConfirmed($letter, '2027-02-28');
        self::assertSame('2027-02-28', $this->board($this->clerk())->json('data.0.statutory_due_on'));
    }

    #[Test]
    public function work_is_given_only_to_somebody_who_can_open_the_letter(): void
    {
        $letter = $this->letterRecorded()['id'];
        $outsider = $this->person([Permissions::LEGAL_VIEW], $this->harbour, $this->harbourBooks);
        $noLaw = $this->person([Permissions::FINANCE_VIEW]);
        $gone = $this->colleague();

        foreach ([[$outsider, 'the_person_does_not_reach_this_entity'], [$noLaw, 'the_person_may_not_read_legal_work']] as [$person, $problem]) {
            $this->onLetter($letter, 'tasks', ['title' => 'x', 'assign_to' => $person->id])->assertStatus(422)->assertJsonPath('problems', [$problem]);
        }

        $offered = array_column($this->actingAs($this->clerk())->getJson('/api/v1/legal/tasks/people?kind=correspondence_action&letter='.$letter.'&entity='.LegalCorrespondence::query()->withoutGlobalScopes()->findOrFail($letter)->legal_entity_id)->assertOk()->json('data'), 'id');
        self::assertContains($gone->id, $offered);
        self::assertNotContains($outsider->id, $offered);
        self::assertNotContains($noLaw->id, $offered);

        // Deleting the person deletes nobody's work.
        $this->onLetter($letter, 'tasks', ['title' => 'Stays', 'assign_to' => $gone->id])->assertCreated();
        DB::table('users')->where('id', $gone->id)->delete();
        $left = $this->board($this->clerk())->assertOk()->json('data.0');
        self::assertSame(['Stays', null], [$left['title'], $left['assigned_to']]);
    }

    #[Test]
    public function ones_own_list_offers_no_done_that_would_be_refused_and_leads_to_the_letter(): void
    {
        $letter = $this->letterRecorded()['id'];
        $colleague = $this->colleague();
        $this->onLetter($letter, 'tasks', ['title' => 'Get the statements signed', 'assign_to' => $colleague->id])->assertCreated();

        $mine = $this->actingAs($colleague)->getJson('/api/v1/legal/inbox')->assertOk()->json('data.0');
        self::assertSame('correspondence_action', $mine['what']['code']);
        self::assertFalse($mine['closes_here']);
        self::assertStringStartsWith('/legal/correspondence/'.$letter, (string) $mine['link']);
    }

    #[Test]
    public function work_is_finished_with_what_was_done_and_the_trail_names_the_company(): void
    {
        $letter = $this->letterRecorded()['id'];
        $this->onLetter($letter, 'tasks', ['title' => 'Get the statements signed'])->assertCreated();
        $task = $this->board($this->clerk())->json('data.0');
        self::assertTrue($task['closes_on_evidence']);
        $change = fn (array $to): TestResponse => $this->actingAs($this->clerk())->patchJson('/api/v1/legal/tasks/'.$task['id'], $to);

        $change(['state' => 'in_progress'])->assertOk();
        $change(['state' => 'done'])->assertStatus(422)->assertJsonPath('problems', ['this_kind_closes_on_evidence:correspondence_action']);
        $change(['state' => 'done', 'completion_document_id' => 999999])->assertStatus(422)->assertJsonPath('problems', ['unknown:completion_document']);

        $signed = $this->file($this->contractPaper(), 'signed.pdf');
        $change(['state' => 'done', 'completion_note' => 'Signed on the 19th.', 'completion_document_id' => $signed['id']])->assertOk();

        $done = Task::query()->withoutGlobalScopes()->findOrFail($task['id']);
        self::assertSame(['done', 'Signed on the 19th.', $signed['id']], [$done->state, $done->completion_note, (int) $done->completion_document_id]);
        self::assertContains('work', collect($this->letter($letter)['evidence'])->firstWhere('id', $signed['id'])['held_as']);

        $closed = AuditLog::query()->where('subject_type', Task::class)->where('subject_id', $task['id'])->orderByDesc('id')->firstOrFail();
        self::assertSame((int) $this->cedarBooks->id, (int) $closed->company_id);
    }

    #[Test]
    public function what_a_task_says_about_a_letter_costs_what_the_letter_costs(): void
    {
        $letter = $this->letterRecorded()['id'];
        $this->onLetter($letter, 'tasks', ['title' => 'Write to the named person', 'detail' => 'About their shares'])->assertCreated();

        $row = $this->board($this->onlooker())->json('data.0');
        self::assertTrue($row['masked']);
        self::assertSame([null, null], [$row['title'], $row['detail']]);

        $page = (string) $this->onLetter($letter, '', [], $this->onlooker(), 'GET')->assertOk()->getContent();
        self::assertStringNotContainsString('named person', $page);
        self::assertStringNotContainsString('their shares', $page);
    }

    /* ── The papers in its file ────────────────────────────────────────────────────────────── */

    #[Test]
    public function a_paper_is_handed_over_through_its_letter_and_only_through_its_letter(): void
    {
        $paper = $this->noticePaper();
        $letter = $this->letterArrives($paper);
        $other = $this->file($this->licencePaper(), 'licence.pdf');

        $answer = $this->onLetter($letter['id'], 'evidence/'.$letter['legal_document_id'].'/download', [], null, 'GET')->assertOk();
        self::assertSame($paper, $answer->streamedContent());
        self::assertStringStartsWith('attachment', (string) $answer->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $answer->headers->get('X-Content-Type-Options'));

        $row = AuditLog::query()->where('action', 'legal.document.downloaded')->sole();
        self::assertSame((int) $this->cedarBooks->id, (int) $row->company_id);
        self::assertSame($letter['id'], $row->context['correspondence_id']);

        // It exists, this reader may have it, and it is not a paper of this letter.
        $this->onLetter($letter['id'], 'evidence/'.$other['id'].'/download', [], null, 'GET')->assertNotFound();
        $this->onLetter($letter['id'], 'evidence/'.$letter['legal_document_id'].'/download', [], $this->onlooker(), 'GET')->assertForbidden();
    }

    #[Test]
    public function a_paper_from_a_company_since_lost_is_not_handed_over_through_a_letter(): void
    {
        $letter = $this->letterArrives();
        DB::table('ai_attachments')->update(['company_ids' => json_encode([(int) $this->cedarBooks->id, (int) $this->harbourBooks->id])]);

        $answer = $this->onLetter($letter['id'], 'evidence/'.$letter['legal_document_id'].'/download', [], null, 'GET')->assertForbidden();
        self::assertTrue($answer->json('data.withheld'));
        self::assertSame(0, AuditLog::query()->where('action', 'legal.document.downloaded')->count());
    }

    /* ── What waits to be approved about a company since lost ──────────────────────────────── */

    #[Test]
    public function an_approval_says_nothing_of_a_letter_from_a_company_the_reader_lost(): void
    {
        $reply = (int) $this->onLetter($this->letterArrives()['id'], 'reply')->json('data.id');
        $this->writes($reply)->assertCreated();
        $asked = $this->onLetter($reply, 'approval-request', ['note' => 'For the Al-X shares matter'])->assertCreated()->json('data');
        $request = ['id' => $asked['approval_id'], 'digest' => $asked['payload_digest']];
        DB::table('legal_correspondence')->where('id', $reply)->update(['company_id' => $this->harbourBooks->id]);

        $queue = $this->actingAs($this->approver())->getJson('/api/v1/legal/approvals')->assertOk();
        self::assertSame([$request['id']], array_column($queue->json('data'), 'id'), 'the request is there');
        self::assertFalse($queue->json('data.0.may_decide'));
        self::assertStringNotContainsString('Al-X', (string) $queue->getContent());

        $one = $this->actingAs($this->approver())->getJson('/api/v1/legal/approvals/'.$request['id'])->assertOk();
        self::assertNull($one->json('data.payload'));
        self::assertSame('it_is_about_a_company_you_do_not_reach', $one->json('data.payload_withheld_because'));
        self::assertStringNotContainsString('answer it in full', (string) $one->getContent());

        foreach (['approval', 'refusal'] as $answer) {
            $this->decide($request, $answer)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        }
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($request['id'])->status);
    }

    #[Test]
    public function a_request_about_a_letter_the_reader_lost_does_not_wait_for_them_and_leads_nowhere(): void
    {
        $reply = (int) $this->onLetter($this->letterArrives()['id'], 'reply')->json('data.id');
        $this->writes($reply)->assertCreated();
        $this->onLetter($reply, 'approval-request')->assertCreated();
        $shown = fn (): array => [
            $this->actingAs($this->approver())->getJson('/api/v1/legal/inbox')->assertOk()->json('meta.waiting'),
            parse_url((string) $this->getJson('/api/v1/legal/approvals')->assertOk()->json('data.0.record'), PHP_URL_PATH),
        ];

        self::assertSame([1, '/legal/correspondence/'.$reply], $shown());
        DB::table('legal_correspondence')->where('id', $reply)->update(['company_id' => $this->harbourBooks->id]);
        self::assertSame([0, ''], $shown());
    }

    #[Test]
    public function a_note_beside_a_request_is_for_whoever_may_read_the_letter(): void
    {
        $reply = (int) $this->onLetter($this->letterArrives()['id'], 'reply')->json('data.id');
        $this->writes($reply)->assertCreated();
        $this->onLetter($reply, 'approval-request', ['note' => 'For the Al-X shares matter'])->assertCreated();

        self::assertSame('For the Al-X shares matter', $this->actingAs($this->approver())->getJson('/api/v1/legal/approvals')->json('data.0.request_note'));
        self::assertNull($this->actingAs($this->onlooker())->getJson('/api/v1/legal/approvals')->json('data.0.request_note'));
    }

    /* ── Mailboxes ─────────────────────────────────────────────────────────────────────────── */

    #[Test]
    public function a_mailbox_may_be_named_and_is_never_said_to_be_empty(): void
    {
        $url = '/api/v1/legal/mailboxes';
        $named = $this->actingAs($this->clerk())->postJson($url, ['company_id' => $this->cedarBooks->id, 'address' => 'letters@cedarline.example'])->assertCreated();
        self::assertFalse($named->json('meta.connected'));
        self::assertSame('not_connected:mailbox', $named->json('meta.blocked_by'));

        $this->actingAs($this->clerk())->getJson($url.'/'.$named->json('data.id').'/messages')
            ->assertStatus(409)->assertJsonPath('problems', ['not_connected:mailbox'])->assertJsonMissingPath('data');

        // One company's permission is not another's, and one is enough.
        $this->actingAs($this->clerk())->postJson($url, ['company_id' => $this->harbourBooks->id, 'address' => 'x@harbour.example'])
            ->assertStatus(422)->assertJsonPath('problems', ['unknown:company']);
        $this->actingAs($this->clerk())->postJson($url, ['company_id' => $this->cedarBooks->id, 'address' => 'y@cedarline.example'])
            ->assertStatus(422)->assertJsonPath('problems', ['already_authorised:mailbox']);

        // Taken back, it is not read and says that instead.
        $this->actingAs($this->clerk())->postJson($url.'/'.$named->json('data.id').'/withdrawal')->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->actingAs($this->clerk())->getJson($url.'/'.$named->json('data.id').'/messages')
            ->assertStatus(409)->assertJsonPath('problems', ['not_authorised:mailbox']);

        foreach (['mailbox_authorised', 'mailbox_withdrawn'] as $act) {
            self::assertSame(1, AuditLog::query()->where('action', 'legal.correspondence.'.$act)->where('company_id', $this->cedarBooks->id)->count(), $act);
        }
    }

    #[Test]
    public function a_mailbox_belongs_to_its_company_and_its_address_to_whoever_may_see_names(): void
    {
        $url = '/api/v1/legal/mailboxes';
        $id = $this->actingAs($this->clerk())->postJson($url, ['company_id' => $this->cedarBooks->id, 'address' => 'letters@cedarline.example'])->json('data.id');
        $other = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_SETTINGS, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->harbour, $this->harbourBooks);

        self::assertSame([], $this->actingAs($other)->getJson($url)->assertOk()->json('data'));
        $this->actingAs($other)->postJson($url.'/'.$id.'/withdrawal')->assertNotFound();
        $this->actingAs($other)->getJson($url.'/'.$id.'/messages')->assertNotFound();

        $seen = $this->actingAs($this->onlooker())->getJson($url)->assertOk();
        self::assertStringNotContainsString('cedarline.example', (string) $seen->getContent());
        self::assertTrue($seen->json('data.0.masked'));
        self::assertFalse($seen->json('meta.may_authorise'));
        self::assertFalse($this->actingAs($this->clerk())->getJson($url)->json('data.0.masked'));
        $this->actingAs($this->onlooker())->postJson($url, ['company_id' => $this->cedarBooks->id, 'address' => 'z@cedarline.example'])->assertForbidden();
    }

    /* ── The trail ─────────────────────────────────────────────────────────────────────────── */

    /** An account is closed so that nobody signs in with it, and not so that nobody approved the letter. */
    #[Test]
    public function everybody_with_a_hand_in_a_letter_is_named_after_their_account_is_closed(): void
    {
        $notice = $this->letterArrives()['id'];
        $this->deadlineConfirmed($notice, '2027-02-10');
        $licence = $this->file($this->licencePaper(), 'licence.pdf');
        $this->settles($notice, $this->lists($notice, 'Trade licence'), 'satisfied', $licence['id'])->assertOk();
        $this->onLetter($notice, 'tasks', ['title' => 'Get the statements signed', 'assign_to' => $this->colleague()->id])->assertCreated();
        $this->actingAs($this->clerk())->patchJson('/api/v1/legal/tasks/'.$this->letter($notice)['tasks'][0]['id'], [
            'state' => 'done', 'completion_note' => 'Signed.', 'completion_document_id' => $licence['id'],
        ])->assertOk();

        $reply = $this->onLetter($notice, 'reply')->assertCreated()->json('data.id');
        $this->writes($reply)->assertCreated();
        $asked = $this->putUp($reply);
        $this->decide($asked)->assertOk();
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $asked['id']] + self::RECEIPT)->assertOk();

        [$clerk, $approver, $colleague] = [$this->clerk()->name, $this->approver()->name, $this->colleague()->name];
        $later = $this->person([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW]);
        User::query()->whereKeyNot($later->id)->get()->each->delete();

        [$arrived, $answered] = [$this->letter($notice, $later), $this->letter($reply, $later)];

        $steps = [...$arrived['timeline'], ...$answered['timeline']];
        self::assertContains('approval_approved', array_column($steps, 'kind'));
        self::assertSame([], array_values(array_filter($steps, static fn (array $step): bool => ! in_array($step['by'], [$clerk, $approver], true))));
        self::assertSame([$clerk, $approver], [$answered['approval']['requested_by'], $answered['approval']['decided_by']]);
        self::assertSame([$clerk], array_unique(array_column($answered['draft']['versions'], 'author')));
        self::assertSame([$clerk, $colleague], [$arrived['requirements'][0]['decided_by'], $arrived['tasks'][0]['assignee_name']]);
    }

    #[Test]
    public function everything_done_to_a_letter_is_one_row_under_the_company_of_its_books(): void
    {
        ['notice' => $notice, 'reply' => $reply, 'approval' => $approval] = $this->approvedReply();
        $item = $this->lists($notice, 'Trade licence', false);
        $this->settles($notice, $item, 'missing', null, 'None yet')->assertOk();
        $this->onLetter($notice, 'requirements/'.$item, [], null, 'DELETE')->assertOk();
        $this->onLetter($notice, '', ['authority_reference' => 'STO/1'], null, 'PATCH')->assertOk();
        $this->deadlineConfirmed($notice, '2027-01-21');
        $this->onLetter($reply, 'state', ['to' => 'sent', 'approval_id' => $approval] + self::RECEIPT)->assertOk();

        $trail = AuditLog::query()->where('action', 'like', 'legal.correspondence.%')->get();

        self::assertEquals([
            'legal.correspondence.amended' => 1,
            'legal.correspondence.approval_requested' => 1,
            'legal.correspondence.draft_saved' => 2,
            'legal.correspondence.extraction_reviewed' => 1,
            'legal.correspondence.opened' => 2,
            'legal.correspondence.requirement_added' => 1,
            'legal.correspondence.requirement_decided' => 1,
            'legal.correspondence.requirement_removed' => 1,
            // Up when its day was confirmed, and down again once it was answered.
            'legal.correspondence.severity_changed' => 2,
            // Approved, and then sent.
            'legal.correspondence.state_changed' => 2,
        ], $trail->countBy('action')->sortKeys()->all());

        self::assertSame([(int) $this->cedarBooks->id], $trail->pluck('company_id')->map(intval(...))->unique()->values()->all());
        self::assertSame([(int) $this->cedar->id], $trail->pluck('context.legal_entity_id')->map(intval(...))->unique()->values()->all());
        // A trail is read by more people than the letter is.
        foreach (['STO/1', 'Audited statements', 'Trade licence', 'answer it in full'] as $words) {
            self::assertStringNotContainsString($words, (string) $trail->toJson(), $words);
        }
    }

    private function lists(int $letter, string $title, bool $required = true): int
    {
        return (int) last($this->onLetter($letter, 'requirements', ['title' => $title, 'is_required' => $required])->assertCreated()->json('data.requirements'))['id'];
    }

    private function settles(int $letter, int $item, string $state, ?int $document = null, ?string $note = null): TestResponse
    {
        return $this->onLetter($letter, 'requirements/'.$item, ['state' => $state, 'legal_document_id' => $document, 'note' => $note], null, 'PATCH');
    }

    private function colleague(): User
    {
        return $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
    }

    private function board(User $by): TestResponse
    {
        return $this->actingAs($by)->getJson('/api/v1/legal/tasks')->assertOk();
    }
}
