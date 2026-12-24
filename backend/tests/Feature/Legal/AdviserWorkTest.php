<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Models\AuditLog;
use App\Models\LegalAdviceNote;
use App\Models\LegalAdviceRequest;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * What passes between an adviser and the business that engaged them: the papers they bring, the
 * notes either side writes, and what they ask of somebody here.
 */
final class AdviserWorkTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    private const RUNS_THE_ADVISERS = [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
    ];

    private User $manager;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->manager = $this->person(self::RUNS_THE_ADVISERS);
        $this->adviser = $this->adviserFromOutside();
        $this->engagement = $this->engage($this->adviser, $this->cedar, ['areas' => ['obligations'], 'granted_by' => $this->manager->id]);
    }

    // ── Papers ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_paper_an_adviser_brings_says_who_brought_it_and_under_what(): void
    {
        $bytes = $this->pdf(["Third quarter\nWorked again from the ledger"]);
        $brought = $this->brings($bytes, ['title' => 'Working paper', 'classification' => DocumentCategory::CONTRACT])
            ->assertCreated()
            ->assertJsonPath('data.brought_by_you', true)
            ->assertJsonPath('meta.was_here_already', false);

        $paper = LegalDocument::query()->withoutLegalEntityScope()->sole();
        self::assertSame((int) $brought->json('data.id'), (int) $paper->id);
        self::assertSame(
            [(int) $this->cedar->id, (int) $this->adviser->id, (int) $this->engagement->id],
            [(int) $paper->legal_entity_id, (int) $paper->recorded_by, (int) $paper->engagement_id],
        );
        self::assertSame(hash('sha256', $bytes), $paper->attachment->sha256);

        $written = AuditLog::query()->where('action', 'advisor.document_uploaded')->sole();
        self::assertSame([(int) $this->adviser->id, (int) $this->cedar->id], [(int) $written->user_id, (int) $written->legal_entity_id]);
        self::assertSame([(int) $this->engagement->id, hash('sha256', $bytes)], [(int) $written->context['engagement_id'], $written->context['sha256']]);

        // It is a paper of the business like any other, and one that another adviser is not told of.
        self::assertSame([(int) $paper->id], $this->callAs($this->clerk(), 'GET', $this->documentsUrl())->assertOk()->json('data.*.id'));
        $another = $this->adviserFromOutside('external_lawyer', 'Birch Adviser');
        $this->engage($another, $this->cedar, ['granted_by' => $this->manager->id]);
        self::assertSame([], $this->callAs($another, 'GET', $this->portal('documents'))->assertOk()->json('data'));

        // Sent twice, it is there once.
        $this->brings($bytes, ['title' => 'The same under another name'])->assertOk()->assertJsonPath('data.id', (int) $paper->id)->assertJsonPath('meta.was_here_already', true);
        self::assertSame(1, LegalDocument::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function they_bring_nothing_to_a_business_that_did_not_engage_them(): void
    {
        $sent = fn (string $where): TestResponse => $this->callAs($this->adviser, 'POST', $where, ['file' => $this->paper($this->pdf(['Not for here']), 'paper.pdf'), 'title' => 'Not for here']);

        $sent('/api/v1/legal/portal/entities/'.$this->harbour->id.'/documents')->assertNotFound();
        // Nor by the way the business files its own.
        $sent($this->documentsUrl())->assertForbidden()->assertJsonPath('error', 'outside_engagement');

        $this->engagement->update(['revoked_at' => now(), 'revoked_reason' => 'The work is done.']);
        $sent($this->portal('documents'))->assertForbidden()->assertJsonPath('error', 'engagement_revoked');
        self::assertSame(0, LegalDocument::query()->withoutLegalEntityScope()->count());
    }

    // ── Notes ─────────────────────────────────────────────────────────────────────────

    /** Not a line with its words hidden: whoever may not read such a note is not told that there is one. */
    #[Test]
    public function a_privileged_note_is_not_there_for_whoever_may_not_read_such_things(): void
    {
        $counsel = $this->person([...self::RUNS_THE_ADVISERS, Permissions::LEGAL_VIEW_PRIVILEGED]);
        $this->callAs($this->manager, 'POST', $this->desk('/notes'), ['body' => 'The figures came late.'])->assertCreated();
        $hidden = (int) $this->callAs($counsel, 'POST', $this->desk('/notes'), ['body' => 'We may lose this one.', 'privileged' => true])->assertCreated()->json('data.id');
        $this->callAs($this->adviser, 'POST', $this->portal('notes'), ['body' => 'I am still reading.'])->assertCreated();

        // Nobody marks what they could not read back.
        foreach ([[$this->manager, $this->desk('/notes')], [$this->adviser, $this->portal('notes')]] as [$who, $where]) {
            $this->callAs($who, 'POST', $where, ['body' => 'Between us.', 'privileged' => true])->assertUnprocessable()->assertJsonPath('problems', ['privileged_is_not_open']);
        }

        $open = ['I am still reading.', 'The figures came late.'];
        $theirs = $this->callAs($this->adviser, 'GET', $this->portal('notes'))->assertOk()->assertDontSee('We may lose this one.')->assertJsonPath('meta.may_mark', false);
        self::assertSame($open, $theirs->json('data.*.body'));
        self::assertSame($open, $this->callAs($this->manager, 'GET', $this->desk())->assertOk()->assertDontSee('We may lose this one.')->json('data.notes.*.body'));
        self::assertSame(['I am still reading.', 'We may lose this one.', 'The figures came late.'], $this->callAs($counsel, 'GET', $this->desk())->assertOk()->json('data.notes.*.body'));
        $this->callAs($this->adviser, 'POST', $this->portal('notes/'.$hidden.'/mark'), ['privileged' => false])->assertNotFound();

        // The trail says that something was written, and neither what nor what kind of thing.
        foreach (AuditLog::query()->where('action', 'advisor.note_written')->get() as $line) {
            self::assertEqualsCanonicalizing(['engagement_id', 'legal_entity_id'], array_keys($line->context));
        }

        // An engagement that opens such papers opens such notes, for as long as it says so.
        $this->engagement->update(['opens_privileged' => true]);
        self::assertContains('We may lose this one.', $this->callAs($this->adviser, 'GET', $this->portal('notes'))->assertOk()->json('data.*.body'));
        $this->callAs($this->adviser, 'POST', $this->portal('notes/'.$hidden.'/mark'), ['privileged' => false])->assertUnprocessable()->assertJsonPath('problems', ['not_your_note']);
        self::assertNotNull(LegalAdviceNote::query()->withoutGlobalScopes()->findOrFail($hidden)->privileged_at);

        // A line of the log about one says that there is one, so it is read by whoever reads the note.
        $own = (string) $this->callAs($this->adviser, 'POST', $this->portal('notes'), ['body' => 'Settle it.', 'privileged' => true])->assertCreated()->json('data.id');
        self::assertContains($own, $this->notesIn($this->callAs($counsel, 'GET', $this->desk('/activity'))->assertOk()));
        self::assertNotContains($own, $this->notesIn($this->callAs($this->manager, 'GET', $this->desk('/activity'))->assertOk()));
    }

    // ── What they ask for ─────────────────────────────────────────────────────────────

    #[Test]
    public function what_an_adviser_asks_lands_with_somebody_they_work_with(): void
    {
        $asked = $this->asks(['kind' => LegalAdviceRequest::TASK, 'title' => 'Cancel the three drafts', 'needed_on' => now()->addDays(5)->toDateString()])
            ->assertCreated()
            ->assertJsonPath('data.asked_of', $this->manager->name);

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame(
            [(int) $this->manager->id, (int) $this->cedar->id, Task::OPEN, 'Cancel the three drafts', now()->addDays(5)->toDateString()],
            [(int) $task->assigned_to, (int) $task->legal_entity_id, $task->state, $task->title, $task->target_on->toDateString()],
        );
        self::assertSame([LegalAdviceRequest::class, (int) $asked->json('data.id')], [$task->subject_type, (int) $task->subject_id]);

        // It is on that person's list, and on nobody's of another business.
        self::assertSame([(int) $task->id], $this->callAs($this->manager, 'GET', '/api/v1/legal/tasks?live_only=1&assigned_to='.$this->manager->id)->assertOk()->json('data.*.id'));
        $elsewhere = $this->person(self::RUNS_THE_ADVISERS, $this->harbour, $this->harbourBooks);
        self::assertSame([], $this->callAs($elsewhere, 'GET', '/api/v1/legal/tasks')->assertOk()->json('data'));

        // Of the people here they know the ones they deal with. The others are as unknown as a stranger.
        self::assertSame([$this->manager->name], $this->callAs($this->adviser, 'GET', $this->portal(''))->assertOk()->json('data.contacts.*.name'));

        foreach ([$this->clerk(), $elsewhere, $this->adviserFromOutside(name: 'Birch Adviser')] as $nobody) {
            $this->asks(['asked_of' => $nobody->id])->assertUnprocessable()->assertJsonPath('problems', ['not_somebody_you_work_with']);
        }

        $this->asks(['subject_kind' => 'obligation', 'subject_id' => $this->dutyOf($this->harbour)->id])->assertUnprocessable()->assertJsonPath('problems', ['subject_unknown']);
        $this->engagement->update(['areas' => ['documents']]);
        $this->asks(['subject_kind' => 'obligation', 'subject_id' => $this->dutyOf($this->cedar)->id])->assertUnprocessable()->assertJsonPath('problems', ['area_not_opened:obligations']);
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_request_goes_from_open_to_answered_to_closed_and_says_who_and_when(): void
    {
        $this->travelTo(now()->startOfSecond());
        $at = [now()->toIso8601String()];
        $duty = $this->dutyOf($this->cedar);
        // One they were not given is as unknown to them as one that does not exist.
        $this->asks(['title' => 'The receipt of the first quarter', 'subject_kind' => 'obligation', 'subject_id' => $duty->id])->assertUnprocessable()->assertJsonPath('problems', ['subject_unknown']);
        $this->assign($this->engagement, 'obligation', (int) $duty->id);
        $asked = $this->asks(['title' => 'The receipt of the first quarter', 'subject_kind' => 'obligation', 'subject_id' => $duty->id])
            ->assertCreated()
            ->assertJsonPath('data.state', LegalAdviceRequest::OPEN)
            ->assertJsonPath('data.about.id', (int) $duty->id);
        $id = (int) $asked->json('data.id');

        // The same thing in other capitals is the same thing.
        $this->asks(['title' => '  the RECEIPT of  the first quarter ', 'subject_kind' => 'obligation', 'subject_id' => $duty->id])->assertOk()->assertJsonPath('data.id', $id);
        self::assertSame([1, 1], [LegalAdviceRequest::query()->withoutLegalEntityScope()->count(), Task::query()->withoutGlobalScopes()->count()]);

        $this->travel(2)->hours();
        $at[] = now()->toIso8601String();
        $this->answers($id, [])->assertUnprocessable()->assertJsonPath('problems', ['answer_says_nothing']);
        $this->answers($id, ['answer' => 'The bank has it.'])->assertOk()->assertJsonPath('data.state', LegalAdviceRequest::ANSWERED);
        $this->answers($id, ['answer' => 'Once more.'])->assertUnprocessable()->assertJsonPath('problems', ['request_is_settled']);

        $this->travel(1)->hours();
        $at[] = now()->toIso8601String();
        $this->callAs($this->adviser, 'POST', $this->portal('requests/'.$id.'/closure'))->assertOk()->assertJsonPath('data.state', LegalAdviceRequest::CLOSED);

        $kept = LegalAdviceRequest::query()->withoutLegalEntityScope()->findOrFail($id);
        self::assertSame([(int) $this->adviser->id, (int) $this->manager->id, (int) $this->manager->id], [(int) $kept->asked_by, (int) $kept->asked_of, (int) $kept->answered_by]);
        self::assertSame($at, [$kept->created_at->toIso8601String(), $kept->answered_at->toIso8601String(), $kept->closed_at->toIso8601String()]);
        self::assertSame(Task::DONE, Task::query()->withoutGlobalScopes()->sole()->state);
        self::assertSame(
            ['advisor.request_opened' => (int) $this->adviser->id, 'advisor.request_answered' => (int) $this->manager->id, 'advisor.request_closed' => (int) $this->adviser->id],
            AuditLog::query()->where('action', 'like', 'advisor.request\_%')->orderBy('id')->pluck('user_id', 'action')->map(static fn ($who): int => (int) $who)->all(),
        );

        // The duty it was about is where it was.
        self::assertSame(LegalObligation::UNKNOWN, $duty->fresh()->compliance_status);
    }

    #[Test]
    public function nothing_goes_on_waiting_for_somebody_who_no_longer_comes(): void
    {
        $dropped = (int) $this->asks(['title' => 'A paper I have found since'])->assertCreated()->json('data.id');
        $waiting = (int) $this->asks(['title' => 'A paper still missing'])->assertCreated()->json('data.id');

        $this->callAs($this->adviser, 'POST', $this->portal('requests/'.$dropped.'/closure'))->assertOk()->assertJsonPath('data.state', LegalAdviceRequest::WITHDRAWN);
        self::assertSame([Task::CANCELLED, Task::OPEN], [$this->taskOf($dropped)->state, $this->taskOf($waiting)->state]);

        $this->callAs($this->manager, 'POST', $this->desk('/end'), ['reason' => 'The work is done.'])->assertOk();
        self::assertSame(LegalAdviceRequest::WITHDRAWN, LegalAdviceRequest::query()->withoutLegalEntityScope()->findOrFail($waiting)->state);
        self::assertSame(Task::CANCELLED, $this->taskOf($waiting)->state);
    }

    /** A paper given in answer is theirs to take. It opens none of the others. */
    #[Test]
    public function an_answer_hands_over_one_paper_and_no_more_than_may_be_handed_over(): void
    {
        $given = (int) $this->file($this->contractPaper(), 'agreement.pdf', ['title' => 'Agreement with Cobble', 'classification' => DocumentCategory::CONTRACT])['id'];
        $advice = (int) $this->file($this->pdf(['What counsel thinks of it']), 'advice.pdf', ['title' => 'Advice on the dispute'])['id'];
        $counsel = $this->person([...self::RUNS_THE_ADVISERS, Permissions::LEGAL_VIEW_PRIVILEGED]);
        app(DocumentPrivilege::class)->mark(LegalDocument::query()->findOrFail($advice), 'Written by counsel', null, $counsel);
        $there = $this->person(self::RUNS_THE_ADVISERS, $this->harbour, $this->harbourBooks);
        $theirs = (int) $this->callAs($there, 'POST', $this->documentsUrl($this->harbour), ['file' => $this->paper($this->licencePaper('2027-01-31'), 'licence.pdf'), 'title' => 'Licence of the harbour'])->assertCreated()->json('data.id');
        $id = (int) $this->asks(['title' => 'The agreement'])->assertCreated()->json('data.id');

        // Their engagement lets them take no copy, and one that did would still not carry these.
        $this->answers($id, ['document_id' => $given])->assertUnprocessable()->assertJsonPath('problems', ['needs_copies']);
        $this->engagement->update(['may_take_copies' => true]);
        $this->answers($id, ['document_id' => $advice], $counsel)->assertUnprocessable()->assertJsonPath('problems', ['paper_is_privileged']);
        $this->answers($id, ['document_id' => $advice])->assertUnprocessable()->assertJsonPath('problems', ['paper_unknown']);
        $this->answers($id, ['document_id' => $theirs])->assertUnprocessable()->assertJsonPath('problems', ['paper_unknown']);
        // Whoever may not take the file themselves does not hand it on.
        $this->answers($id, ['document_id' => $given], $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS]))->assertUnprocessable()->assertJsonPath('problems', ['paper_unknown']);

        $this->callAs($this->adviser, 'GET', $this->portal('documents/'.$given.'/download'))->assertNotFound();
        $this->answers($id, ['document_id' => $given])->assertOk();
        self::assertSame(['Agreement with Cobble'], $this->callAs($this->adviser, 'GET', $this->portal('documents'))->assertOk()->json('data.*.title'));
        self::assertSame($this->contractPaper(), $this->callAs($this->adviser, 'GET', $this->portal('documents/'.$given.'/download'))->assertOk()->streamedContent());
        $this->callAs($this->adviser, 'GET', $this->portal('documents/'.$advice.'/download'))->assertNotFound();
        // The register itself is another part, and this engagement does not open it.
        $this->callAs($this->adviser, 'GET', $this->documentsUrl().'/'.$given)->assertForbidden()->assertJsonPath('error', 'outside_engagement');
    }

    // ── The two sides of the table ────────────────────────────────────────────────────

    private function desk(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->cedar->id.'/engagements/'.$this->engagement->id.$rest;
    }

    private function portal(string $rest): string
    {
        return rtrim('/api/v1/legal/portal/entities/'.$this->cedar->id.'/'.$rest, '/');
    }

    /** @param  array<string, mixed>  $with */
    private function brings(string $bytes, array $with): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', $this->portal('documents'), ['file' => $this->paper($bytes, 'paper.pdf'), ...$with]);
    }

    /** @param  array<string, mixed>  $with */
    private function asks(array $with): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', $this->portal('requests'), $with + ['kind' => LegalAdviceRequest::MISSING_DATA, 'title' => 'A paper that is missing']);
    }

    /** @param  array<string, mixed>  $with */
    private function answers(int $request, array $with, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->manager, 'POST', $this->desk('/requests/'.$request.'/answer'), $with);
    }

    private function taskOf(int $request): Task
    {
        return Task::query()->withoutGlobalScopes()->where('subject_type', LegalAdviceRequest::class)->where('subject_id', $request)->sole();
    }

    /** @return list<string> the notes a page of the log speaks of */
    private function notesIn(TestResponse $log): array
    {
        return AuditLog::query()->whereKey($log->json('data.*.id'))->where('subject_type', LegalAdviceNote::class)->pluck('subject_id')->all();
    }
}
