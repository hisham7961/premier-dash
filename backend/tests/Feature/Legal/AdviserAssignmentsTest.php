<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Advisers\Assignments;
use App\Models\AdviserAssignment;
use App\Models\AuditLog;
use App\Models\LegalAdviceReview;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * What an adviser sees is what somebody gave them: a record, a room or a page about the whole entity,
 * for a purpose and until a day. The engagement says which kinds may be given and opens none of them.
 */
final class AdviserAssignmentsTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    private const MIGRATION = 'migrations/2027_05_08_090000_an_adviser_is_given_what_they_see_one_by_one.php';

    private const DUTIES = '/api/v1/legal/obligations';

    private const EVERYTHING = ['areas' => Engagement::AREAS, 'opens_owners' => true, 'opens_accounting' => true, 'may_take_copies' => true];

    private User $manager;

    private User $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        $this->keepLegalDocuments();
        $this->manager = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $this->adviser = $this->adviserFromOutside();
    }

    // ── What is open ──────────────────────────────────────────────────────────────────

    #[Test]
    public function an_engagement_for_everything_opens_nothing_until_something_is_given(): void
    {
        $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $duty = $this->dutyOf($this->cedar);
        $paper = $this->file($this->licencePaper(), 'licence.pdf', ['title' => 'Cedarline licence']);
        $here = '/api/v1/legal/entities/'.$this->cedar->id;

        foreach ([self::DUTIES.'?legal_entity_id='.$this->cedar->id, $this->documentsUrl(), $here.'/cases', $here.'/risks', $here.'/registrations', $here.'/correspondence', '/api/v1/legal/filings?legal_entity_id='.$this->cedar->id] as $list) {
            $answer = $this->reads($list)->assertOk()->assertDontSee('Cedarline licence');
            self::assertSame([], $answer->json('data'), $list);
            self::assertContains($answer->json('meta.total'), [0, null], $list);
        }

        $this->reads(self::DUTIES.'/'.$duty->id)->assertNotFound();
        $this->reads($this->documentsUrl().'/'.$paper['id'])->assertNotFound();
        self::assertSame([], $this->reads('/api/v1/legal/calendar?entity='.$this->cedar->id)->assertOk()->json('data.entries'));

        // A page about the whole entity counts what was not given, so it says that it was not.
        foreach (['/api/v1/legal/status/'.$this->cedar->id, $here, $here.'/twin', $here.'/tax-registrations', $here.'/thresholds', $here.'/risk-heatmap', $here.'/penalty-exposure', $here.'/penalty-forecast', $here.'/ownership', $here.'/governance-acts'] as $page) {
            $shut = $this->reads($page)->assertForbidden()->assertJsonPath('error', 'not_assigned')->assertJsonMissingPath('data');
            self::assertSame('Nothing of this kind has been assigned to you.', $shut->json('message'));
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $shut->json('message_ar'));
        }

        self::assertSame([], $this->reads('/api/v1/auth/me')->assertOk()->json('user.engagements.0.pages'));
        self::assertSame([], $this->portal('')->assertOk()->json('data.assigned'));
    }

    #[Test]
    public function one_duty_of_two_is_given_and_the_other_is_nowhere(): void
    {
        [$given, $other] = [$this->dutyOf($this->cedar), $this->dutyOf($this->cedar, ['topic' => 'corporate_income_tax'])];
        $this->assign($this->engage($this->adviser, $this->cedar, self::EVERYTHING), 'obligation', (int) $given->id);

        foreach (['', '&per_page=1', '&sort=due_on', '&sort=-due_on', '&topic=value_added_tax', '&page=1'] as $asked) {
            $list = $this->reads(self::DUTIES.'?legal_entity_id='.$this->cedar->id.$asked)->assertOk();
            self::assertSame([[(int) $given->id], 1], [$list->json('data.*.id'), $list->json('meta.total')], $asked);
        }

        self::assertSame([], $this->reads(self::DUTIES.'?legal_entity_id='.$this->cedar->id.'&topic=corporate_income_tax')->json('data'));
        $this->reads(self::DUTIES.'/'.$given->id)->assertOk();

        // Word for word what a number nobody has answers.
        self::assertSame($this->reads(self::DUTIES.'/999999')->assertNotFound()->getContent(), $this->reads(self::DUTIES.'/'.$other->id)->assertNotFound()->getContent());
        $this->reads(self::DUTIES.'/'.$other->id.'/evaluations')->assertNotFound();

        // To whoever works here nothing changed.
        self::assertSame(2, $this->callAs($this->manager, 'GET', self::DUTIES.'?legal_entity_id='.$this->cedar->id)->assertOk()->json('meta.total'));
    }

    #[Test]
    public function a_page_about_the_whole_entity_opens_by_its_name_and_counts_everything(): void
    {
        $duty = $this->dutyOf($this->cedar);
        $this->dutyOf($this->cedar, ['topic' => 'corporate_income_tax']);
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $this->assign($engagement, 'obligation', (int) $duty->id);
        $page = '/api/v1/legal/status/'.$this->cedar->id;
        $this->reads($page)->assertForbidden();

        $this->assign($engagement, AdviserAssignment::REGISTER, 'compliance_standing');
        $theirs = $this->reads($page)->assertOk()->json('data');
        $ours = $this->callAs($this->manager, 'GET', $page)->assertOk()->json('data');
        self::assertSame($ours['counts'] ?? $ours['score'] ?? null, $theirs['counts'] ?? $theirs['score'] ?? null, 'a figure over part of the entity was given as the whole of it');

        // The page counts all of them. It gives none of them, and opens no other page.
        self::assertSame(1, $this->reads(self::DUTIES.'?legal_entity_id='.$this->cedar->id)->json('meta.total'));
        $this->reads('/api/v1/legal/entities/'.$this->cedar->id.'/risk-heatmap')->assertForbidden()->assertJsonPath('error', 'not_assigned');
        self::assertSame(['compliance_standing'], $this->reads('/api/v1/auth/me')->json('user.engagements.0.pages'));

        // One that the engagement does not name stays closed, given or not.
        $engagement->update(['areas' => ['documents']]);
        $this->reads($page)->assertForbidden();
        self::assertSame([], $this->reads('/api/v1/auth/me')->json('user.engagements.0.pages'));
    }

    #[Test]
    public function away_from_a_request_an_adviser_is_answered_the_same(): void
    {
        $duty = $this->dutyOf($this->cedar);
        $this->dutyOf($this->cedar, ['topic' => 'corporate_income_tax']);
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $this->assign($engagement, 'obligation', (int) $duty->id);
        $seen = function (?UserLegalEntityAccess $held = null, bool $isHeld = false): array {
            $reader = User::query()->findOrFail($this->adviser->id);
            app()->forgetInstance(EngagementInForce::class);
            app(LegalEntityContext::class)->resolve($reader);

            return LegalObligation::query()->pluck('id')->map(intval(...))->all();
        };

        self::assertSame([(int) $duty->id], $seen());

        // Between two steps of one job as well: nothing is kept from the answer before.
        AdviserAssignment::query()->withoutGlobalScopes()->update(['revoked_at' => now()]);
        self::assertSame([], $seen());

        $engagement->update(['revoked_at' => now(), 'revoked_by' => $this->manager->id, 'revoked_reason' => 'It is over']);
        self::assertSame([], $seen());
    }

    // ── Giving and taking back ────────────────────────────────────────────────────────

    #[Test]
    public function a_record_is_given_by_one_person_with_the_permission_and_the_password(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $duty = $this->dutyOf($this->cedar);
        $asked = ['kind' => 'obligation', 'subject_ids' => [$duty->id], 'purpose' => 'To check what was filed', 'until' => now()->addDays(6)->toDateString()];

        $this->callAs($this->clerk(), 'POST', $this->desk($engagement), $asked)->assertForbidden();
        $this->callAs($this->adviser, 'POST', $this->desk($engagement), $asked)->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        $this->callAs($this->manager, 'POST', $this->desk($engagement), $asked, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertDatabaseCount('adviser_assignments', 0);

        self::assertSame([(int) $duty->id], $this->callAs($this->manager, 'GET', $this->engagementUrl($engagement).'/assignable?kind=obligation')->assertOk()->json('data.*.id'));
        $made = $this->gives($engagement, $asked)->assertCreated();
        self::assertSame(['To check what was filed', false, 'standing', $this->manager->name], [$made->json('data.0.purpose'), $made->json('data.0.copies'), $made->json('data.0.state'), $made->json('data.0.given_by')]);
        self::assertSame('obligation', AuditLog::query()->where('action', Assignments::GIVEN)->where('user_id', $this->manager->id)->sole()->context['subject_kind']);

        // Each side reads what it is, where it is and until when.
        $line = $this->portal('')->assertOk()->json('data.assigned.0');
        self::assertSame(['obligation', (int) $duty->id, 'To check what was filed'], [$line['kind'], $line['subject_id'], $line['purpose']]);
        self::assertStringContainsString('/legal/', (string) $line['to']);
        self::assertNotNull($line['title']);
        self::assertArrayNotHasKey('ended_by', $line);
        self::assertCount(1, $this->callAs($this->manager, 'GET', $this->desk($engagement))->assertOk()->json('data'));

        // Its last day is a day of the assignment, whatever the engagement goes on to.
        $this->reads(self::DUTIES.'/'.$duty->id)->assertOk();
        $this->travel(8)->days();
        $this->reads(self::DUTIES.'/'.$duty->id)->assertNotFound();
        self::assertSame([], $this->portal('')->assertOk()->json('data.assigned'));
        self::assertSame('ended', $this->callAs($this->manager, 'GET', $this->desk($engagement))->json('data.0.state'));
    }

    #[Test]
    public function nothing_is_given_beyond_the_engagement_or_beyond_whoever_gives_it(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, ['areas' => ['obligations', 'documents']]);
        [$duty, $theirs] = [$this->dutyOf($this->cedar), $this->dutyOf($this->harbour)];
        $contract = (int) $this->file($this->contractPaper(), 'contract.pdf', ['title' => 'Agreement with Cobble'])['id'];
        $refused = fn (array $asked, ?User $by = null): array => (array) $this->callAs($by ?? $this->manager, 'POST', $this->desk($engagement), $asked)->assertUnprocessable()->json('problems');

        // One of another entity is as unknown as one that does not exist, and the good one beside it is not given either.
        self::assertSame(['subject_unknown'], $refused(['kind' => 'obligation', 'subject_ids' => [$duty->id, $theirs->id]]));
        self::assertSame(['subject_unknown'], $refused(['kind' => 'obligation', 'subject_ids' => [999999]]));
        self::assertSame(['subject_unknown'], $refused(['kind' => 'register', 'pages' => ['everything']]));
        self::assertSame(['subject_unknown'], $refused(['kind' => 'register', 'pages' => ['report:everything']]));
        self::assertSame(['area_not_opened:risks'], str_replace('cases', 'risks', $refused(['kind' => 'register', 'pages' => ['risk_picture']])));
        self::assertSame(['needs_copies'], $refused(['kind' => 'obligation', 'subject_ids' => [$duty->id], 'copies' => true]));
        self::assertSame(['assigned_after_the_end'], $refused(['kind' => 'obligation', 'subject_ids' => [$duty->id], 'until' => $engagement->expires_at->addDays(3)->toDateString()]));
        self::assertSame(['end_has_passed'], $refused(['kind' => 'obligation', 'subject_ids' => [$duty->id], 'until' => now()->subDays(2)->toDateString()]));

        // Whoever may not read who is named in a paper does not give it on.
        self::assertSame(['subject_unknown'], $refused(['kind' => 'document', 'subject_ids' => [$contract]], $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS])));
        self::assertDatabaseCount('adviser_assignments', 0);

        $engagement->update(['revoked_at' => now(), 'revoked_by' => $this->manager->id, 'revoked_reason' => 'It is over']);
        self::assertSame(['engagement_not_standing'], $refused(['kind' => 'obligation', 'subject_ids' => [$duty->id]]));
    }

    #[Test]
    public function what_is_taken_back_closes_in_the_same_moment_with_the_question_about_it(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $duty = $this->dutyOf($this->cedar);
        $review = (int) $this->callAs($this->manager, 'POST', $this->engagementUrl($engagement).'/reviews', ['kind' => 'obligation', 'subject_id' => $duty->id, 'question' => 'Is this owed?'])->assertCreated()->json('data.id');

        // Asking about a record gives it, for as long as the question stands.
        $given = AdviserAssignment::query()->withoutGlobalScopes()->sole();
        self::assertSame([AdviserAssignment::ASKED_ABOUT, false], [$given->origin, $given->may_take_copy]);
        $this->reads(self::DUTIES.'/'.$duty->id)->assertOk();
        $title = (string) $this->portal('reviews/'.$review)->assertOk()->json('data.subject.title');
        self::assertNotSame('', $title);

        $end = $this->desk($engagement).'/'.$given->id.'/end';
        $this->callAs($this->manager, 'POST', $end, ['reason' => 'No longer needed'], freshPassword: false)->assertForbidden();
        $this->callAs($this->manager, 'POST', $end, [])->assertUnprocessable();
        $this->callAs($this->manager, 'POST', $end, ['reason' => 'No longer needed'])->assertOk()->assertJsonPath('data.state', 'taken_back')->assertJsonPath('data.ended_because', 'No longer needed');
        $this->callAs($this->manager, 'POST', $end, ['reason' => 'Once more'])->assertUnprocessable()->assertJsonPath('problems', ['assignment_already_ended']);

        $this->reads(self::DUTIES.'/'.$duty->id)->assertNotFound();
        self::assertSame([LegalAdviceReview::WITHDRAWN, LegalAdviceReview::NOT_OPENED], [LegalAdviceReview::query()->withoutGlobalScopes()->findOrFail($review)->state, LegalAdviceReview::query()->withoutGlobalScopes()->findOrFail($review)->withdrawn_because]);

        // The question is still on their list. What the record is called went with the record.
        $kept = $this->portal('reviews/'.$review)->assertOk();
        self::assertSame([true, null], [$kept->json('data.subject.closed'), $kept->json('data.subject.title')]);
        self::assertStringNotContainsString($title, (string) json_encode($this->reads('/api/v1/legal/tasks')->json('data')));

        // Under an engagement of another adviser the number is nobody's.
        $other = $this->engage($this->adviserFromOutside(name: 'Reed Adviser'), $this->cedar, self::EVERYTHING);
        $this->callAs($this->manager, 'POST', $this->desk($other).'/'.$given->id.'/end', ['reason' => 'A guess'])->assertNotFound();
        $this->callAs($this->manager, 'GET', '/api/v1/legal/entities/'.$this->harbour->id.'/engagements/'.$engagement->id.'/assignments')->assertNotFound();
    }

    // ── Papers and rooms ──────────────────────────────────────────────────────────────

    #[Test]
    public function a_paper_is_given_to_read_and_a_copy_of_it_is_allowed_by_itself(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        [$first, $second, $third] = array_map(fn (string $title): int => (int) $this->file($this->pdf([$title]), $title.'.pdf', ['title' => $title])['id'], ['First paper', 'Second paper', 'Third paper']);
        $this->gives($engagement, ['kind' => 'document', 'subject_ids' => [$first]])->assertCreated();
        $this->gives($engagement, ['kind' => 'document', 'subject_ids' => [$second], 'copies' => true])->assertCreated();

        $papers = collect($this->portal('documents')->assertOk()->json('data'))->pluck('may_download', 'title')->all();
        self::assertEqualsCanonicalizing(['First paper' => false, 'Second paper' => true], $papers);

        $this->portal('documents/'.$first.'/download')->assertForbidden()->assertJsonPath('problems', ['copy_not_allowed']);
        $this->portal('documents/'.$second.'/download')->assertOk();
        $this->portal('documents/'.$third.'/download')->assertNotFound();
        $this->reads($this->documentsUrl().'/'.$third)->assertNotFound()->assertDontSee('Third paper');

        $log = AuditLog::query()->where('action', 'legal.document.downloaded')->where('user_id', $this->adviser->id)->sole()->context;
        self::assertSame([(int) $engagement->id, (int) AdviserAssignment::query()->withoutGlobalScopes()->where('subject_id', $second)->value('id')], [$log['engagement_id'], $log['assignment_id']]);

        // An engagement that lets nothing be taken takes the copy back with it, whatever was given before.
        $engagement->update(['may_take_copies' => false]);
        $this->portal('documents/'.$second.'/download')->assertForbidden();

        // What they opened is on the log of the engagement by its name, and one that was refused is not named to them.
        $this->reads($this->documentsUrl().'/'.$first)->assertOk();
        $lines = $this->callAs($this->manager, 'GET', $this->engagementUrl($engagement).'/activity')->assertOk();
        self::assertContains('First paper', $lines->json('data.*.about.name'));
        self::assertStringNotContainsString('Third paper', (string) $this->portal('activity')->assertOk()->getContent());
    }

    #[Test]
    public function a_room_is_given_to_somebody_signed_in_and_closes_with_the_assignment(): void
    {
        $paper = LegalDocument::query()->withoutGlobalScopes()->findOrFail($this->file($this->licencePaper(), 'licence.pdf', ['title' => 'The trade licence'])['id']);
        [$room, , , $secret] = $this->roomBehindALink($paper);
        [$other] = $this->roomBehindALink($paper, ['name' => 'Another room']);
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $this->portal('rooms/'.$room->id)->assertNotFound();

        $made = $this->gives($engagement, ['kind' => 'data_room', 'subject_ids' => [$room->id]])->assertCreated();
        self::assertStringNotContainsString('#', (string) $made->getContent(), 'the word that opens the room to a guest was said');
        self::assertSame('Papers for a loan', $made->json('data.0.title'));

        self::assertContains($room->name, array_column($this->portal('')->json('data.assigned'), 'title'), 'a room somebody was let into has no name on their page');
        $inside = $this->portal('rooms/'.$room->id)->assertOk()->assertSee('The trade licence');
        self::assertStringContainsString('no-store', (string) $inside->headers->get('Cache-Control'));
        $line = (int) DB::table('legal_data_room_documents')->where('legal_data_room_id', $room->id)->value('id');
        $this->portal('rooms/'.$room->id.'/documents/'.$line.'/copy')->assertForbidden()->assertJsonPath('problems', ['copy_not_allowed']);
        $this->portal('rooms/'.$other->id)->assertNotFound();

        // The room itself stays with whoever keeps it, and the paper in it was not given by itself.
        $this->reads('/api/v1/legal/entities/'.$this->cedar->id.'/data-rooms/'.$room->id)->assertForbidden();
        $this->reads($this->documentsUrl().'/'.$paper->id)->assertNotFound();

        $this->callAs($this->manager, 'POST', $this->desk($engagement).'/'.$made->json('data.0.id').'/end', ['reason' => 'The loan is made'])->assertOk();
        $this->portal('rooms/'.$room->id)->assertNotFound();
        self::assertSame(0, LegalDataRoomLink::query()->withoutGlobalScopes()->where('legal_data_room_id', $room->id)->where('holder', $this->adviser->name)->whereNull('revoked_at')->count());
        // The guest who has the other link goes on reading.
        self::assertNull(LegalDataRoomLink::query()->withoutGlobalScopes()->where('holder', 'R. Cobble')->where('legal_data_room_id', $room->id)->sole()->revoked_at);
        self::assertNotSame('', $secret);
    }

    // ── From one engagement to the next, and from before ──────────────────────────────

    #[Test]
    public function what_stood_goes_on_under_the_next_engagement_as_far_as_that_one_names_it(): void
    {
        $first = $this->engage($this->adviser, $this->cedar, self::EVERYTHING);
        $duty = $this->dutyOf($this->cedar);
        $this->assign($first, 'obligation', (int) $duty->id, ['purpose' => 'To check what was filed']);
        $this->assign($first, 'case', 41);
        $this->assign($first, AdviserAssignment::REGISTER, 'compliance_standing', ['expires_at' => now()->addDays(2)]);
        $this->assign($first, 'document', 42, ['revoked_at' => now()]);
        $first->update(['revoked_at' => now(), 'revoked_by' => $this->manager->id, 'revoked_reason' => 'It is over']);
        $next = $this->engage($this->adviser, $this->cedar, ['areas' => ['obligations', 'documents'], 'starts_at' => now()]);

        app(LegalEntityContext::class)->runOnly((int) $this->cedar->id, fn () => app(Assignments::class)->carryOver($this->manager, $first, $next->load('user')));

        $now = AdviserAssignment::query()->withoutGlobalScopes()->where('engagement_id', $next->id)->orderBy('id')->get();
        self::assertSame([['obligation', false], ['register', false]], $now->map(static fn (AdviserAssignment $one): array => [$one->subject_kind, $one->may_take_copy])->all());
        self::assertSame('To check what was filed', $now[0]->purpose);
        self::assertTrue($now[0]->expires_at->equalTo($next->expires_at));
        self::assertTrue($now[1]->expires_at->lessThan(now()->addDays(3)));
        $this->reads(self::DUTIES.'/'.$duty->id)->assertOk();
    }

    #[Test]
    public function standing_engagements_come_over_with_the_open_questions_and_the_papers_handed_over_and_one_task_each(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::EVERYTHING + ['granted_by' => $this->manager->id]);
        $quiet = $this->engage($this->adviserFromOutside(name: 'Reed Adviser'), $this->cedar, self::EVERYTHING + ['granted_by' => $this->manager->id]);
        $over = $this->engage($this->adviserFromOutside(name: 'Birch Adviser'), $this->cedar, self::EVERYTHING + ['granted_by' => $this->manager->id]);
        [$duty, $other] = [$this->dutyOf($this->cedar), $this->dutyOf($this->cedar, ['topic' => 'corporate_income_tax'])];
        $this->callAs($this->manager, 'POST', $this->engagementUrl($engagement).'/reviews', ['kind' => 'obligation', 'subject_id' => $duty->id])->assertCreated();
        $asked = (int) $this->callAs($this->adviser, 'POST', $this->portalUrl('requests'), ['kind' => 'missing_data', 'title' => 'The licence'])->assertCreated()->json('data.id');
        $paper = (int) $this->file($this->licencePaper(), 'licence.pdf', ['title' => 'The licence'])['id'];
        $this->callAs($this->manager, 'POST', $this->engagementUrl($engagement).'/requests/'.$asked.'/answer', ['document_id' => $paper])->assertOk();
        $over->update(['revoked_at' => now(), 'revoked_by' => $this->manager->id, 'revoked_reason' => 'It is over']);
        $tasks = Task::query()->withoutGlobalScopes()->count();

        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $migration->up();

        $kept = DB::table('adviser_assignments')->orderBy('subject_kind')->get(['engagement_id', 'subject_kind', 'subject_id', 'origin', 'may_take_copy']);
        self::assertSame([
            [(int) $engagement->id, 'document', $paper, 'handed_over', true],
            [(int) $engagement->id, 'obligation', (int) $duty->id, 'asked_about', false],
        ], $kept->map(static fn (object $one): array => [(int) $one->engagement_id, $one->subject_kind, (int) $one->subject_id, $one->origin, (bool) $one->may_take_copy])->all());

        $asks = Task::query()->withoutGlobalScopes()->where('subject_type', UserLegalEntityAccess::class)->orderBy('subject_id')->get();
        self::assertSame([(int) $engagement->id, (int) $quiet->id], $asks->pluck('subject_id')->map(intval(...))->all());
        self::assertSame([(int) $this->manager->id], $asks->pluck('assigned_to')->map(intval(...))->unique()->values()->all());
        self::assertSame($tasks + 2, Task::query()->withoutGlobalScopes()->count());

        // Nothing more is open than was handed or asked, and nothing of what was is lost.
        $this->reads(self::DUTIES.'/'.$duty->id)->assertOk();
        $this->reads(self::DUTIES.'/'.$other->id)->assertNotFound();
        $this->portal('documents/'.$paper.'/download')->assertOk();
    }

    // ── Shorthand ─────────────────────────────────────────────────────────────────────

    private function reads(string $address): TestResponse
    {
        return $this->callAs($this->adviser, 'GET', $address);
    }

    private function portalUrl(string $rest): string
    {
        return rtrim('/api/v1/legal/portal/entities/'.$this->cedar->id.'/'.$rest, '/');
    }

    private function portal(string $rest): TestResponse
    {
        return $this->reads($this->portalUrl($rest));
    }

    private function engagementUrl(UserLegalEntityAccess $engagement): string
    {
        return '/api/v1/legal/entities/'.$this->cedar->id.'/engagements/'.$engagement->id;
    }

    private function desk(UserLegalEntityAccess $engagement): string
    {
        return $this->engagementUrl($engagement).'/assignments';
    }

    /** @param  array<string, mixed>  $asked */
    private function gives(UserLegalEntityAccess $engagement, array $asked): TestResponse
    {
        return $this->callAs($this->manager, 'POST', $this->desk($engagement), $asked);
    }
}
