<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Http\Support\Refusal;
use App\Models\Task;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderAim;
use App\Models\WorkforceOrderNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** What people do with work that was given, and what follows for whatever hangs on it. */
final class ActsOnWorkTest extends TestCase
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
    public function what_waited_goes_on_when_what_it_needs_is_finished(): void
    {
        $figures = $this->take($this->given($this->layla, ['title' => 'Bring the figures']));
        $paper = $this->given($this->layla, ['title' => 'Write the paper', 'resultsOf' => [(int) $figures->id]]);
        $note = $this->given($this->layla, ['title' => 'Send a note', 'after' => [(int) $figures->id, (int) $paper->id]]);
        $this->assertStands('waiting', $paper, OrderBoard::AFTER_ANOTHER);

        $this->begun = [];
        $this->complete($figures);
        $this->assertStands('queued', $paper);
        $this->assertStands('waiting', $note);
        $this->assertSame([(int) $paper->id], $this->begun);
    }

    #[Test]
    public function what_waited_is_told_what_failed_before_it_and_goes_on_once_that_is_mended(): void
    {
        $figures = $this->take($this->given($this->layla, ['title' => 'Bring the figures']));
        $paper = $this->given($this->layla, ['title' => 'Write the paper', 'resultsOf' => [(int) $figures->id]]);
        $this->assertSame([], $this->board()->move($figures, Stage::Failed, Actor::platform(), 'odoo_does_not_answer'));
        $this->assertStands('blocked', $paper, OrderBoard::FAILED_BEFORE);
        $this->assertSame(['what_it_needs_failed'], array_values(array_filter([$this->now($paper)->stage_reason])));

        // Somebody goes on with the first one: the second waits for it again by the next look, and goes on after it.
        $this->assertSame([], $this->board()->goOn($figures, $this->as($this->insider)));
        $this->assertSame(1, $this->board()->tidy($this->oursOffice));
        $this->assertStands('waiting', $paper);
        $this->take($figures);
        $this->complete($figures);
        $this->assertStands('queued', $paper);

        // Called off, or finished by hand where its result was needed, is said by its own name.
        $other = $this->given($this->insider, ['title' => 'By hand']);
        $needsIt = $this->given($this->layla, ['title' => 'With its result', 'resultsOf' => [(int) $other->id]]);
        $afterIt = $this->given($this->layla, ['title' => 'After it', 'after' => [(int) $other->id]]);
        $this->assertSame([], $this->board()->close($other, $this->as($this->insider), 'Done at the bank'));
        $this->assertStands('blocked', $needsIt, OrderBoard::NO_RESULT_BEFORE);
        $this->assertStands('queued', $afterIt);
    }

    #[Test]
    public function nothing_waits_in_a_circle_over_three_or_over_its_parts(): void
    {
        [$one, $two, $three] = array_map(fn (string $title): WorkforceOrder => $this->given($this->layla, ['title' => $title]), ['One', 'Two', 'Three']);
        $by = $this->as($this->insider);
        $this->assertSame([[], []], [$this->board()->needs($two, $one, $by), $this->board()->needs($three, $two, $by)]);
        $this->assertSame(['this_would_go_in_a_circle'], $this->board()->needs($one, $three, $by));
        $this->assertSame(['this_would_go_in_a_circle'], $this->board()->needs($one, $one, $by));
        // A whole ends after its parts, so no part waits for its own whole, nor for what waits for that.
        $part = $this->given($this->owner, ['title' => 'A part', 'parent' => $two]);
        $this->assertSame(['this_would_go_in_a_circle'], $this->board()->needs($part, $two, $by));
        $this->assertSame(['this_would_go_in_a_circle'], $this->board()->needs($part, $three, $by));
        $this->assertContains('this_would_go_in_a_circle', $this->giveWork($this->owner, ['title' => 'Another part', 'parent' => $two, 'after' => [(int) $three->id]])->problems);
        $this->assertSame(['order_not_found'], $this->board()->needs($one, $this->given($this->insider, in: $this->twoBooksOffice), $by));
    }

    #[Test]
    public function two_people_on_one_piece_of_work_do_not_write_over_each_other(): void
    {
        $order = $this->given($this->layla);
        $seen = $this->now($order)->lock_version;
        $mine = $this->now($order);
        // The other one pauses it before this one hands it on, who still looks at how it was.
        $this->assertSame([], $this->board()->pause($this->now($order), $this->as($this->owner), 'Not today', $seen));
        $this->assertSame([OrderBoard::CHANGED], $this->board()->reassign($mine, $this->as($this->insider), Assignee::person($this->insider), 'Nothing yet', seen: $seen));
        $this->assertStands('paused', $order);

        foreach (['pause' => ['Why'], 'cancel' => ['Why'], 'goOn' => [], 'close' => ['Done']] as $act => $said) {
            $this->assertSame([OrderBoard::CHANGED], $this->board()->{$act}($this->now($order), $this->as($this->insider), ...$said, seen: $seen), $act);
        }
        $this->assertSame([OrderBoard::CHANGED], $this->board()->redirect($this->now($order), $this->as($this->insider), ['purpose' => 'Else'], 'Why', $seen));
        $this->assertSame([OrderBoard::CHANGED], $this->board()->reopen($this->now($order), $this->as($this->insider), 'Why', $seen));
        $this->assertStands('paused', $order);
    }

    #[Test]
    public function calling_off_the_whole_stops_what_runs_under_it_and_ends_the_rest(): void
    {
        $whole = $this->given($this->insider, ['title' => 'The whole']);
        $runs = $this->take($this->given($this->layla, ['title' => 'Runs', 'parent' => $whole]));
        $waits = $this->given($this->layla, ['title' => 'Waits', 'parent' => $whole, 'after' => [(int) $runs->id]]);
        $done = $this->take($this->given($this->layla, ['title' => 'Done', 'parent' => $whole]));
        $this->complete($done);
        $this->runs = true;

        $this->assertSame(['its_parts_are_still_open'], $this->board()->close($whole, $this->as($this->insider), 'I did it'));
        $this->assertSame(['say_why'], $this->board()->cancel($whole, $this->as($this->insider), ' '));
        $this->assertSame([], $this->board()->cancel($whole, $this->as($this->insider), 'The offer was withdrawn'));
        $this->assertStands('cancelled', $whole);
        $this->assertStands('cancelled', $waits);
        $this->assertStands('completed', $done);
        // What runs comes to a safe place first, and is over when its run says so.
        $this->assertStands('stopping', $runs, 'to_cancel');
        $this->assertSame([[(int) $runs->id, 'to_cancel']], $this->toldToStop);
        $this->assertSame([], $this->board()->stopped($runs));
        $this->assertStands('cancelled', $runs);
        $this->assertSame(['nothing_was_stopped'], $this->board()->stopped($runs));

        $other = $this->given($this->insider, ['title' => 'Another whole']);
        $stays = $this->given($this->layla, ['title' => 'Stays', 'parent' => $other]);
        $this->assertSame([], $this->board()->cancel($other, $this->as($this->insider), 'Not needed', withParts: false));
        $this->assertStands('queued', $stays);
    }

    #[Test]
    public function another_aim_is_a_new_version_and_what_runs_begins_again_with_it(): void
    {
        $order = $this->take($this->given($this->layla, ['input' => ['question' => 'What was earned?']]));
        $this->runs = true;
        $by = $this->as($this->insider);
        $this->assertSame(['say_why'], $this->board()->redirect($order, $by, ['purpose' => 'To know the cost'], ''));
        $this->assertSame(['nothing_is_different'], $this->board()->redirect($order, $by, ['purpose' => 'To know what is earned'], 'No reason'));
        $this->assertSame(['input_has_an_unknown_part'], $this->board()->redirect($order, $by, ['input' => ['password' => 'x']], 'No reason'));
        $this->assertSame([], $this->board()->redirect($order, $by, ['purpose' => 'To know the cost', 'input' => ['question' => 'What was spent?']], 'The question was the wrong one'));
        $this->assertStands('stopping', $order, 'to_redirect');
        $this->begun = [];
        $this->assertSame([], $this->board()->stopped($order));
        $this->assertStands('queued', $order);
        $this->assertSame([[(int) $order->id], 2, 1], [$this->begun, $this->now($order)->plan_version, $this->now($order)->attempts]);
        $aims = $this->pastTheDoors(fn () => WorkforceOrderAim::query()->where('order_id', $order->id)->orderBy('number')->get());
        $this->assertSame([['To know what is earned', null], ['To know the cost', 'The question was the wrong one']], $aims->map(static fn (WorkforceOrderAim $one): array => [$one->purpose, $one->why])->all());

        $this->complete($this->take($order));
        $this->assertSame(['this_work_is_finished'], $this->board()->redirect($order, $by, ['purpose' => 'Else'], 'Why'));
    }

    #[Test]
    public function whoever_may_not_see_what_work_is_about_is_refused_with_a_sentence(): void
    {
        foreach ([WorkIsAbout::NOT_THIS_AREA, WorkIsAbout::NOT_THIS_FINDING, 'this_stays_with_the_adviser'] as $why) {
            $said = Refusal::sentences([$why], 'workforce_board');
            $this->assertSame([$why], array_column($said, 'code'));
            $this->assertNotSame($said[0]['en'], $said[0]['ar']);
        }
    }

    #[Test]
    public function handed_on_it_goes_with_what_is_done_and_what_is_open(): void
    {
        $order = $this->take($this->given($this->layla));
        $omar = $this->employ($this->oursOffice, ['limits' => ['seconds' => 60]], ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $by = $this->as($this->insider);
        $hand = fn (mixed $to): array => $this->board()->reassign($order, $by, $to instanceof WorkforceDeployment ? Assignee::employee($to) : Assignee::person($to), 'The figures are there', 'The text');
        $this->assertSame(['they_have_it_already'], $hand($this->layla));
        $this->assertSame(['this_person_cannot_have_it'], $hand($this->stranger));
        $this->assertSame(['the_employee_works_in_another_office'], $hand($this->employ($this->theirsOffice)));
        $this->assertSame(['the_employee_is_not_at_work'], $hand($this->employ($this->oursOffice, state: WorkforceDeployment::SUSPENDED)));

        $this->assertSame([], $hand($omar));
        $now = $this->now($order);
        $this->assertSame([Stage::Queued, (int) $omar->id, (int) $omar->version_id, (int) $omar->id, null], [$now->stage, $now->deployment_id, $now->version_id, (int) $now->task->assigned_deployment_id, $now->task->assigned_to]);
        $note = $this->pastTheDoors(fn () => WorkforceOrderNote::query()->where('order_id', $order->id)->where('kind', 'handover')->sole());
        $this->assertSame(['The figures are there', 'The text', (int) $this->insider->id], [$note->said, $note->open, (int) $note->by_user_id]);

        $this->assertSame([], $hand($this->owner));
        $now = $this->now($order);
        $this->assertSame([null, null, (int) $this->owner->id], [$now->deployment_id, $now->version_id, (int) $now->task->assigned_to]);
        // A person begins and finishes it with their own hands. It is closed, and no result of an employee is claimed.
        $this->assertSame([], $this->board()->start($order, $this->as($this->owner)));
        $this->assertStands('running', $order);
        $this->assertSame(['say_what_is_done'], $this->board()->close($order, $this->as($this->owner), ''));
        $this->assertSame([], $this->board()->close($order, $this->as($this->owner), 'Written and sent'));
        $this->assertStands('closed', $order, 'done_by_hand');
        $this->assertSame(['Written and sent', (int) $this->owner->id], [$this->now($order)->task->completion_note, (int) $this->now($order)->task->completed_by]);
    }

    #[Test]
    public function finished_work_is_opened_again_as_the_same_piece(): void
    {
        $order = $this->take($this->given($this->layla));
        $this->complete($order);
        $this->assertSame([], $this->board()->close($order, $this->as($this->insider)));
        $this->assertStands('closed', $order);
        $this->assertSame([], $this->board()->reopen($order, $this->as($this->insider), 'A month was missing'));
        $this->assertStands('reopened', $order, 'opened_again');
        $this->assertSame([null, null, 0], [$this->now($order)->task->completed_at, $this->now($order)->task->completed_by_deployment_id, $this->now($order)->attempts]);
        $this->assertSame([], $this->board()->goOn($order, $this->as($this->insider)));
        $this->assertStands('queued', $order);
        $this->assertSame(['order.given:queued', 'order.stage:running', 'order.stage:completed', 'order.stage:closed', 'order.stage:reopened', 'order.stage:queued'], $this->told($order));
        $this->assertSame(1, DB::table('workforce_orders')->count());
    }

    #[Test]
    public function it_is_tried_only_as_often_as_it_may_be(): void
    {
        $order = $this->given($this->layla, ['limits' => ['attempts' => 2]]);

        foreach ([1, 2] as $attempt) {
            $this->take($order);
            $this->assertSame(['say_when_it_is_tried_again'], $this->board()->move($order, Stage::RetryScheduled, Actor::platform(), 'odoo_does_not_answer'));
            $this->assertSame([], $this->board()->move($order, Stage::RetryScheduled, Actor::platform(), 'odoo_does_not_answer', ['retry_at' => now()->addMinute()]));
            $this->assertSame([], $this->board()->move($order, Stage::Queued, Actor::platform()));
        }

        $this->assertSame(['no_attempt_is_left'], $this->board()->move($order, Stage::Running, Actor::platform()));
        $this->assertSame([], $this->board()->move($order, Stage::Failed, Actor::platform(), 'odoo_does_not_answer'));
        // Somebody looked at it and lets it go on.
        $this->assertSame([], $this->board()->goOn($order, $this->as($this->insider)));
        $this->take($order);
    }

    #[Test]
    public function work_does_not_go_on_for_somebody_who_lost_the_company_or_with_an_employee_who_was_suspended(): void
    {
        $order = $this->given($this->layla);
        $theirs = $this->given($this->layla, ['title' => 'Of the owner'], $this->owner);
        DB::table('user_company_access')->where('user_id', $this->insider->id)->delete();
        $this->insider->unsetRelations();
        $this->app->forgetScopedInstances();
        $this->assertSame(['the_person_behind_it_is_gone'], $this->board()->move($order, Stage::Running, Actor::platform()));
        $this->assertStands('blocked', $order, 'the_person_behind_it_is_gone');
        $this->assertSame([], $this->board()->move($theirs, Stage::Running, Actor::platform()));

        // It cannot even be finished with a result, in the name of nobody.
        $other = $this->given($this->layla, ['title' => 'Another'], $this->owner);
        $this->pastTheDoors(fn () => $this->layla->forceFill(['state' => WorkforceDeployment::SUSPENDED])->save());
        $this->passed[(int) $theirs->id] = 7;
        $this->assertSame(['the_employee_is_not_at_work'], $this->board()->move($theirs, Stage::Completed, Actor::platform(), facts: ['deliverable' => 7]));
        $this->assertStands('blocked', $theirs, 'the_employee_is_not_at_work');
        // What nobody asked about is put down by the regular look.
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertStands('blocked', $other, 'the_employee_is_not_at_work');
    }

    #[Test]
    public function nothing_new_begins_while_the_office_rests_and_everything_keeps_its_place(): void
    {
        $order = $this->given($this->layla);
        $runs = $this->take($this->given($this->layla, ['title' => 'Runs']));
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->app->forgetScopedInstances();
        $this->assertSame(['the_office_rests'], $this->board()->move($order, Stage::Running, Actor::platform()));
        $this->assertStands('queued', $order);
        // What was finished in the meantime is finished.
        $this->complete($runs);
        $this->assertStands('completed', $runs);
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertStands('queued', $order);
    }

    #[Test]
    public function an_employee_touches_nothing_but_its_own_work(): void
    {
        $order = $this->given($this->layla);
        $omar = $this->employ($this->oursOffice, [], ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $this->assertSame(['this_is_not_your_work'], $this->board()->move($order, Stage::Running, $this->as($omar)));
        $this->assertSame(['this_is_not_your_work'], $this->board()->needs($order, $this->given($this->insider), $this->as($omar)));
        $this->assertSame(['this_cannot_happen_now'], $this->board()->cancel($order, $this->as($omar), 'Not needed'));
        $this->assertSame([], $this->board()->move($order, Stage::Running, $this->as($this->layla, $order)));
    }

    #[Test]
    public function overdue_work_is_told_of_once_to_whoever_answers_for_it(): void
    {
        $this->travelTo('2026-10-12 09:00:00');
        $this->given($this->layla, ['dueOn' => '2026-10-12', 'responsible' => (int) $this->owner->id]);
        $told = fn (): int => DB::table('notifications')->where('user_id', $this->owner->id)->where('title', 'Work you answer for is overdue')->count();
        // What goes wrong with one office is reported and does not stop the rest. Nothing may be.
        Exceptions::fake();
        $this->artisan('premier:workforce-orders');
        $this->assertSame(0, $told());
        $this->travelTo('2026-10-13 09:00:00');
        $this->artisan('premier:workforce-orders');
        $this->artisan('premier:workforce-orders');
        $this->assertSame(1, $told());
        Exceptions::assertNothingReported();
        $this->assertSame(1, DB::table('tasks')->where('state', Task::OPEN)->where('kind', 'workforce.order')->count());
    }
}
