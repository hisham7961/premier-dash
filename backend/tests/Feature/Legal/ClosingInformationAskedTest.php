<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Notifications\NotificationTypes;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesBooks;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsBooks;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * What a close waits for is asked of somebody. A colleague has it as work with its day, what a bank
 * was asked for is watched by whoever asked, and what an adviser from outside needs holds the close
 * like anything else. Whoever answers has worked on the period.
 */
final class ClosingInformationAskedTest extends TestCase
{
    use ClosesBooks;
    use EngagesAnAdviser;
    use KeepsBooks;
    use LinksALegalEntity;
    use RefreshDatabase;

    private const URL = '/api/v1/legal/closing/periods/';

    private const TASKS = '/api/v1/legal/tasks/';

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    /** Prepares the period, and may hand work on. */
    private User $preparer;

    private User $holder;

    private User $colleague;

    /** Reads the figures. Being named is what makes them the reviewer. */
    private User $reviewer;

    /** Runs the advisers. */
    private User $manager;

    /** Closes the books of the other company, and has no part in this one. */
    private User $stranger;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');

        $place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->entity = $this->legalEntity($this->company, ['jurisdiction_id' => $place->id]);

        $here = [(int) $this->company->id];
        $prepares = [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ];
        $this->preparer = $this->userWith($prepares, $here);
        $this->holder = $this->userWith([Permissions::LEGAL_VIEW], $here);
        $this->colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_REVIEW_CLOSING, Permissions::FINANCE_VIEW], $here);
        $this->reviewer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_REVIEW_CLOSING, Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_ADVISORS], $here);
        $this->manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $here);
        $this->stranger = $this->userWith($prepares, [(int) $this->other->id]);
        $this->adviser = $this->adviserFromOutside();
        $this->engagement = $this->engage($this->adviser, $this->entity, ['granted_by' => $this->manager->id, 'opens_accounting' => true]);
    }

    // ── Asked of a colleague ──────────────────────────────────────────────────────────

    #[Test]
    public function what_a_colleague_is_asked_for_is_work_on_their_list_and_one_answer_ends_both(): void
    {
        $period = $this->november();
        $entry = $this->asked($period, ['asked_of' => $this->holder->id, 'due_on' => '2026-12-12']);
        $work = $this->work();

        self::assertSame(
            [Task::CLOSING_INFORMATION, $entry['id'], 'The lease of the warehouse', '2026-12-12', (int) $this->holder->id, (int) $this->preparer->id],
            [$work->kind, (int) $work->subject_id, $work->title, $work->target_on?->toDateString(), (int) $work->assigned_to, (int) $work->assigned_by],
        );
        self::assertSame([$this->holder->name, $this->holder->name, null], [$entry['asked_of'], $entry['work']['holder'], $entry['requested_from']]);
        self::assertContains('missing_data_unanswered', $this->holds($period));

        // They need not prepare closings to answer what they were asked, and that is all they may do here.
        $theirs = $this->entry($this->holder, $period);
        self::assertSame([true, false, null], [$theirs['may_answer'], $theirs['may_withdraw'], $theirs['why_not']]);
        self::assertSame([false, false], array_values(array_intersect_key($this->entry($this->colleague, $period), ['may_answer' => 0, 'may_withdraw' => 0])));

        $this->answer($this->colleague, $entry['id'])->assertForbidden()->assertJsonPath('problems', ['not_a_preparer']);
        $this->answer($this->holder, $entry['id'], ['status' => ClosingBlocker::WITHDRAWN])->assertForbidden();
        $this->answer($this->stranger, $entry['id'])->assertNotFound();
        $this->answer($this->holder, $entry['id'], ['answer' => ' '])->assertUnprocessable()->assertJsonPath('problems', ['missing:answer']);

        $after = $this->answer($this->holder, $entry['id'])->assertOk()->json('data');
        self::assertSame(
            [ClosingBlocker::ANSWERED, (string) $this->holder->name, 'It is in the file of the warehouse.'],
            [$after['missing_data'][0]['status'], $after['missing_data'][0]['answered_by'], $after['missing_data'][0]['answer']],
        );
        self::assertNotContains('missing_data_unanswered', array_column($after['holding_the_close'], 'reason'));
        self::assertSame([Task::DONE, (int) $this->holder->id], [$this->work()->state, (int) $this->work()->completed_by]);
        self::assertContains((int) $this->holder->id, $this->preparersOf($period));

        [$answered, $raised] = $this->callAs($this->preparer, 'GET', self::URL.$period.'/history')->assertOk()->json('data');
        self::assertSame(
            ['legal.closing_missing_data_answered', $this->holder->name, 'legal.closing_missing_data_raised', $this->holder->name],
            [$answered['action'], $answered['by'], $raised['action'], $raised['about'][1]['en']],
        );
    }

    #[Test]
    public function it_is_asked_only_of_somebody_who_opens_these_books_and_has_no_other_part_in_the_period(): void
    {
        $period = $this->november();
        $this->nameReviewer($period, $this->reviewer);
        $sales = $this->userWith([Permissions::SALES_VIEW], [(int) $this->company->id]);

        foreach ([
            [$this->reviewer->id, 'they_are_to_review_it'],
            [$this->stranger->id, 'the_person_does_not_reach_this_entity'],
            [$this->adviser->id, 'the_person_is_from_outside'],
            [$sales->id, 'the_person_may_not_read_legal_work'],
            [999999, 'the_person_has_no_active_account'],
        ] as [$whom, $why]) {
            $this->asks($period, ['asked_of' => $whom])->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        // One question is asked of one of them.
        $this->asks($period, ['asked_of' => $this->holder->id, 'requested_from' => 'Example Bank'])->assertUnprocessable()->assertJsonPath('problems', ['asked_of_two']);
        self::assertSame([0, 0], [ClosingBlocker::query()->withoutGlobalScopes()->count(), Task::query()->withoutGlobalScopes()->count()]);

        // The form offers those the act takes, to whoever may ask.
        self::assertEqualsCanonicalizing(
            [(int) $this->preparer->id, (int) $this->holder->id, (int) $this->colleague->id, (int) $this->manager->id],
            $this->callAs($this->preparer, 'GET', self::URL.$period.'/missing-data/people')->assertOk()->json('data.*.id'),
        );
        $this->callAs($this->holder, 'GET', self::URL.$period.'/missing-data/people')->assertForbidden();
        $this->callAs($this->stranger, 'GET', self::URL.$period.'/missing-data/people')->assertNotFound();
    }

    #[Test]
    public function the_work_ends_with_its_answer_and_belongs_to_whoever_it_was_handed_to(): void
    {
        $period = $this->november();
        $this->nameReviewer($period, $this->reviewer);
        $entry = $this->asked($period, ['asked_of' => $this->holder->id]);
        $work = (int) $this->work()->id;

        // Ticked off by itself, it would leave the close waiting for something on nobody's list.
        $this->callAs($this->holder, 'POST', '/api/v1/legal/inbox/tasks/'.$work.'/progress', ['state' => Task::DONE])
            ->assertUnprocessable()->assertJsonPath('problems', ['this_ends_with_its_answer']);
        $this->callAs($this->preparer, 'POST', self::TASKS.$work.'/assignment', ['assigned_to' => $this->reviewer->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['they_are_to_review_it']);
        $this->callAs($this->preparer, 'POST', self::TASKS.$work.'/assignment', ['assigned_to' => $this->colleague->id])->assertOk();

        self::assertSame($this->colleague->name, $this->entry($this->preparer, $period)['asked_of']);
        $this->answer($this->holder, $entry['id'])->assertForbidden();

        // Named as the reviewer since then, whoever has it is told why the answer is somebody else's.
        $this->nameReviewer($period, $this->colleague);
        $theirs = $this->entry($this->colleague, $period);
        self::assertSame([false, 'you_are_to_review_it'], [$theirs['may_answer'], $theirs['why_not']['code']]);
        $this->answer($this->colleague, $entry['id'])->assertUnprocessable()->assertJsonPath('problems', ['you_are_to_review_it']);

        $this->answer($this->preparer, $entry['id'], ['status' => ClosingBlocker::WITHDRAWN, 'answer' => null])->assertOk();
        self::assertSame(Task::CANCELLED, $this->work()->state);
    }

    #[Test]
    public function its_day_stands_once_in_the_calendar_and_is_asked_about_to_whoever_has_to_watch_it(): void
    {
        Queue::fake();
        $period = $this->november();
        $this->asked($period, ['asked_of' => $this->holder->id, 'due_on' => '2026-12-12']);
        $this->asks($period, ['subject' => 'A letter of the bank', 'requested_from' => 'Example Bank', 'due_on' => '2026-12-13'])->assertCreated();

        $days = $this->callAs($this->preparer, 'GET', '/api/v1/legal/calendar?from=2026-12-11&to=2026-12-20')->assertOk()->json('data.entries');
        self::assertSame(
            [['task', 'aimed_for', '2026-12-12'], ['closing', 'needed_by', '2026-12-13']],
            array_map(static fn (array $one): array => [$one['kind']['code'], $one['moment']['code'], $one['on']], $days),
        );

        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_DEADLINE_APPROACHING)->assertSuccessful();
        $told = Notification::query()->orderBy('id')->get();
        self::assertEqualsCanonicalizing(
            [[(int) $this->holder->id, '2026-12-12'], [(int) $this->preparer->id, '2026-12-13']],
            $told->map(static fn (Notification $one): array => [(int) $one->user_id, $one->data['on']])->all(),
        );
        self::assertSame(
            ["/legal/closing/{$period}?company={$this->company->id}&entity={$this->entity->id}"],
            $told->pluck('deep_link')->unique()->values()->all(),
        );
        self::assertStringNotContainsString('Example Bank', (string) $told->toJson(JSON_UNESCAPED_UNICODE));
    }

    // ── Asked for by an adviser from outside ──────────────────────────────────────────

    #[Test]
    public function what_an_adviser_needs_for_a_close_holds_its_approval_until_somebody_answers(): void
    {
        $period = $this->readiedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');
        $this->nameReviewer($period, $this->reviewer);
        self::assertSame([], $this->holds($period));

        $question = $this->adviserAsks(['closing_period_id' => $period])->assertCreated()->assertJsonPath('data.closing.id', $period)->json('data.id');
        self::assertSame(['adviser_request_unanswered'], $this->holds($period));

        $shown = $this->page($this->preparer, $period)['readiness']['adviser_requests'][0];
        self::assertSame(
            [$question, 'The statement of November', $this->adviser->name, LegalAdviceRequest::OPEN, $this->manager->name, false],
            [$shown['id'], $shown['title'], $shown['asked_by'], $shown['state'], $shown['work']['holder'], $shown['may_untie']],
        );
        // What it says can name a dispute or a bill. That it is waited for is said to everybody.
        self::assertSame([null, true], array_values(array_intersect_key($this->page($this->holder, $period)['readiness']['adviser_requests'][0], ['title' => 0, 'is_title_withheld' => 0])));

        $this->callAs($this->preparer, 'POST', self::URL.$period.'/review')->assertCreated();
        $this->callAs($this->preparer, 'POST', self::URL.$period.'/approval')->assertUnprocessable()->assertJsonPath('problems.0', 'blocked');

        // Answering it is work on the period, so it is not for whoever reviews it.
        $this->adviserIsAnswered($question, $this->reviewer)->assertUnprocessable()->assertJsonPath('problems', ['closing_is_theirs_to_sign']);
        $this->adviserIsAnswered($question, $this->manager)->assertOk();
        self::assertSame([], $this->holds($period));
        self::assertContains((int) $this->manager->id, $this->preparersOf($period));

        // Signed, it stays signed when the adviser says that they have what they need.
        $this->signPeriod($this->preparer, $period);
        $this->callAs($this->adviser, 'POST', $this->portal('requests/'.$question.'/closure'))->assertOk();
        self::assertSame(ClosingReadiness::APPROVAL_RECORDED, $this->page($this->preparer, $period)['readiness']['state']);
    }

    #[Test]
    public function an_adviser_names_a_period_of_these_books_and_only_while_the_accounts_are_open_to_them(): void
    {
        $period = $this->november();
        $elsewhere = $this->openedPeriod($this->stranger, $this->other, ClosingScope::MONTH, '2026-11-15');

        self::assertSame([$period], $this->callAs($this->adviser, 'GET', $this->portal())->assertOk()->json('data.closings.*.id'));
        $this->adviserAsks(['closing_period_id' => $elsewhere])->assertUnprocessable()->assertJsonPath('problems', ['closing_unknown']);
        // To name one is not to open it.
        $this->callAs($this->adviser, 'GET', self::URL.$period)->assertForbidden()->assertJsonPath('error', 'outside_engagement');

        $question = $this->adviserAsks(['closing_period_id' => $period])->assertCreated()->json('data.id');
        $this->engagement->update(['opens_accounting' => false]);

        self::assertSame([], $this->callAs($this->adviser, 'GET', $this->portal())->assertOk()->json('data.closings'));
        $this->adviserAsks(['title' => 'Another', 'closing_period_id' => $period])->assertUnprocessable()->assertJsonPath('problems', ['closing_unknown']);
        $theirs = $this->callAs($this->adviser, 'GET', $this->portal('requests'))->assertOk()->json('data.0');
        self::assertSame([$question, null, false], [$theirs['id'], $theirs['closing'], $theirs['is_for_a_closing']]);
        // The close still waits: what was asked for is still not there.
        self::assertContains('adviser_request_unanswered', $this->holds($period));

        // And it says for whom, also where the books are no longer on record as this business's.
        DB::table('legal_entity_companies')->where('legal_entity_id', $this->entity->id)->update(['link_state' => 'unlinked', 'unlinked_at' => now()]);
        self::assertContains('adviser_request_unanswered', $this->holds($period));
        self::assertSame([[$question, null, true, $this->adviser->name]], array_map(
            static fn (array $one): array => [$one['id'], $one['title'], $one['is_title_withheld'], $one['asked_by']],
            $this->page($this->preparer, $period)['readiness']['adviser_requests'],
        ));
    }

    #[Test]
    public function whoever_prepares_a_close_lets_it_wait_for_a_question_and_takes_back_only_their_own_word(): void
    {
        $period = $this->november();
        $question = $this->adviserAsks(['title' => 'The lease of the warehouse'])->assertCreated()->assertJsonPath('data.closing', null)->json('data.id');
        $tie = self::URL.$period.'/adviser-requests/'.$question;

        self::assertSame([$question], array_column($this->page($this->preparer, $period)['readiness']['adviser_requests_to_tie'], 'id'));
        self::assertSame([], $this->page($this->holder, $period)['readiness']['adviser_requests_to_tie']);
        self::assertNotContains('adviser_request_unanswered', $this->holds($period));

        $this->callAs($this->holder, 'PUT', $tie)->assertForbidden();
        $this->callAs($this->stranger, 'PUT', $tie)->assertNotFound();
        // A question about another business is not one about these books.
        $harbour = $this->legalEntity($this->other);
        $another = $this->adviserFromOutside('external_lawyer', 'Birch Adviser');
        $foreign = $this->questionOf($another, $harbour);
        $both = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING], [(int) $this->company->id, (int) $this->other->id]);
        $this->callAs($both, 'PUT', self::URL.$period.'/adviser-requests/'.$foreign)->assertNotFound();

        $this->callAs($this->preparer, 'PUT', $tie)->assertOk()->assertJsonPath('data.adviser_requests.0.may_untie', true);
        self::assertContains('adviser_request_unanswered', $this->holds($period));
        $this->callAs($this->preparer, 'DELETE', $tie)->assertOk()->assertJsonPath('data.adviser_requests', []);
        self::assertNotContains('adviser_request_unanswered', $this->holds($period));

        // What the adviser said themselves is answered, or two approvers go on without it.
        $theirs = $this->adviserAsks(['closing_period_id' => $period])->assertCreated()->json('data.id');
        $this->callAs($this->preparer, 'DELETE', self::URL.$period.'/adviser-requests/'.$theirs)
            ->assertUnprocessable()->assertJsonPath('problems', ['named_by_the_adviser']);

        // Nobody waits for an answer to somebody who no longer comes.
        $this->callAs($this->manager, 'POST', $this->desk('end'), ['reason' => 'The year is closed.'])->assertOk();
        self::assertNotContains('adviser_request_unanswered', $this->holds($period));

        $done = array_column($this->callAs($this->preparer, 'GET', self::URL.$period.'/history')->assertOk()->json('data'), 'action');
        self::assertContains('legal.closing_adviser_request_tied', $done);
        self::assertContains('legal.closing_adviser_request_untied', $done);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function november(): int
    {
        return $this->openedPeriod($this->preparer, $this->company, ClosingScope::MONTH, '2026-11-15');
    }

    private function nameReviewer(int $period, User $reviewer): void
    {
        $this->callAs($this->preparer, 'PUT', self::URL.$period.'/reviewer', ['reviewer_id' => $reviewer->id])->assertOk();
    }

    /** @param  array<string, mixed>  $with */
    private function asks(int $period, array $with): TestResponse
    {
        return $this->callAs($this->preparer, 'POST', self::URL.$period.'/missing-data', $with + [
            'subject' => 'The lease of the warehouse', 'subject_ar' => 'عقد إيجار المستودع',
            'affects' => 'Rent of the month', 'affects_ar' => 'إيجار الشهر',
        ]);
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed> the entry as whoever asked sees it
     */
    private function asked(int $period, array $with): array
    {
        return $this->asks($period, $with)->assertCreated()->json('data.missing_data.0');
    }

    /** @param  array<string, mixed>  $with */
    private function answer(User $by, int $entry, array $with = []): TestResponse
    {
        return $this->callAs($by, 'POST', '/api/v1/legal/closing/missing-data/'.$entry, $with + [
            'status' => ClosingBlocker::ANSWERED, 'answer' => 'It is in the file of the warehouse.',
        ]);
    }

    /** @return array<string, mixed> */
    private function page(User $reader, int $period): array
    {
        return $this->callAs($reader, 'GET', self::URL.$period)->assertOk()->json('data');
    }

    /** @return array<string, mixed> the one thing this period asked for, as one reader sees it */
    private function entry(User $reader, int $period): array
    {
        return $this->page($reader, $period)['readiness']['missing_data'][0];
    }

    /** @return list<string> why the period cannot be signed */
    private function holds(int $period): array
    {
        return array_column($this->page($this->preparer, $period)['readiness']['holding_the_close'], 'reason');
    }

    private function work(): Task
    {
        return Task::query()->withoutGlobalScopes()->where('kind', Task::CLOSING_INFORMATION)->sole();
    }

    /** @return list<int> */
    private function preparersOf(int $period): array
    {
        return ClosingPeriod::query()->withoutGlobalScopes()->findOrFail($period)->preparers();
    }

    private function portal(string $rest = ''): string
    {
        return rtrim('/api/v1/legal/portal/entities/'.$this->entity->id.'/'.$rest, '/');
    }

    private function desk(string $rest): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/engagements/'.$this->engagement->id.'/'.$rest;
    }

    /** @param  array<string, mixed>  $with */
    private function adviserAsks(array $with): TestResponse
    {
        return $this->callAs($this->adviser, 'POST', $this->portal('requests'), $with + [
            'kind' => LegalAdviceRequest::MISSING_DATA, 'title' => 'The statement of November',
        ]);
    }

    private function adviserIsAnswered(int $question, User $by): TestResponse
    {
        return $this->callAs($by, 'POST', $this->desk('requests/'.$question.'/answer'), ['answer' => 'It is in the shared folder.']);
    }

    /** What an adviser of another business asked it for, written straight to the table. */
    private function questionOf(User $adviser, LegalEntity $entity): int
    {
        return (int) LegalAdviceRequest::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'engagement_id' => $this->engage($adviser, $entity)->id, 'asked_by' => $adviser->id,
            'kind' => LegalAdviceRequest::MISSING_DATA, 'title' => 'Not of these books', 'dedupe_key' => str_repeat('e', 64), 'state' => LegalAdviceRequest::OPEN,
        ])->id;
    }
}
