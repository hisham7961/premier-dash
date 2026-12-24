<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** One list of what waits for one person, over the records that already say so. */
final class LegalInboxTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $company;

    private Company $other;

    private Jurisdiction $place;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'level' => 'country', 'code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->entity = $this->legalEntity($this->company, ['jurisdiction_id' => $this->place->id]);
    }

    /** @param  list<string>  $and */
    private function person(array $and = [], ?Company $of = null): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, ...$and], [($of ?? $this->company)->id]);
    }

    private function owedOn(string $day): LegalObligation
    {
        return $this->duty($this->entity, $this->place, $this->filingRule(), $day);
    }

    private ?LegalRuleVersion $rule = null;

    private function filingRule(): LegalRuleVersion
    {
        return $this->rule ??= $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 30], key: 'vat.due', packCode: 'KW.vat');
    }

    private function given(LegalObligation $duty, User $to, User $by, string $title, ?string $target = null, string $kind = Task::OBLIGATION_FILING): Task
    {
        [$task, $problems] = app(LegalEntityContext::class)->runUnscoped(
            fn (): array => app(TaskBoard::class)->openFor($duty, $kind, ['title' => $title, 'target_on' => $target], $by, $to),
        );
        self::assertSame([], $problems);

        return $task;
    }

    private function asking(User $by, string $operation = ApprovalOperation::STATUS_OVERRIDE, ?int $entityId = null): int
    {
        return (int) DB::table('approvals')->insertGetId([
            'operation' => $operation, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $entityId ?? $this->entity->id,
            'status' => Approval::PENDING, 'payload' => '{"why":"fixture"}', 'payload_digest' => str_repeat('a', 64),
            'requested_by' => $by->id, 'requested_at' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function inbox(User $reader, string $query = ''): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/inbox'.$query)->assertOk()->json();
    }

    #[Test]
    public function it_holds_the_work_given_to_the_reader_the_decisions_they_may_take_and_what_they_were_asked_to_step_in_on(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $me = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $colleague = $this->person();

        $mine = $this->given($this->owedOn('2027-01-10'), $me, $manager, 'Prepare the return', '2026-12-22');
        $this->given($this->owedOn('2027-02-10'), $colleague, $manager, 'Somebody else is on this');
        $waiting = $this->asking($manager);
        $this->asking($manager, ApprovalOperation::RULE_ACTIVATE);
        $late = $this->owedOn('2026-12-01');
        [, $problems] = app(LegalEntityContext::class)->runUnscoped(fn (): array => app(ObligationDesk::class)->escalate($late, $me, $manager, 'Nobody has answered.'));
        self::assertSame([], $problems);

        $answer = $this->inbox($me);

        // The one already late first, then by date, and what has no date by how long it has waited.
        self::assertSame(['step_in', 'task', 'decision'], array_column(array_column($answer['data'], 'kind'), 'code'));
        self::assertSame(['overdue', 'next_7_days', 'no_date'], array_column(array_column($answer['data'], 'due'), 'code'));
        self::assertSame($mine->id, $answer['data'][1]['id']);
        self::assertSame(['2026-12-22', 2, '2026-12-22', '2027-01-10'], [
            $answer['data'][1]['on'], $answer['data'][1]['days_left'], $answer['data'][1]['target_on'], $answer['data'][1]['statutory_due_on'],
        ]);
        self::assertSame('/legal/status/'.$late->id.'?entity='.$late->legal_entity_id, $answer['data'][0]['link']);
        // Which duty, and for when: "Prepare the return" says neither.
        self::assertSame([$late->period_key, $mine->subject->period_key], array_slice(array_column($answer['data'], 'period_key'), 0, 2));
        self::assertSame([null, $mine->subject->called(), null], array_column($answer['data'], 'about'));
        self::assertSame([false, true, false], array_column($answer['data'], 'closes_here'));
        self::assertSame($waiting, $answer['data'][2]['id']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $answer['data'][2]['title']['ar']);
        self::assertSame(['total' => 3, 'task' => 1, 'decision' => 1, 'step_in' => 1, 'overdue' => 1, 'next_7_days' => 1, 'next_30_days' => 0, 'later' => 0, 'no_date' => 1], $answer['meta']['counts']);

        // Somebody who only reads has nothing to decide, and is told so by the count.
        self::assertSame(0, $this->inbox($this->person())['meta']['counts']['total']);
    }

    /** It is theirs to do whoever it names, so it is listed. What it says is for who may know. */
    #[Test]
    public function work_that_can_name_somebody_is_listed_and_dated_with_its_words_withheld(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $readers = [[$this->person(), false], [$this->person([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_ADVERSE_EVENTS]), true]];

        foreach (Task::NAMES_PARTIES as $month => $kind) {
            foreach ($readers as $day => [$holder]) {
                $this->given($this->owedOn('2027-0'.($month + 1).'-1'.$day), $holder, $manager, 'Write to Saffron', '2026-12-2'.($month + 2), $kind);
            }
        }

        foreach ($readers as [$reader, $may]) {
            $listed = $this->inbox($reader)['data'];
            $dated = $this->getJson('/api/v1/legal/calendar?from=2026-12-01&to=2026-12-31&kinds[]=task')->assertOk()->json('data.entries');

            // Everybody's work is dated, and a person's own list holds one of each kind.
            self::assertSame([count(Task::NAMES_PARTIES), 2 * count(Task::NAMES_PARTIES)], [count($listed), count($dated)]);

            foreach ([...$listed, ...$dated] as $item) {
                self::assertSame([! $may, $may ? 'Write to Saffron' : null], [$item['is_title_withheld'], $item['title']['en'] ?? null], $item['link']);
            }
        }
    }

    #[Test]
    public function their_own_request_waits_for_somebody_else_only_where_a_second_person_is_asked_for(): void
    {
        $me = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->asking($me);
        self::assertSame(1, $this->inbox($me)['meta']['counts']['decision']);

        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [ApprovalOperation::STATUS_OVERRIDE], 'legal');
        self::assertSame(0, $this->inbox($me)['meta']['counts']['decision']);
    }

    #[Test]
    public function it_narrows_by_entity_company_kind_date_and_state_and_still_counts_the_rest(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $me = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->given($this->owedOn('2027-01-10'), $me, $manager, 'Prepare the return');
        $this->asking($manager);

        foreach ([
            '?kind=task' => 1, '?kind=step_in' => 0, '?due=next_30_days' => 1, '?due=no_date' => 1, '?state=open' => 1, '?state=waiting' => 1,
            '?entity='.$this->entity->id => 2, '?company='.$this->company->id => 2,
        ] as $query => $shown) {
            $answer = $this->inbox($me, $query);
            self::assertCount($shown, $answer['data'], $query);
            self::assertSame(2, $answer['meta']['counts']['total'], $query);
        }

        $this->actingAs($me)->getJson('/api/v1/legal/inbox?company='.$this->other->id)->assertNotFound();
        $this->actingAs($me)->getJson('/api/v1/legal/inbox?due=whenever')->assertUnprocessable();
    }

    #[Test]
    public function work_of_an_entity_they_are_not_looking_at_is_counted_and_not_shown(): void
    {
        $second = $this->legalEntity($this->other, ['jurisdiction_id' => $this->place->id, 'name' => 'Second Fixture Ltd']);
        $manager = $this->userWithEverything();
        $me = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW], [$this->company->id, $this->other->id]);

        $this->given($this->owedOn('2027-01-10'), $me, $manager, 'Here');
        $this->given($this->duty($second, $this->place, $this->filingRule(), '2027-01-11'), $me, $manager, 'There');

        $answer = $this->inbox($me, '?companies='.$this->company->id);
        self::assertSame([['en' => 'Here', 'ar' => 'Here']], array_column($answer['data'], 'title'));
        self::assertSame(1, $answer['meta']['elsewhere']);

        // Somebody who was never granted the other entity is told nothing about it, even as a number.
        Task::query()->withoutGlobalScopes()->update(['assigned_to' => ($colleague = $this->person())->id]);
        self::assertSame(0, $this->inbox($colleague)['meta']['elsewhere']);
    }

    /** One entry of the menu stands beside every page, so its number is about the reader and not about the company on screen. */
    #[Test]
    public function the_menu_counts_what_waits_in_all_a_reader_may_open_and_in_nothing_else(): void
    {
        $second = $this->legalEntity($this->other, ['jurisdiction_id' => $this->place->id, 'name' => 'Second Fixture Ltd']);
        $manager = $this->userWithEverything();
        $companies = [$this->company->id, $this->other->id];
        $holdsBoth = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], $companies);
        $holdsOne = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $mayNotDecide = $this->userWith([Permissions::LEGAL_VIEW], $companies);
        $hasNoCentre = $this->userWith([Permissions::REPORTS_VIEW, Permissions::LEGAL_APPROVE_ACTIONS], $companies);

        $this->given($this->owedOn('2027-01-10'), $holdsBoth, $manager, 'Prepare the return');
        $this->asking($manager);
        $this->asking($manager, entityId: (int) $second->id);

        $menu = fn (User $reader): ?int => $this->actingAs($reader)->getJson('/api/v1/auth/me')->assertOk()->json('user.legal_waiting');
        self::assertSame([3, 1, 0, null], array_map($menu, [$holdsBoth, $holdsOne, $mayNotDecide, $hasNoCentre]));

        // Looking at one company leaves the number as it is, and the list says how much of it is elsewhere.
        $list = $this->inbox($holdsBoth, '?companies='.$this->company->id);
        self::assertSame([2, 1, 3], [$list['meta']['counts']['total'], $list['meta']['elsewhere'], $list['meta']['waiting']]);
        self::assertSame(3, $this->getJson('/api/v1/legal/approvals?companies='.$this->company->id)->assertOk()->json('meta.waiting'));

        // Asking for the number leaves the companies the request was about where they were.
        self::assertCount(2, $list['data']);
        self::assertSame([$this->entity->id], array_values(array_unique(array_column(array_column($list['data'], 'entity'), 'id'))));
    }

    #[Test]
    public function a_request_leads_to_what_it_is_about_where_the_reader_may_open_that(): void
    {
        $duty = $this->owedOn('2027-01-10');
        $me = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $request = $this->asking($this->userWithEverything());
        $about = fn (string $type, int $id) => DB::table('approvals')->where('id', $request)->update(['subject_type' => $type, 'subject_id' => $id]);
        $leads = fn (): array => [
            $this->inbox($me)['data'][0]['record'],
            $this->getJson('/api/v1/legal/approvals')->assertOk()->json('data.0.record'),
            $this->getJson('/api/v1/legal/approvals/'.$request)->assertOk()->json('data.record'),
        ];

        $about(LegalObligation::class, (int) $duty->id);
        self::assertSame(array_fill(0, 3, "/legal/status/{$duty->id}?entity={$this->entity->id}"), $leads());

        // A record of an entity they were never granted, though the request itself is theirs to see.
        $second = $this->legalEntity($this->other, ['jurisdiction_id' => $this->place->id, 'name' => 'Second Fixture Ltd']);
        $about(LegalObligation::class, (int) $this->duty($second, $this->place, $this->filingRule(), '2027-01-11')->id);
        self::assertSame([null, null, null], $leads());
    }

    #[Test]
    public function the_alerts_of_the_centre_stand_beside_the_work_until_they_are_read(): void
    {
        $me = $this->person();
        $colleague = $this->person();
        $told = fn (User $who, string $type, ?LegalEntity $of): int => (int) Notification::query()->forceCreate([
            'user_id' => $who->id, 'type' => $type, 'severity' => 'warning', 'title' => 'Example', 'body' => 'Example',
            'deep_link' => '/legal/status/5', 'legal_entity_id' => $of?->id, 'dedupe_key' => $type.':'.$who->id.':'.$of?->id,
        ])->id;

        $mine = $told($me, NotificationTypes::LEGAL_OBLIGATION_OVERDUE, $this->entity);
        $told($colleague, NotificationTypes::LEGAL_OBLIGATION_OVERDUE, $this->entity);
        // Of an entity they were not granted, of something else, and of a request that is a row of the list already.
        $told($me, NotificationTypes::LEGAL_RENEWAL_DUE, $this->legalEntity($this->other, ['name' => 'Second Fixture Ltd']));
        $told($me, NotificationTypes::SYNC_FAILING, null);
        $told($me, NotificationTypes::LEGAL_APPROVAL_PENDING, $this->entity);

        $alerts = $this->inbox($me)['meta']['alerts'];
        self::assertSame([1, [$mine]], [$alerts['unread'], array_column($alerts['latest'], 'id')]);
        self::assertSame('/legal/status/5', $alerts['latest'][0]['deep_link']);

        $this->postJson('/api/v1/notifications/read', ['ids' => [$mine]])->assertOk();
        self::assertSame(['unread' => 0, 'latest' => []], $this->inbox($me)['meta']['alerts']);
    }

    #[Test]
    public function two_entities_are_read_together_and_each_day_is_counted_by_the_clock_of_its_own(): void
    {
        $this->travelTo('2026-12-20 20:30:00 UTC');
        $dubai = Jurisdiction::query()->create([
            'level' => 'country', 'code' => 'AE', 'country_code' => 'AE', 'name' => 'United Arab Emirates', 'timezone' => 'Asia/Dubai',
        ]);
        $second = $this->legalEntity($this->other, ['jurisdiction_id' => $dubai->id, 'name' => 'Second Fixture Ltd']);
        $manager = $this->userWithEverything();
        $me = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->company->id, $this->other->id]);

        $this->given($this->owedOn('2026-12-25'), $me, $manager, 'In Kuwait');
        $this->given($this->duty($second, $this->place, $this->filingRule(), '2026-12-25'), $me, $manager, 'In Dubai');

        // Half past eleven at night in Kuwait, and already the next day in Dubai.
        self::assertSame(
            ['In Kuwait' => 5, 'In Dubai' => 4],
            collect($this->inbox($me, '?companies=all')['data'])->mapWithKeys(fn (array $row): array => [$row['title']['en'] => $row['days_left']])->sortDesc()->all(),
        );
    }

    #[Test]
    public function whoever_holds_a_task_says_how_far_along_it_is_and_nobody_else_does(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $me = $this->person();
        $colleague = $this->person();
        $task = $this->given($this->owedOn('2027-01-10'), $me, $manager, 'Prepare the return');
        $say = fn (User $who, array $body) => $this->actingAs($who)->postJson('/api/v1/legal/inbox/tasks/'.$task->id.'/progress', $body);

        $say($colleague, ['state' => 'done'])->assertNotFound();
        $say($me, ['state' => 'cancelled'])->assertUnprocessable();
        $say($me, ['state' => 'blocked'])->assertUnprocessable()->assertJsonPath('refusals.0.code', 'blocked_states_no_reason');
        $say($me, ['state' => 'blocked', 'reason' => 'Waiting for the bank letter.'])->assertOk();
        $say($me, ['state' => 'done'])->assertOk()->assertJsonPath('data.state.code', 'done');
        $say($me, ['state' => 'in_progress'])->assertUnprocessable()->assertJsonPath('refusals.0.code', 'already_done');

        self::assertSame(0, $this->inbox($me)['meta']['counts']['total']);
        self::assertNotSame(LegalObligation::COMPLIANT, LegalObligation::query()->withoutLegalEntityScope()->sole()->compliance_status);

        $trail = AuditLog::query()->where('action', 'legal.task.updated')->orderBy('id')->get();
        self::assertCount(2, $trail);
        self::assertSame((int) $me->id, (int) $trail[1]->user_id);
        self::assertSame((int) $this->company->id, (int) $trail[1]->company_id);
        self::assertEquals(['before' => 'blocked', 'after' => 'done'], $trail[1]->changes['state']);
        self::assertStringNotContainsString('bank letter', (string) json_encode($trail->toArray()));
    }

    #[Test]
    public function work_is_handed_on_by_whoever_may_give_it_out_and_offered_to_nobody_else(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $me = $this->person();
        $duty = $this->owedOn('2027-01-10');
        $mine = $this->given($duty, $me, $manager, 'Prepare the return');
        $theirs = $this->given($duty, $manager, $manager, 'Find the receipt', kind: Task::OBLIGATION_EVIDENCE);
        app(LegalEntityContext::class)->runUnscoped(
            fn (): array => app(TaskBoard::class)->openFor($duty, Task::OBLIGATION_REVIEW, ['title' => 'Look at it again'], $manager),
        );

        self::assertSame([(int) $mine->id, false], [$this->inbox($me)['data'][0]['id'], $this->inbox($me)['data'][0]['may_hand_on']]);
        self::assertTrue($this->inbox($manager)['data'][0]['may_hand_on']);
        // The day of the law is there, so no reason stands in its place.
        self::assertSame(['2027-01-10', null], [$this->inbox($me)['data'][0]['statutory_due_on'], $this->inbox($me)['data'][0]['deadline_absence']]);

        // The page of the duty says the same of each piece of its work, one nobody has among them.
        $on = fn (User $who): array => $this->actingAs($who)->getJson("/api/v1/legal/obligations/{$duty->id}")->assertOk()->json('data.assignees');
        self::assertSame([false, false, false], array_column($on($me), 'may_hand_on'));
        self::assertSame([true, true, true], array_column($on($manager), 'may_hand_on'));
        self::assertSame([(int) $me->id, (int) $manager->id, null], array_column($on($me), 'assigned_to'));

        // What is not offered is refused as well.
        $this->actingAs($me)->postJson("/api/v1/legal/tasks/{$theirs->id}/assignment", ['assigned_to' => $me->id])->assertForbidden();
        $this->actingAs($manager)->postJson("/api/v1/legal/tasks/{$theirs->id}/assignment", ['assigned_to' => $me->id])->assertOk();
        self::assertSame([[], 2], [$this->inbox($manager)['data'], count($this->inbox($me)['data'])]);
    }

    /** Whoever gives work out sees who has what, and what nobody has, and gives it on from there. */
    #[Test]
    public function everybodys_work_is_listed_by_person_kind_day_and_state_with_what_nobody_has(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        [$first, $second] = [$this->person(), $this->person()];
        $duty = $this->owedOn('2027-01-10');
        $return = (int) $this->given($duty, $first, $manager, 'Prepare the return', '2026-12-18')->id;
        $receipt = (int) $this->given($duty, $second, $manager, 'Find the receipt', kind: Task::OBLIGATION_EVIDENCE)->id;
        [$review] = app(LegalEntityContext::class)->runUnscoped(
            fn (): array => app(TaskBoard::class)->openFor($duty, Task::OBLIGATION_REVIEW, ['title' => 'Look at it again'], $manager),
        );
        $list = fn (User $reader, string $query = ''): array => $this->actingAs($reader)->getJson('/api/v1/legal/inbox/everybody'.$query)->assertOk()->json();

        foreach ([
            '' => [$return, $receipt, $review->id], '?assigned_to='.$first->id => [$return], '?unassigned=1' => [$review->id],
            '?work='.Task::OBLIGATION_EVIDENCE => [$receipt], '?due=overdue' => [$return], '?state=in_progress' => [],
            '?company='.$this->company->id => [$return, $receipt, $review->id], '?jurisdiction_id='.$this->place->id => [$return, $receipt, $review->id],
            '?per_page=1&page=2' => [$receipt],
        ] as $query => $shown) {
            $answer = $list($manager, $query);
            self::assertSame($shown, array_column($answer['data'], 'id'), $query);
            // How much there is, and how much of it nobody has, stand still while the list is narrowed.
            self::assertSame([3, 1, 1], [$answer['meta']['counts']['total'], $answer['meta']['counts']['unassigned'], $answer['meta']['counts']['overdue']], $query);
        }

        self::assertEqualsCanonicalizing([(int) $first->id, (int) $second->id], array_column($answer['meta']['people'], 'id'));

        // Giving it on is offered to whoever may, and it is on the other list from then on.
        self::assertSame([null, null, null], array_column($list($first)['data'], 'hand_on'));
        self::assertSame(['id' => $return, 'kind' => Task::OBLIGATION_FILING, 'holder' => (int) $first->id, 'entity' => (int) $this->entity->id, 'company' => null], $list($manager)['data'][0]['hand_on']);
        $this->postJson("/api/v1/legal/tasks/{$return}/assignment", ['assigned_to' => $second->id])->assertOk();
        self::assertSame([$return, $receipt], array_column($list($manager, '?assigned_to='.$second->id)['data'], 'id'));

        // Work on the list of somebody who no longer signs in is marked, and what was done says by whom.
        $second->forceFill(['is_active' => false])->save();
        self::assertSame([true, true], array_column(array_column($list($manager, '?assigned_to='.$second->id)['data'], 'holder'), 'has_left'));
        $this->patchJson("/api/v1/legal/tasks/{$review->id}", ['state' => 'done', 'completion_note' => 'Read against the return.'])->assertOk();
        $done = $list($manager, '?state=done')['data'];
        self::assertSame([[$review->id], $manager->name, null], [array_column($done, 'id'), $done[0]['finished']['by'], $done[0]['hand_on']]);
        self::assertSame(2, $list($manager)['meta']['counts']['total']);
    }

    /** What is finished has no end, so the latest of it is read. One person's is looked for among all of it. */
    #[Test]
    public function finished_work_is_narrowed_before_it_is_cut_and_the_list_says_that_it_was(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        [$first, $second] = [$this->person(), $this->person()];
        $old = $this->given($this->owedOn('2027-01-10'), $first, $manager, 'Prepare the return');
        $over = static fn (User $by): array => ['state' => Task::DONE, 'assigned_to' => $by->id, 'completed_by' => $by->id];
        DB::table('tasks')->where('id', $old->id)->update([...$over($first), 'completed_at' => now()->subYear(), 'updated_at' => now()->subYear()]);
        $newer = [...array_diff_key((array) DB::table('tasks')->where('id', $old->id)->first(), ['id' => true]), ...$over($second), 'completed_at' => now(), 'updated_at' => now()];
        DB::table('tasks')->insert(array_fill(0, Inbox::LIMIT, $newer));

        $done = fn (string $query): array => $this->actingAs($manager)->getJson('/api/v1/legal/inbox/everybody?state=done'.$query)->assertOk()->json();
        self::assertSame([Inbox::LIMIT, true], [$done('')['meta']['total'], $done('')['meta']['is_cut']]);

        foreach (['&assigned_to='.$first->id => false, '&company='.$this->company->id => true, '&jurisdiction_id='.$this->place->id => true, '&work='.Task::OBLIGATION_EVIDENCE => false] as $query => $isCut) {
            self::assertSame($isCut, $done($query)['meta']['is_cut'], $query);
        }
        self::assertSame([(int) $old->id], array_column($done('&assigned_to='.$first->id)['data'], 'id'));
        self::assertFalse($this->getJson('/api/v1/legal/inbox/everybody')->assertOk()->json('meta.is_cut'));
    }

    #[Test]
    public function everybodys_work_leaves_out_other_companies_and_withholds_what_may_name_somebody(): void
    {
        $second = $this->legalEntity($this->other, ['jurisdiction_id' => $this->place->id, 'name' => 'Second Fixture Ltd']);
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $named = $this->given($this->owedOn('2027-01-10'), $this->person(), $manager, 'Write to Saffron', kind: Task::NAMES_PARTIES[0]);
        $this->given($this->duty($second, $this->place, $this->filingRule(), '2027-01-11'), $this->person([], $this->other), $this->userWithEverything(), 'There');

        $rows = $this->actingAs($manager)->getJson('/api/v1/legal/inbox/everybody')->assertOk()->json('data');
        self::assertSame([[(int) $named->id], [null], [true]], [array_column($rows, 'id'), array_column($rows, 'title'), array_column($rows, 'is_title_withheld')]);
        self::assertStringNotContainsString('Saffron', (string) json_encode($rows));

        $this->getJson('/api/v1/legal/inbox/everybody?entity='.$second->id)->assertNotFound();
        $this->getJson('/api/v1/legal/inbox/everybody?company='.$this->other->id)->assertNotFound();
        $this->actingAs($this->userWith([Permissions::REPORTS_VIEW], [$this->company->id]))->getJson('/api/v1/legal/inbox/everybody')->assertForbidden();
    }

    #[Test]
    public function the_board_leaves_the_same_trail_with_the_company_and_what_it_said_before(): void
    {
        $manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $first = $this->person();
        $second = $this->person();
        $duty = $this->owedOn('2027-01-10');
        $open = fn (array $and = []) => $this->actingAs($manager)->postJson('/api/v1/legal/obligations/'.$duty->id.'/tasks', [
            'kind' => Task::OBLIGATION_FILING, 'title' => 'Prepare the return', 'target_on' => '2027-01-05', ...$and,
        ])->assertCreated();

        $task = $open(['assign_to' => $first->id])->json('data.id');
        $this->actingAs($manager)->postJson("/api/v1/legal/tasks/{$task}/assignment", ['assigned_to' => $second->id])->assertOk();
        // Asked for again, the board hands back the one that is open. Nothing is opened a second time.
        $open();

        $trail = AuditLog::query()->where('action', 'like', 'legal.task.%')->orderBy('id')->get();
        self::assertSame(['legal.task.opened', 'legal.task.assigned'], $trail->pluck('action')->all());
        self::assertSame([(int) $this->company->id], $trail->pluck('company_id')->map(intval(...))->unique()->all());
        self::assertEquals(['before' => null, 'after' => '2027-01-05'], $trail[0]->changes['target_on']);
        self::assertEquals(['before' => (int) $first->id, 'after' => (int) $second->id], $trail[1]->changes['assigned_to']);
    }

    #[Test]
    public function the_legal_inbox_is_one_place_and_the_notifications_page_is_still_its_own(): void
    {
        $inboxes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => $route->methods()[0] === 'GET' && str_ends_with($route->uri(), '/inbox'))
            ->map(static fn ($route): string => $route->uri())->values()->all();

        // What waits for a decision in the strategic center is a list of its own. A legal matter in it opens the legal one.
        self::assertSame(['api/v1/legal/inbox', 'api/v1/strategy/companies/{entity}/inbox'], $inboxes);
        $this->actingAs($this->person())->getJson('/api/v1/notifications')->assertOk();
        self::assertTrue(class_exists(NotificationDispatcher::class));
    }

    #[Test]
    public function fifty_decisions_more_that_wait_are_counted_and_ask_the_database_nothing_more(): void
    {
        $asking = $this->person();
        $boss = $this->person([Permissions::LEGAL_APPROVE_ACTIONS]);
        $statements = function (int $waiting) use ($asking, $boss): int {
            while (DB::table('approvals')->count() < $waiting) {
                $this->asking($asking);
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $this->inbox($boss);
            DB::disableQueryLog();
            self::assertSame($waiting, $page['meta']['counts'][Inbox::DECISION] ?? null);
            self::assertCount($waiting, $page['data']);

            return count(DB::getQueryLog());
        };

        $statements(10);
        self::assertSame($statements(10), $statements(60), 'each request that waits is looked up on its own');
    }
}
