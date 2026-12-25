<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** What holds for a piece of work holds on every page, for every hand and after a stay on an older release. */
final class EveryWayInTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWork();
        $this->layla = $this->employ($this->oursOffice);
    }

    #[Test]
    public function an_open_approval_stays_open_whichever_page_or_release_moves_the_work(): void
    {
        [$task, $order] = $this->older();
        $this->asksForAnApproval($order);

        $this->onItsPage($task, ['state' => 'in_progress'])->assertUnprocessable()->assertJsonPath('problems', ['an_employee_has_this_work'])->assertJsonStructure(['refusals' => [['en', 'ar']]]);
        $this->assertStands('needs_approval', $order, 'level_asks_for_it');
        $this->onItsPage($task, ['state' => 'open'])->assertOk();
        $this->assertStands('planned', $order);
        $this->assertSame(['it_waits_for_an_approval'], $this->board()->move($this->now($order), Stage::Queued, Actor::person($this->insider)));
        $this->assertSame([], $this->board()->goOn($this->now($order), $this->as($this->owner)));
        $this->assertStands('needs_approval', $order, 'still_open');

        // Called off and taken up again, it asks for the same approval.
        $own = $this->given($this->layla, ['title' => 'Another']);
        $this->asksForAnApproval($own);
        $this->assertSame([], $this->board()->cancel($own, $this->as($this->insider), 'Not now'));
        $this->assertSame([], $this->board()->reopen($own, $this->as($this->insider), 'After all'));
        $this->assertSame([], $this->board()->goOn($own, $this->as($this->insider)));
        $this->assertStands('needs_approval', $own, 'still_open');

        // The release before knows neither the employee nor the approval, and somebody begins the work there.
        $this->begun = [];
        app(WorkSetAside::class)->setAside('v5');
        DB::table('tasks')->where('id', $task->id)->update(['state' => Task::IN_PROGRESS, 'blocked_reason' => null]);
        app(WorkSetAside::class)->bringBack();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertStands('needs_approval', $order);
        $this->assertSame(['approval', null], [$this->now($order)->awaits, $this->now($order)->deployment_id]);
        $this->assertSame([], $this->begun);
    }

    #[Test]
    public function work_of_another_center_is_given_and_changed_here_only_by_whom_that_center_lets(): void
    {
        $gives = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN, P::LEGAL_VIEW], $this->books()), $this->ours);
        $task = $this->legalTask(['assigned_to' => $this->owner->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $this->onItsPage($task, ['state' => 'cancelled'], $gives)->assertForbidden();
        $this->ask('', ['task' => $task->id, 'purpose' => 'Theirs now', 'to' => 'd'.$this->layla->id, 'expects' => ['result' => 'A page']], $gives)->assertUnprocessable()->assertJsonPath('problems', ['not_yours_to_give']);
        $this->assertSame([(int) $this->owner->id, null], [(int) $task->refresh()->assigned_to, $task->assigned_deployment_id]);

        $order = $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $this->assertSame([], $this->ask("/{$order->id}", [], $gives, 'GET')->assertOk()->json('data.may'));
        $this->ask("/{$order->id}/cancel", ['seen' => 1, 'why' => 'x'], $gives)->assertForbidden();
        $this->ask("/{$order->id}/reassign", ['seen' => 1, 'to' => 'u'.$gives->id, 'done' => 'x'], $gives)->assertForbidden();
        $this->assertStands('queued', $order);
        // What began here is theirs to give and to call off, as it was.
        $own = $this->given($this->layla, by: $gives);
        $this->ask("/{$own->id}/cancel", ['seen' => 1, 'why' => 'x'], $gives)->assertOk();
    }

    #[Test]
    public function an_approval_holds_for_the_aim_and_the_employee_it_was_given_for(): void
    {
        $order = $this->given($this->layla);
        $this->asksForAnApproval($order);
        $this->assertSame(['it_waits_for_an_approval'], $this->goesOnWith($order, $this->approval($order, ['subject_version' => null])));
        $this->assertSame([], $this->goesOnWith($order, $this->approval($order)));
        // Another day is no other aim.
        $this->assertSame([], $this->board()->redirect($this->now($order), $this->as($this->insider), ['due_on' => now()->addMonth()->toDateString()], 'Later'));
        $this->assertStands('queued', $order);

        $this->assertSame([], $this->board()->redirect($this->now($order), $this->as($this->insider), ['purpose' => 'Something else'], 'Changed'));
        $this->assertStands('needs_approval', $order, 'it_changed_since_it_was_approved');
        $this->assertSame([], $this->goesOnWith($order, $this->approval($this->now($order))));
        // The same while it runs: it stops first, and asks then.
        $this->runs = true;
        $this->take($order);
        $this->assertSame([], $this->board()->redirect($this->now($order), $this->as($this->insider), ['purpose' => 'A third thing'], 'Changed'));
        $this->assertStands('stopping', $order);
        $this->assertSame([], $this->board()->stopped($order));
        $this->assertStands('needs_approval', $order, 'it_changed_since_it_was_approved');
        $this->assertSame([], $this->goesOnWith($order, $this->approval($this->now($order))));

        $this->assertSame([], $this->board()->reassign($this->now($order), $this->as($this->insider), Assignee::employee($this->employ($this->oursOffice)), 'Nothing yet'));
        $this->assertStands('needs_approval', $order, 'it_changed_since_it_was_approved');
        $this->assertSame([], $this->goesOnWith($order, $this->approval($this->now($order))));
        // A person who takes it over acts by their own rights.
        $this->assertSame([], $this->board()->reassign($this->now($order), $this->as($this->insider), Assignee::person($this->insider), 'Nothing yet'));
        $this->assertStands('queued', $order);
    }

    #[Test]
    public function the_way_back_is_open_with_work_that_one_employee_handed_to_another(): void
    {
        [$task, $order] = $this->older();
        $this->assertSame([], $this->board()->reassign($this->now($order), $this->as($this->layla), Assignee::employee($this->employ($this->oursOffice)), 'Half of it'));
        $this->assertNull($task->refresh()->assigned_by);
        app(WorkSetAside::class)->setAside('v5');
        $this->assertSame([(int) $this->owner->id, (int) $this->owner->id, null], [(int) $task->refresh()->assigned_to, (int) $task->assigned_by, $task->assigned_deployment_id]);
        $this->assertNotNull($task->assigned_at);
    }

    #[Test]
    public function nothing_that_was_said_about_a_closed_record_reaches_its_reader_by_page_or_notice(): void
    {
        [$task, $order] = $this->older(['kind' => Task::AUDIT_REMEDIATION, 'title' => 'Ask Mr Hidden about it', 'assigned_to' => $this->owner->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()], [
            'purpose' => 'Hidden aim', 'expects' => ['result' => 'Letter to Mr Hidden'], 'expectedOutcome' => 'Mr Hidden pays', 'responsible' => (int) $this->insider->id, 'about' => 'hidden:1', 'evidence' => 'x',
        ]);
        $this->board()->move($order, Stage::NeedsAnswer, Actor::employee($this->layla), 'which_one', ['note' => 'Which Hidden?']);
        $page = $this->ask("/{$order->id}", [], $this->insider, 'GET')->assertOk()->assertJsonPath('data.is_closed_to_you', true)->assertJsonPath('data.may', ['pause']);
        $this->assertStringNotContainsStringIgnoringCase('hidden', (string) $page->content());
        $told = DB::table('notifications')->where('user_id', $this->insider->id)->get(['body', 'body_ar'])->all();
        $this->assertEquals([(object) ['body' => "Work no. {$order->id}", 'body_ar' => "العمل رقم {$order->id}"]], $told);
        $this->ask("/{$order->id}/cancel", ['seen' => 2, 'why' => 'x'])->assertForbidden();
        $this->assertStringContainsString('Letter to Mr Hidden', (string) $this->ask("/{$order->id}", [], $this->owner, 'GET')->content());
    }

    #[Test]
    public function an_employee_changes_hands_on_and_begins_nothing_of_the_work_of_another(): void
    {
        $by = $this->as($omar = $this->employ($this->oursOffice));
        $third = Assignee::employee($this->employ($this->oursOffice));
        $order = $this->given($this->layla);
        $planned = $this->given($this->layla, ['title' => 'Planned', 'begins' => false]);
        $this->assertSame(['this_is_not_your_work'], $this->board()->redirect($this->now($order), $by, ['purpose' => 'What Omar wants'], 'Because'));
        $this->assertSame(['this_is_not_your_work'], $this->board()->reassign($this->now($order), $by, $third, 'Nothing'));
        $this->assertSame(['this_is_not_your_work'], $this->board()->goOn($this->now($planned), $by));
        $this->take($order);
        $this->assertSame(['this_cannot_happen_now'], $this->board()->pause($this->now($order), $by, 'Because'));
        $this->assertSame(['this_cannot_happen_now'], $this->board()->cancel($this->now($order), $by, 'Because'));
        $this->assertStands('running', $order);
        $this->assertSame([], $this->toldToStop);

        // Of its own it hands on what it may.
        $own = $this->given($omar, ['title' => 'Of Omar']);
        $this->forbidden = 'hand_over';
        $this->assertSame(['not_by_itself'], $this->board()->reassign($this->now($own), $by, $third, 'Half'));
        $this->forbidden = null;
        $this->assertSame([], $this->board()->reassign($this->now($own), $by, $third, 'Half'));
    }

    #[Test]
    public function the_review_a_risk_asks_for_goes_with_the_work_and_its_reviewer_finishes_it(): void
    {
        $strict = $this->employ($this->oursOffice, ['review' => ['routine' => 'none', 'moderate' => 'person', 'sensitive' => 'person']]);
        $plan = $this->given(null, ['risk' => 'moderate', 'begins' => false, 'title' => 'Planned']);
        $hand = fn (?User $reviewer): array => $this->board()->reassign($this->now($plan), $this->as($this->insider), Assignee::employee($strict), 'Nothing yet', reviewer: $reviewer === null ? null : Assignee::person($reviewer));
        $this->assertSame(['name_a_person_to_review_it'], $hand(null));
        $this->assertSame(['the_reviewer_asked_for_it'], $hand($this->insider));
        $this->assertSame([], $hand($this->owner));
        $this->assertSame((int) $this->owner->id, $this->now($plan)->reviewer_user_id);

        $does = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], $this->books()), $this->ours);
        $order = $this->given($does, ['risk' => 'sensitive', 'reviewer' => Assignee::person($this->owner)]);
        $next = $this->given($this->layla, ['title' => 'Next', 'after' => [(int) $order->id]]);
        $this->ask("/{$order->id}/finish", ['seen' => 1, 'done' => 'The bank was called'], $does)->assertOk()->assertJsonPath('data.stage', 'in_review')->assertJsonPath('data.may', ['pause', 'attach']);
        $this->assertStands('waiting', $next);
        $this->assertSame(['the_reviewer_says_whether_it_is_finished'], $this->board()->close($this->now($order), $this->as($this->insider), 'It is fine'));
        [, $problems] = app(TaskBoard::class)->move($this->now($order)->task, Task::DONE, $does, null, ['note' => 'It is fine']);
        $this->assertSame(['the_reviewer_says_whether_it_is_finished'], $problems);
        $this->ask("/{$order->id}/finish", ['seen' => 2, 'done' => 'Looked at it'], $this->owner)->assertOk()->assertJsonPath('data.stage', 'closed');
        $task = $this->now($order)->task;
        $this->assertSame(['The bank was called', (int) $does->id], [$task->completion_note, (int) $task->completed_by]);
        $this->assertStands('queued', $next);

        // Nobody finishes by hand what waits for an approval, whoever has it now.
        $open = $this->given($this->layla, ['title' => 'Pay it']);
        $this->asksForAnApproval($open);
        $this->assertSame([], $this->board()->reassign($this->now($open), $this->as($this->insider), Assignee::person($this->insider), 'Nothing yet'));
        $this->assertSame(['it_waits_for_an_approval'], $this->board()->close($this->now($open), $this->as($this->insider), 'Paid'));
        [, $problems] = app(TaskBoard::class)->move($this->now($open)->task, Task::DONE, $this->insider, null, ['note' => 'Paid']);
        $this->assertSame(['it_waits_for_an_approval'], $problems);
        // Nor does the older page give it to whoever reviews it.
        [, $problems] = app(TaskBoard::class)->assign($this->now($plan)->task, $this->owner, $this->insider);
        $this->assertSame(['the_reviewer_did_the_work'], $problems);
        $this->assertSame((int) $strict->id, (int) $this->now($plan)->task->assigned_deployment_id);
    }

    #[Test]
    public function a_result_is_kept_as_a_result_and_a_person_says_what_happened_outside(): void
    {
        [$task, $order] = $this->older([], ['expects' => ['result' => 'The licence is renewed at the ministry']]);
        $this->complete($this->take($order), 7);
        $this->assertSame([Task::DONE, "نتيجة موظف الذكاء الاصطناعي جاهزة (رقم 7).\nThe result of the AI employee is ready (no. 7)."], [$task->refresh()->state, $task->completion_note]);

        foreach ([Task::CORRESPONDENCE_ACTION, Task::REGISTRATION_RENEWAL] as $kind) {
            [$letter, $order] = $this->older(['kind' => $kind, 'title' => 'Answer the ministry'], ['expects' => ['result' => 'The answer has reached the ministry']]);
            $next = $this->given($this->layla, ['title' => 'After '.$kind, 'after' => [(int) $order->id]], $this->owner);
            $this->complete($this->take($order), 7);
            $this->assertStands('in_review', $order, 'a_person_confirms_it_outside');
            $this->assertSame([Task::IN_PROGRESS, null], [$letter->refresh()->state, $letter->completion_note]);
            $this->assertSame(['this_work_ends_with_a_persons_word'], $this->board()->move($this->now($order), Stage::Completed, Actor::person($this->insider), facts: ['deliverable' => 7]));
            $this->assertSame([(int) $order->id], array_column($this->callAs($this->owner, 'GET', '/api/v1/workforce/mine/orders')->json('data.groups.1.orders'), 'id'));

            $this->onItsPage($letter, ['state' => 'done', 'completion_note' => 'Handed in at the counter'])->assertOk();
            $this->assertStands('closed', $order, 'done_on_the_board');
            $this->assertSame(['Handed in at the counter', (int) $this->owner->id], [$letter->refresh()->completion_note, (int) $letter->completed_by]);
            $this->assertStands('queued', $next);
        }
    }

    #[Test]
    public function a_state_set_on_an_older_page_stops_what_runs_and_claims_nothing_that_did_not_happen(): void
    {
        [$unbegun, $waits] = $this->older();
        $this->onItsPage($unbegun, ['state' => 'in_progress'])->assertUnprocessable();
        $this->assertStands('queued', $waits);

        $this->runs = true;
        foreach (['blocked' => ['blocked', 'stopped_on_the_board'], 'open' => ['planned', 'put_back_on_the_board']] as $state => [$stage, $why]) {
            [$task, $order] = $this->older(['title' => 'Set to '.$state]);
            $this->take($order);
            $this->toldToStop = [];
            $this->onItsPage($task, ['state' => $state, 'reason' => 'The authority is closed'])->assertOk();
            $this->assertStands('stopping', $order);
            $this->assertSame([[(int) $order->id, 'changed_on_the_board']], $this->toldToStop);
            $this->assertSame(['this_cannot_happen_now'], $this->board()->goOn($this->now($order), $this->as($this->owner)));
            $this->assertSame([], $this->board()->stopped($order));
            $this->assertStands($stage, $order, $why);
            $this->assertSame($state === 'blocked' ? 'The authority is closed' : null, $task->refresh()->blocked_reason);
        }

        // A whole is finished once its parts are, and called off with them.
        [$task, $whole] = $this->older(['title' => 'The whole']);
        $part = $this->given($this->employ($this->oursOffice), ['title' => 'Part', 'parent' => $this->now($whole)], $this->owner);
        $this->onItsPage($task, ['state' => 'done'])->assertUnprocessable()->assertJsonPath('problems', ['its_parts_are_still_open']);
        $this->onItsPage($task, ['state' => 'cancelled'])->assertOk();
        $this->assertStands('cancelled', $whole);
        $this->assertStands('cancelled', $part, 'the_whole_was_called_off');
    }

    #[Test]
    public function what_becomes_ready_while_the_workforce_is_off_begins_once_it_is_on_again(): void
    {
        $first = $this->given($this->insider, ['title' => 'First']);
        $next = $this->given($this->layla, ['title' => 'Next', 'after' => [(int) $first->id]]);
        $stood = $this->given($this->layla, ['title' => 'Stood in the queue']);
        $this->turnTheWorkforce(false);
        $this->begun = [];
        $this->assertSame([], app(TaskBoard::class)->move($this->now($first)->task, Task::DONE, $this->insider, null, ['note' => 'Done'])[1]);
        $this->assertStands('waiting', $next, 'the_office_rests');
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertSame([], $this->begun);

        $this->turnTheWorkforce(true);
        $this->app->forgetScopedInstances();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertStands('queued', $next);
        $this->assertEqualsCanonicalizing([(int) $next->id, (int) $stood->id], array_values(array_unique($this->begun)));
    }

    #[Test]
    public function the_same_given_twice_to_a_department_is_one_piece_of_work(): void
    {
        $finance = (int) $this->pastTheDoors(fn () => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance_x', 'name_en' => 'Finance', 'name_ar' => 'المالية', 'lead_deployment_id' => $this->layla->id])->id);
        $one = $this->giveWork(null, ['department' => $finance]);
        $two = $this->giveWork(null, ['department' => $finance]);
        $this->assertSame([true, false, (int) $one->order->id], [$one->created, $two->created, (int) $two->order->id]);
        $this->assertSame([(int) $one->order->id], $this->begun);
    }

    #[Test]
    public function work_of_a_person_who_is_gone_stands_still_and_whoever_answers_for_it_is_told(): void
    {
        $gone = [];

        foreach (['account' => fn (User $one) => $one->forceFill(['is_active' => false])->save(), 'company' => fn (User $one) => DB::table('user_company_access')->where('user_id', $one->id)->delete()] as $title => $goes) {
            $person = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], $this->books()), $this->ours);
            $order = $this->given($person, ['title' => 'Lost the '.$title, 'responsible' => (int) $this->owner->id]);
            $title === 'company' && $this->assertSame([], $this->board()->start($order, $this->as($person)));
            $goes($person);
            $gone[$title] = $order;
        }

        $stays = $this->given($this->insider, ['title' => 'Stays']);
        $this->app->forgetScopedInstances();
        $this->artisan('premier:workforce-orders')->assertSuccessful();

        foreach ($gone as $order) {
            $this->assertStands('blocked', $order, 'the_person_who_has_it_is_gone');
        }

        $this->assertStands('queued', $stays);
        $this->assertSame(['Lost the account', 'Lost the company'], DB::table('notifications')->where('user_id', $this->owner->id)->where('type', 'like', 'workforce%')->orderBy('id')->pluck('body')->all());
        $this->assertSame([], $this->board()->reassign($this->now($gone['account']), $this->as($this->insider), Assignee::person($this->insider), 'Nothing yet'));
        $this->assertStands('queued', $gone['account']);
    }

    /** @return array{0: Task, 1: WorkforceOrder} a task of the law an employee has */
    private function older(array $task = [], array $as = []): array
    {
        $task = $this->legalTask($task);

        return [$task, $this->given($this->layla, $as + ['task' => $task, 'title' => ''], $this->owner)];
    }

    private function asksForAnApproval(WorkforceOrder $order): void
    {
        $this->assertSame([], $this->board()->move($order, Stage::NeedsApproval, Actor::employee($this->layla), 'level_asks_for_it'));
    }

    /** @return list<string> */
    private function goesOnWith(WorkforceOrder $order, int $approval): array
    {
        return app(OrderBoard::class)->move($this->now($order), Stage::Queued, $this->as($this->owner), facts: ['approval' => $approval]);
    }

    /** @return list<int> */
    private function books(): array
    {
        return DB::table('user_company_access')->where('user_id', $this->insider->id)->pluck('company_id')->map(intval(...))->all();
    }

    private function onItsPage(Task $task, array $said, ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'PATCH', '/api/v1/legal/tasks/'.$task->id, $said);
    }

    private function ask(string $path, array $said, ?User $by = null, string $how = 'POST'): TestResponse
    {
        return $this->callAs($by ?? $this->insider, $how, '/api/v1/workforce/offices/'.$this->oursOffice->id.'/orders'.$path, $said);
    }
}
