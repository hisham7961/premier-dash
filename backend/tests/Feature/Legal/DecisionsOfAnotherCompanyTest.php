<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Workspace\Acts\ActProposals;
use App\Domain\Legal\Workspace\Acts\ActsWanted;
use App\Domain\Legal\Workspace\Acts\WantedAct;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\Company;
use App\Models\ComplianceRecord;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesUnderTwoCompanies;
use Tests\TestCase;

/**
 * What somebody is given to do, asks for, agrees to and is told of, where it is about a letter, a return
 * or a paper of a company they do not hold.
 *
 * Everybody here has every permission there is. A third person was let into the entity by name, which opens
 * its papers and letters whatever company they came under, and not the books of one.
 */
final class DecisionsOfAnotherCompanyTest extends TestCase
{
    use FilesUnderTwoCompanies;
    use RefreshDatabase;

    /** Stands in the letter, in the work on it and in what is asked about it, and nowhere else. */
    private const WORD = 'Osprey';

    private const OUT_OF_REACH = 'it_is_about_a_company_you_do_not_reach';

    private User $letInByName;

    private User $alsoHoldsBoth;

    private LegalDocument $paper;

    private LegalCorrespondence $letter;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->keepBooksInTwoCompanies();
        $this->letInByName = $this->userWithEverything([(int) $this->first->id]);
        $this->let($this->letInByName, $this->entity);
        $this->alsoHoldsBoth = $this->userWithEverything([(int) $this->first->id, (int) $this->second->id]);
        $this->paper = $this->filedPaper('Kestrel', $this->holdsBoth);
        $this->letter = $this->filedLetter(self::WORD, $this->holdsBoth, [
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED, 'response_due_at' => '2027-01-12 09:00:00',
            'response_due_zone' => 'Asia/Kuwait', 'response_due_reviewed_at' => now(),
        ]);
    }

    // ── Work on a letter ──────────────────────────────────────────────────────────────

    #[Test]
    public function work_on_a_letter_is_told_changed_and_given_only_where_the_letter_is_reached(): void
    {
        $task = $this->workFor($this->alsoHoldsBoth);

        foreach ([[$this->holdsTheFirst, false], [$this->letInByName, true], [$this->alsoHoldsBoth, true]] as $n => [$who, $reaches]) {
            foreach (['legal/tasks', 'legal/calendar?from=2026-12-01&to=2027-02-28', 'search?q=boxes'] as $address) {
                self::assertSame($reaches, str_contains((string) $this->read($who, $address)->getContent(), self::WORD.' boxes'), "{$address} for person {$n}");
            }
            $this->act($who, 'PATCH', "legal/tasks/{$task}", ['progress_note' => 'Half of them are here.'])->assertStatus($reaches ? 200 : 404);
        }

        // Neither the first time nor afterwards.
        $this->send($this->holdsBoth, 'POST', "correspondence/{$this->letter->id}/tasks", ['title' => 'Other boxes', 'assign_to' => $this->holdsTheFirst->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['the_person_does_not_reach_this_company']);
        $this->act($this->holdsBoth, 'POST', "legal/tasks/{$task}/assignment", ['assigned_to' => $this->holdsTheFirst->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['the_person_does_not_reach_this_company']);
        self::assertSame((int) $this->alsoHoldsBoth->id, (int) Task::query()->withoutGlobalScopes()->findOrFail($task)->assigned_to);
        $this->act($this->holdsBoth, 'POST', "legal/tasks/{$task}/assignment", ['assigned_to' => $this->letInByName->id])->assertOk();
    }

    #[Test]
    public function who_could_have_work_on_a_letter_is_said_only_to_whoever_reaches_it_and_only_of_those_who_do(): void
    {
        $offered = fn (User $who, ?int $letter): TestResponse => $this->act(
            $who, 'GET', "legal/tasks/people?kind=correspondence_action&entity={$this->entity->id}".($letter === null ? '' : '&letter='.$letter),
        );
        $people = static fn (TestResponse $said): array => array_map(intval(...), $said->assertOk()->json('data.*.id'));

        $about = $people($offered($this->holdsBoth, (int) $this->letter->id));
        self::assertContains((int) $this->letInByName->id, $about);
        self::assertContains((int) $this->alsoHoldsBoth->id, $about);
        self::assertNotContains((int) $this->holdsTheFirst->id, $about);
        self::assertContains((int) $this->holdsTheFirst->id, $people($offered($this->holdsBoth, null)), 'and that is because of the letter');

        // To somebody who could not open it, it is a number nobody has.
        self::assertSame(
            $offered($this->holdsTheFirst, 999_999)->assertNotFound()->getContent(),
            $offered($this->holdsTheFirst, (int) $this->letter->id)->assertNotFound()->getContent(),
        );
    }

    /** That it is theirs, and that its day comes near. The day of the letter itself is told on, without a word of the letter. */
    #[Test]
    public function whoever_has_lost_the_letter_since_is_told_nothing_more_of_their_work_on_it(): void
    {
        $leaves = $this->userWithEverything([(int) $this->first->id, (int) $this->second->id]);
        $this->workFor($leaves, '2026-12-17');
        $told = function () use ($leaves): array {
            Notification::query()->delete();

            foreach ([NotificationTypes::LEGAL_WORK_GIVEN, NotificationTypes::LEGAL_DEADLINE_APPROACHING] as $type) {
                $this->artisan('notifications:evaluate --type='.$type)->assertSuccessful();
            }

            return Notification::query()->where('user_id', $leaves->id)->orderBy('id')->get()
                ->filter(static fn (Notification $one): bool => in_array('task', [$one->data['given'] ?? null, $one->data['kind'] ?? null], true))
                ->pluck('type')->values()->all();
        };

        self::assertSame([NotificationTypes::LEGAL_WORK_GIVEN, NotificationTypes::LEGAL_DEADLINE_APPROACHING], $told());

        DB::table('user_company_access')->where('user_id', $leaves->id)->where('company_id', $this->second->id)->delete();
        self::assertSame([], $told());
        self::assertStringNotContainsString(self::WORD, (string) $this->read($leaves, 'legal/inbox')->getContent());
    }

    // ── What the officer puts forward about a letter ──────────────────────────────────

    #[Test]
    public function an_act_proposed_about_a_letter_is_answered_only_by_whoever_reaches_the_letter(): void
    {
        $proposed = app(LegalEntityContext::class)->runOverGranted($this->holdsBoth, fn (): array => app(ActProposals::class)->put(new WantedAct(
            act: AutonomyCatalogue::SEND_A_LETTER, kind: ActsWanted::LETTER, about: $this->letter->fresh(), standsAt: ActsWanted::standsAt($this->letter->fresh()),
            legalEntityId: (int) $this->entity->id, dueOn: $this->letter->fresh()->responseDueOn(),
        ), $this->holdsBoth));
        self::assertSame(ActProposals::ASKED, $proposed['state']);

        $this->isNotTheirsToAnswer($this->holdsTheFirst, (int) $proposed['approval_id']);
        $this->answer($this->alsoHoldsBoth, 'approval', (int) $proposed['approval_id'])->assertOk();
        self::assertSame(1, Task::query()->withoutGlobalScopes()->where('subject_type', LegalCorrespondence::class)->where('subject_id', $this->letter->id)->count());
    }

    // ── What would be done outside ────────────────────────────────────────────────────

    #[Test]
    #[DataProvider('whatIsActedOnOutside')]
    public function an_act_outside_is_asked_for_and_agreed_to_only_by_whoever_reaches_what_it_is_about(string $what, bool $isOpenByName, string $answer): void
    {
        $act = $this->actOn($what);
        $this->send($this->holdsTheFirst, 'POST', 'outward/approvals', $act)->assertUnprocessable()->assertJsonPath('problems', [$answer]);
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->count());

        $asked = (int) $this->send($this->holdsBoth, 'POST', 'outward/approvals', $act)->assertCreated()->json('data.approval_id');
        $this->isNotTheirsToAnswer($this->holdsTheFirst, $asked);
        $this->read($this->letInByName, "legal/approvals/{$asked}")->assertJsonPath('data.may_decide', $isOpenByName);
        $this->answer($this->alsoHoldsBoth, 'approval', $asked)->assertOk();

        // The yes is of no use to somebody who could not have asked for it.
        $this->send($this->holdsTheFirst, 'POST', 'outward/attempts', ['operation' => $act['operation'], 'approval_id' => $asked])
            ->assertUnprocessable()->assertJsonPath('problems', [$answer]);
    }

    /** @return array<string, array{0: string, 1: bool, 2: string}> what it is about, whether it opens by name, and what whoever cannot open it is answered */
    public static function whatIsActedOnOutside(): array
    {
        return [
            'a letter of the company' => ['letter', true, 'unknown:record'],
            'a letter whose paper came under both' => ['letter on a paper', true, 'unknown:record'],
            'a return of the company' => ['return', false, 'unknown:record'],
            // The list of papers gives the number of each, also of one whose words are kept back.
            'a paper that came under both' => ['paper', true, 'document_is_not_here'],
            'a contract on such a paper' => ['contract', true, 'contract_has_no_paper'],
        ];
    }

    #[Test]
    public function that_a_request_waits_is_told_only_to_whoever_reaches_what_it_is_about(): void
    {
        $asked = [];

        foreach (['letter' => true, 'letter on a paper' => true, 'return' => false, 'paper' => true, 'contract' => true] as $what => $isOpenByName) {
            $asked[$what] = [(int) $this->send($this->holdsBoth, 'POST', 'outward/approvals', $this->actOn($what))->assertCreated()->json('data.approval_id'), $isOpenByName, false];
        }
        $asked['a letter of no company'] = [
            (int) $this->send($this->holdsBoth, 'POST', 'outward/approvals', $this->payment('letter', (int) $this->filedLetter('Wren', $this->holdsBoth, ['company_id' => null])->id))->assertCreated()->json('data.approval_id'),
            true, true,
        ];

        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_APPROVAL_PENDING)->assertSuccessful();

        foreach ($asked as $what => [$approval, $isOpenByName, $isOpenToTheFirst]) {
            $told = Notification::query()->get()->filter(static fn (Notification $one): bool => ($one->data['approval_id'] ?? null) === $approval)->pluck('user_id')->map(intval(...))->all();
            self::assertSame(
                [$isOpenToTheFirst, $isOpenByName, true],
                array_map(static fn (User $who): bool => in_array((int) $who->id, $told, true), [$this->holdsTheFirst, $this->letInByName, $this->alsoHoldsBoth]),
                $what,
            );
        }
    }

    /** Marking a paper opens the letter it came with to nobody who could not open it before. */
    #[Test]
    public function a_letter_keeps_the_companies_of_its_paper_when_the_paper_is_marked_privileged(): void
    {
        $letter = $this->filedLetter('Merlin', $this->holdsBoth, ['company_id' => null, 'legal_document_id' => $this->paper->id]);
        $this->paper->update(['privileged_at' => now(), 'privileged_by' => $this->holdsBoth->id, 'privilege_reason' => 'Advice of counsel']);
        $withoutTheKey = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [Permissions::LEGAL_VIEW_PRIVILEGED])), [(int) $this->first->id]);

        foreach ([$this->holdsTheFirst, $withoutTheKey] as $n => $who) {
            $this->act($who, 'GET', "legal/entities/{$this->entity->id}/correspondence/{$letter->id}")->assertForbidden();

            foreach (["legal/entities/{$this->entity->id}/correspondence", 'legal/calendar?from=2026-12-01&to=2027-02-28', 'search?q=records'] as $address) {
                self::assertStringNotContainsString('Merlin', (string) $this->read($who, $address)->getContent(), "{$address} for person {$n}");
            }
        }

        self::assertStringContainsString('Merlin', (string) $this->read($this->alsoHoldsBoth, "legal/entities/{$this->entity->id}/correspondence")->getContent());
    }

    // ── A room of papers ──────────────────────────────────────────────────────────────

    /** Whoever makes a link is told the word that opens it. */
    #[Test]
    public function a_room_shows_a_paper_only_behind_a_link_of_somebody_who_could_open_it(): void
    {
        [$own, $shared] = [$this->paperWithAFile('Wren', $this->first), $this->paperWithAFile('Kestrel', $this->first, $this->second)];
        $made = $this->send($this->holdsTheFirst, 'POST', 'data-rooms', [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan', 'from' => '2026-12-10', 'until' => '2026-12-20',
            'documents' => [['document_id' => $own->id, 'allows' => 'view']],
        ])->assertCreated()->json('data.id');
        $room = 'data-rooms/'.$made;
        $this->send($this->holdsTheFirst, 'POST', $room.'/release')->assertOk()->assertJsonPath('meta.waits_for_approval', false);
        $early = $this->send($this->holdsTheFirst, 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertCreated()->json('data');
        self::assertSame(['Wren licence'], $this->behind($early['link'])->assertOk()->json('data.documents.*.title'));

        // A paper of both companies is put in by somebody who holds both, while that link stands.
        $put = ['document_id' => $shared->id, 'allows' => 'view'];
        $this->send($this->holdsTheFirst, 'POST', $room.'/documents', $put)->assertUnprocessable()->assertJsonPath('problems', ['paper_unknown']);
        $kept = (int) $this->send($this->holdsBoth, 'POST', $room.'/documents', $put)->assertCreated()->json('data.documents.1.id');

        $this->send($this->holdsTheFirst, 'POST', $room.'/release')->assertUnprocessable()->assertJsonPath('problems', ['a_link_opens_too_much', 'paper_is_not_yours:'.$kept]);
        $this->send($this->holdsTheFirst, 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertUnprocessable()->assertJsonPath('problems', ['papers_are_not_yours']);
        $this->send($this->holdsBoth, 'POST', $room.'/release')->assertUnprocessable()->assertJsonPath('problems', ['a_link_opens_too_much'])->assertJsonCount(1, 'details');
        $seen = $this->read($this->holdsTheFirst, "legal/entities/{$this->entity->id}/{$room}")->assertJsonPath('data.documents.1.title', null);
        self::assertSame([['paper_is_not_yours'], ['link_opens_too_much']], [$seen->json('data.documents.1.in_the_way.*.key'), $seen->json('data.links.0.in_the_way.*.key')]);

        $this->send($this->holdsBoth, 'POST', $room.'/links/'.$early['id'].'/revocation')->assertOk();
        $this->send($this->holdsBoth, 'POST', $room.'/release')->assertOk();
        // It is out now, and still no link to it is theirs to make.
        $this->send($this->holdsTheFirst, 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertUnprocessable()->assertJsonPath('problems', ['papers_are_not_yours']);
        $late = $this->send($this->holdsBoth, 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertCreated()->json('data');
        $this->behind($early['link'])->assertNotFound();
        self::assertSame(['Wren licence', 'Kestrel licence'], $this->behind($late['link'])->assertOk()->json('data.documents.*.title'));
    }

    #[Test]
    public function that_the_papers_of_a_room_go_out_is_agreed_to_only_by_whoever_could_open_each(): void
    {
        $runsTheRooms = [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::REPORTS_VIEW_COMBINED];
        $holds = [(int) $this->first->id, (int) $this->second->id];
        $asks = $this->userWith([...$runsTheRooms, Permissions::LEGAL_MANAGE_DOCUMENTS], $holds);
        $room = 'data-rooms/'.$this->send($asks, 'POST', 'data-rooms', [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan', 'from' => '2026-12-10', 'until' => '2026-12-20',
            'documents' => [['document_id' => $this->paperWithAFile('Kestrel', $this->first, $this->second)->id, 'allows' => 'view']],
        ])->assertCreated()->json('data.id');
        $asked = (int) $this->send($asks, 'POST', $room.'/release')->assertOk()->assertJsonPath('meta.waits_for_approval', true)->json('meta.approval_id');

        foreach ([[$this->holdsTheFirst, false], [$this->letInByName, true], [$this->alsoHoldsBoth, true]] as [$who, $may]) {
            $this->read($who, "legal/entities/{$this->entity->id}/{$room}")->assertJsonPath('data.waiting.may_decide', $may);
        }
        $this->isNotTheirsToAnswer($this->holdsTheFirst, $asked, 'Kestrel');
        $this->answer($this->alsoHoldsBoth, 'approval', $asked)->assertOk();

        // Whoever runs the rooms and may not take a file away is not told a word that opens it either.
        $this->send($this->userWith($runsTheRooms, $holds), 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertUnprocessable()->assertJsonPath('problems', ['papers_are_not_yours']);
        $this->send($asks, 'POST', $room.'/links', ['holder' => 'R. Cobble'])->assertCreated();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $body */
    private function act(User $who, string $method, string $address, array $body = []): TestResponse
    {
        return $this->callAs($who->fresh(), $method, $this->acrossCompanies('/api/v1/'.$address), $body);
    }

    private function read(User $who, string $address): TestResponse
    {
        return $this->act($who, 'GET', $address)->assertOk();
    }

    private function answer(User $who, string $how, int $approval): TestResponse
    {
        return $this->act($who, 'POST', "legal/approvals/{$approval}/{$how}", [
            'seen_digest' => Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest, 'note' => 'Looked at.',
        ]);
    }

    /** They see that something is asked, are told nothing of it, and can neither agree to it, refuse it nor take it back. */
    private function isNotTheirsToAnswer(User $who, int $approval, string $word = self::WORD): void
    {
        $page = $this->read($who, "legal/approvals/{$approval}")->assertJsonPath('data.may_decide', false)->assertJsonPath('data.payload_withheld_because', self::OUT_OF_REACH);
        self::assertStringNotContainsString($word, (string) $page->getContent());

        foreach (['approval', 'refusal', 'withdrawal'] as $how) {
            $this->answer($who, $how, $approval)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        }

        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($approval)->status);
    }

    private function workFor(User $holder, string $aimedFor = '2027-01-05'): int
    {
        $this->send($this->holdsBoth, 'POST', "correspondence/{$this->letter->id}/tasks", [
            'title' => self::WORD.' boxes', 'target_on' => $aimedFor, 'assign_to' => $holder->id,
        ])->assertCreated();

        // The letter is answered with, and not the work.
        return (int) Task::query()->withoutGlobalScopes()->where('title', self::WORD.' boxes')->sole()->id;
    }

    /** @return array<string, mixed> what somebody would ask to have done outside, about one record of the entity */
    private function actOn(string $what): array
    {
        return match ($what) {
            'letter' => $this->payment('letter', (int) $this->letter->id),
            'letter on a paper' => $this->payment('letter', (int) $this->filedLetter('Heron', $this->holdsBoth, ['company_id' => null, 'legal_document_id' => $this->paper->id])->id),
            'return' => $this->payment('filing', (int) $this->returnOfTheSecond()->id),
            'paper' => [
                'operation' => AutonomyCatalogue::SHARE_A_DOCUMENT, 'subject_kind' => 'document', 'subject_id' => (int) $this->paper->id,
                'recipient' => self::WORD.' Bank', 'purpose' => 'To consider a loan', 'until' => '2026-12-31',
            ],
            'contract' => [
                'operation' => AutonomyCatalogue::SIGN_A_CONTRACT, 'subject_kind' => 'record',
                'subject_id' => (int) ComplianceRecord::query()->withoutLegalEntityScope()->create([
                    'legal_entity_id' => $this->entity->id, 'module_key' => ComplianceModuleRegistry::CONTRACTS, 'kind' => 'contract',
                    'label' => 'Fixture entry', 'legal_document_id' => $this->paper->id,
                ])->id,
            ],
        };
    }

    /** @return array<string, mixed> */
    private function payment(string $kind, int $record): array
    {
        return [
            'operation' => AutonomyCatalogue::PAY, 'subject_kind' => $kind, 'subject_id' => $record,
            'amount' => '321.5', 'currency' => 'KWD', 'pay_to' => self::WORD.' Services', 'reference' => 'EX-1',
        ];
    }

    private function returnOfTheSecond(): LegalFiling
    {
        $authority = LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $this->place->id, 'code' => 'FTA'],
            ['kind' => 'tax', 'name' => 'Fixture Tax Authority', 'name_ar' => 'هيئة الضرائب التجريبية'],
        );
        $duty = LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->place->id, 'obligation_key' => 'fixture:return', 'period_key' => '2026', 'trigger_key' => '',
            'topic' => 'record_keeping', 'recurrence' => 'annual', 'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written by a test.', 'applicability' => 'yes',
            'compliance_status' => LegalObligation::PENDING, 'computed_status' => LegalObligation::PENDING, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);

        return LegalFiling::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->second->id, 'jurisdiction_id' => $this->place->id, 'authority_id' => $authority->id,
            'legal_obligation_id' => $duty->id, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'status' => LegalFiling::DRAFT,
        ]);
    }

    /** A page with nothing on it, filed under these companies. */
    private function paperWithAFile(string $word, Company ...$under): LegalDocument
    {
        $bytes = "%PDF-1.4\n% {$word}\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj "
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 100 100]>>endobj\ntrailer<</Root 1 0 R>>";
        Storage::disk('local')->put("fixtures/{$word}.pdf", $bytes);
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity->id, 'user_id' => $this->holdsBoth->id, 'company_ids' => array_map(static fn (Company $one): int => (int) $one->id, $under),
            'original_name' => $word.'.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf', 'kind' => 'document', 'bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes), 'path' => "fixtures/{$word}.pdf", 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);

        return $this->filedPaper($word, $this->holdsBoth, ['ai_attachment_id' => $file->id]);
    }

    /** Somebody with a link and no account. */
    private function behind(string $link): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeader('X-Room-Key', explode('#', $link)[1])->getJson('/api/v1/outside/room');
    }
}
