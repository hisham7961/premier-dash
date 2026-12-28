<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Task;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** A task of the law or of the strategy that is given to an employee stays the same task on every page. */
final class OlderWorkTest extends TestCase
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
    public function a_task_of_the_law_given_to_an_employee_is_the_same_task_with_an_order_beside_it(): void
    {
        $task = $this->legalTask(['assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $order = $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $now = $task->refresh();
        $this->assertSame([(int) $task->id, Task::GENERAL, 'Renew the licence', null, (int) $this->layla->id, (int) $this->oursOffice->id], [$order->task_id, $now->kind, $now->title, $now->assigned_to, (int) $now->assigned_deployment_id, (int) $now->workforce_office_id]);
        $this->assertSame([1, 0], [DB::table('tasks')->count(), DB::table('tasks')->where('kind', 'workforce.order')->count()]);
        // Both trails tell of it: the one of the law, as for a person, and the one of the center.
        $this->assertSame([1, 1], [DB::table('audit_logs')->where('action', 'legal.task.updated')->count(), DB::table('audit_logs')->where('action', 'workforce.order.given')->count()]);
        // Nobody takes the employee for a person, and who is not let into the office is told that it is an employee and no more.
        $this->assertSame(['kind' => 'employee', 'name' => 'Layla', 'name_ar' => 'ليلى', 'title' => 'Financial Analyst', 'title_ar' => 'محللة مالية'], WhoHasIt::of($now, $this->owner));
        $this->assertSame(['kind' => 'employee', 'name' => null, 'name_ar' => null, 'title' => null, 'title_ar' => null], WhoHasIt::of($now, $this->stranger));

        $this->assertSame(['this_work_is_given_already'], $this->giveWork($this->layla, ['task' => $now, 'title' => '', 'purpose' => 'Once more'], $this->owner)->problems);
        $this->complete($this->take($order));
        $now = $task->refresh();
        $this->assertSame([Task::DONE, null, (int) $this->layla->id], [$now->state, $now->completed_by, (int) $now->completed_by_deployment_id]);
    }

    /** The pages that stood before know a name and nothing else, so the name itself says what it is. */
    #[Test]
    public function every_older_list_says_that_an_employee_has_it_and_counts_it_as_held(): void
    {
        $task = $this->legalTask(['target_on' => now()->addDays(3)->toDateString()]);
        $lists = fn (string $query = ''): array => $this->withSession(['two_factor_confirmed' => true])->actingAs($this->owner)->getJson('/api/v1/legal/tasks'.$query)->assertOk()->json('data');
        $this->assertCount(1, $lists('?unassigned=1'));
        $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);

        $this->assertSame([], $lists('?unassigned=1'));
        $row = $lists()[0];
        $this->assertSame([null, 'Layla (AI employee)', 'employee', 'ليلى'], [$row['assigned_to'], $row['assignee_name'], $row['who_has_it']['kind'], $row['who_has_it']['name_ar']]);
        app()->setLocale('ar');
        $this->assertSame('ليلى (موظف ذكاء اصطناعي)', WhoHasIt::named($task->refresh(), $this->owner));
        $this->assertSame('موظف ذكاء اصطناعي', WhoHasIt::named($task, $this->stranger));
        app()->setLocale('en');
        $inbox = $this->actingAs($this->owner)->getJson('/api/v1/legal/inbox/everybody')->assertOk()->json('data');
        $this->assertSame([['id' => null, 'name' => 'Layla (AI employee)', 'has_left' => false], true], [$inbox[0]['holder'], $inbox[0]['hand_on']['is_held']]);
    }

    #[Test]
    public function what_is_done_to_it_on_its_own_page_reaches_the_order(): void
    {
        $task = $this->legalTask();
        $order = $this->take($this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner));
        $older = app(TaskBoard::class);
        $this->assertSame([], $older->move($task->refresh(), Task::BLOCKED, $this->owner, 'The authority is closed')[1]);
        $this->assertStands('blocked', $order, 'stopped_on_the_board');
        $this->assertSame([], $older->assign($task->refresh(), $this->insider, $this->owner)[1]);
        $this->assertSame([null, null], [$this->now($order)->deployment_id, $this->now($order)->version_id]);
        $this->assertSame([], $older->move($task->refresh(), Task::OPEN, $this->insider)[1]);
        $this->assertStands('planned', $order, 'put_back_on_the_board');
        $this->assertSame([], $older->move($task->refresh(), Task::DONE, $this->insider, null, ['note' => 'Renewed'])[1]);
        $this->assertStands('closed', $order, 'done_on_the_board');
        $this->assertSame('order.stage:closed', last($this->told($order)));

        // What runs is stopped where it is taken away from the employee, and called off where the task is.
        $runs = $this->take($this->given($this->layla, ['task' => $second = $this->legalTask(['title' => 'Pay the fee']), 'title' => ''], $this->owner));
        $this->toldToStop = [];
        $older->move($second->refresh(), Task::CANCELLED, $this->owner, 'Not needed');
        $this->assertStands('cancelled', $runs, 'called_off_on_the_board');
        $this->assertSame([[(int) $runs->id, 'changed_on_the_board']], $this->toldToStop);
    }

    #[Test]
    public function what_ends_with_a_persons_word_or_belongs_elsewhere_is_not_given_to_an_employee(): void
    {
        $of = fn (Task $task, mixed $to = null, mixed $in = null): array => $this->giveWork($to ?? $this->layla, ['task' => $task, 'title' => ''], $this->owner, $in)->problems;

        $this->assertContains('this_work_is_of_another_office', $of($this->legalTask(['legal_entity_id' => $this->twoBooks->id])));
        $this->assertContains('this_work_is_of_another_office', $of($this->legalTask(), $this->employ($this->groupOffice), $this->groupOffice));
        $this->assertContains('this_work_is_of_another_office', $of(Task::query()->withoutGlobalScopes()->create(['scope_kind' => Task::SCOPE_GLOBAL, 'kind' => Task::GENERAL, 'title' => 'Read the law', 'state' => Task::OPEN, 'origin' => Task::BY_A_PERSON])->refresh()));
        $this->assertContains('this_work_is_finished', $of($this->legalTask(['state' => Task::DONE, 'completed_by' => $this->owner->id, 'completed_at' => now()])));

        // On its own page as well: an employee has only what its office covers, and nobody gives it without an office.
        [, $problems] = app(TaskBoard::class)->assign($this->legalTask(['legal_entity_id' => $this->twoBooks->id]), Assignee::employee($this->layla), $this->owner);
        $this->assertNotSame([], $problems);
        $this->assertSame(0, DB::table('workforce_orders')->count());
    }

    #[Test]
    public function the_older_board_goes_on_as_before_for_work_that_was_never_given_here(): void
    {
        $task = $this->legalTask();
        $board = app(TaskBoard::class);
        $this->assertSame([], $board->assign($task, $this->insider, $this->owner)[1]);
        $this->assertSame([], $board->move($task, Task::IN_PROGRESS, $this->insider)[1]);
        $this->assertSame([], $board->move($task, Task::DONE, $this->insider, null, ['note' => 'Done'])[1]);
        $this->assertSame([null, null, null, (int) $this->insider->id], [$task->workforce_office_id, $task->assigned_deployment_id, $task->completed_by_deployment_id, (int) $task->completed_by]);
        $this->assertSame([0, 0, 0], [DB::table('workforce_orders')->count(), DB::table('workforce_events')->where('type', 'like', 'order.%')->count(), DB::table('audit_logs')->where('action', 'like', 'workforce.order%')->count()]);
        $this->assertSame(['kind' => 'person', 'name' => $this->insider->name, 'name_ar' => null, 'title' => null, 'title_ar' => null], WhoHasIt::of($task, $this->owner));
    }

    #[Test]
    public function the_release_before_has_its_own_work_with_a_person_and_the_orders_find_their_tasks_again(): void
    {
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
        $duty = $this->given($this->layla, ['task' => $task = $this->legalTask(), 'title' => ''], $this->owner);
        $own = $this->given($this->layla);
        $stood = $this->now($own)->task->getAttributes();

        $this->artisan('premier:before-older-release --to=v5 --write')->expectsOutputToContain('Set aside: 1')->assertSuccessful();
        $this->assertSame([null, (int) $this->owner->id], [$task->refresh()->assigned_deployment_id, (int) $task->assigned_to]);
        // The older release finishes it, and knows no order.
        DB::table('tasks')->where('id', $task->id)->update(['state' => Task::DONE, 'completed_by' => $this->owner->id, 'completed_at' => now()]);
        $this->assertSame(2, DB::table('workforce_orders')->count());

        $this->artisan('premier:upgrade')->assertSuccessful();
        $this->artisan('premier:workforce-orders')->assertSuccessful();
        $this->assertEquals($stood, $this->now($own)->task->getAttributes());
        $this->assertStands('queued', $own);
        $this->assertStands('closed', $duty, 'done_on_the_board');
        $this->assertNull($this->now($duty)->deployment_id);
    }

    #[Test]
    public function it_goes_on_in_the_law_while_the_center_is_off(): void
    {
        $task = $this->legalTask();
        $order = $this->given($this->layla, ['task' => $task, 'title' => ''], $this->owner);
        $this->turnTheWorkforce(false);
        $this->app->forgetScopedInstances();
        $this->assertSame([], app(TaskBoard::class)->assign($task->refresh(), $this->insider, $this->owner)[1]);
        $this->assertSame([], app(TaskBoard::class)->move($task->refresh(), Task::DONE, $this->insider, null, ['note' => 'Renewed'])[1]);
        $this->assertStands('closed', $order);
        $this->assertSame(Stage::Closed, $this->now($order)->stage);
        $this->assertSame(['the_office_rests'], array_values(array_intersect($this->board()->move($this->given2(), Stage::Running, Actor::platform()), ['the_office_rests'])));
    }

    private function given2(): WorkforceOrder
    {
        return $this->order($this->oursOffice, $this->layla, ['stage' => 'queued', 'expects' => ['result' => 'A page']]);
    }
}
