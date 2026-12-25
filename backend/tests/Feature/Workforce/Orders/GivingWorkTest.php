<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Notification;
use App\Models\Task;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderAim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** Who gives what to whom, within which limits, and that the same given twice is one. */
final class GivingWorkTest extends TestCase
{
    use AtTheSameMoment;
    use RefreshDatabase;
    use WorkInAnOffice;

    #[Test]
    public function what_is_given_stands_on_the_one_board_with_everything_that_was_said(): void
    {
        $this->travelTo('2026-10-12 21:30:00');
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'read_figures']], 'limits' => ['seconds' => 600]]);
        $day = $this->giveWork($layla, [
            'detail' => 'From the books of this year', 'input' => ['question' => 'What was earned?', 'records' => []], 'sources' => [['type' => 'statement', 'id' => 4]], 'limits' => ['seconds' => 300],
            'priority' => 'high', 'dueOn' => '2026-10-20', 'risk' => 'routine', 'expectedOutcome' => 'A better price', 'lookOn' => '2026-11-20', 'reviewer' => Assignee::person($this->owner),
        ]);
        $this->assertSame([true, []], [$day->created, $day->problems]);
        $order = $this->now($day->order);

        $this->assertSame(['workforce.order', 'Look at the margin', 'From the books of this year', Task::OPEN, null, (int) $layla->id, (int) $this->ours->id, (int) $this->oursOffice->id, '2026-10-20'], [
            $order->task->kind, $order->task->title, $order->task->detail, $order->task->state, $order->task->assigned_to, (int) $order->task->assigned_deployment_id, (int) $order->task->legal_entity_id, (int) $order->task->workforce_office_id, $order->task->target_on->toDateString(),
        ]);
        $this->assertSame([(int) $order->id, $order->getMorphClass()], [(int) $order->task->subject_id, $order->task->subject_type]);
        $this->assertSame([Stage::Queued, 300, (int) $this->owner->id, (int) $this->owner->id, (int) $this->insider->id, (int) $layla->version_id], [$order->stage, $order->limits['seconds'], $order->responsible_user_id, $order->reviewer_user_id, $order->on_behalf_of, $order->version_id]);
        // The day ends where the company is, and not where the server stands.
        $this->assertSame([$order->due_zone, '2026-10-21 00:00'], [$order->due_zone, $order->due_at->setTimezone($order->due_zone)->format('Y-m-d H:i')]);
        $this->assertNotSame('UTC', $order->due_zone);
        $this->assertSame([['order.given:queued'], 1, [(int) $order->id]], [$this->told($order), $this->pastTheDoors(fn (): int => WorkforceOrderAim::query()->where('order_id', $order->id)->count()), $this->begun]);
        $trail = DB::table('audit_logs')->where('action', 'workforce.order.given')->sole();
        $this->assertSame([(int) $this->insider->id, (int) $this->ours->id], [(int) $trail->user_id, json_decode($trail->context, true)['legal_entity_id']]);
        // Neither the question nor the title is repeated where everybody of the trail reads.
        $this->assertStringNotContainsString('margin', (string) json_encode($trail));
    }

    #[Test]
    public function a_draft_that_cannot_stand_says_everything_that_is_wrong_and_leaves_nothing(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'read_figures']], 'limits' => ['seconds' => 600, 'cost' => 2, 'currency' => 'USD']]);
        $of = fn (array $as, mixed $to = null): array => $this->giveWork($to ?? $layla, $as)->problems;
        $sensitive = $this->employ($this->oursOffice, ['review' => ['moderate' => 'person']]);
        $onlyViews = $this->userWith([P::WORKFORCE_VIEW, P::LEGAL_VIEW, P::STRATEGY_VIEW], []);

        foreach ([
            ['title' => ' '], ['purpose' => ''], ['kind' => 'invented'], ['kind' => 'scheduled'], ['priority' => 'now'], ['risk' => 'none'], ['expects' => []], ['expects' => ['result' => 'A', 'colour' => 'red']], ['expects' => ['result' => 'A', 'form' => 'song']],
            ['input' => ['password' => 'x']], ['input' => ['question' => str_repeat('x', 30000)]], ['sources' => [['id' => 1]]], ['dueOn' => '2026-02-30'], ['dueOn' => '2001-01-01'], ['lookOn' => '2001-01-01'],
            ['limits' => ['seconds' => 601]], ['limits' => ['cost' => 3]], ['limits' => ['wishes' => 1]], ['limits' => ['seconds' => -1]], ['skill' => 'read_figures'], ['playbook' => 'x'], ['project' => 1], ['department' => 99],
            ['after' => [999]], ['needs' => ['nothing.known']], ['needs' => [P::FINANCE_VIEW]], ['responsible' => $this->stranger->id],
            ['reviewer' => Assignee::employee($layla)], ['reviewer' => Assignee::person($this->insider)], ['reviewer' => Assignee::person($onlyViews)], ['risk' => 'sensitive'],
        ] as $wrong) {
            $this->assertNotSame([], $of($wrong), (string) json_encode($wrong));
        }

        $this->assertSame(['name_a_person_to_review_it'], $of(['risk' => 'moderate'], $sensitive));
        $this->assertSame([], $of(['risk' => 'moderate', 'reviewer' => Assignee::person($this->owner)], $sensitive));
        $this->assertSame([1, 1], [DB::table('workforce_orders')->count(), DB::table('tasks')->where('kind', 'workforce.order')->count()]);
        $this->assertSame([1, 1], [DB::table('workforce_events')->where('type', 'order.given')->count(), DB::table('audit_logs')->where('action', 'like', 'workforce.order.%')->count()]);
    }

    #[Test]
    public function nobody_gives_work_to_somebody_who_is_not_at_work_here(): void
    {
        $this->openTheWork();
        $of = fn (mixed $to, array $as = []): array => $this->giveWork($to, $as)->problems;

        foreach ([WorkforceDeployment::DRAFT, WorkforceDeployment::APPROVED, WorkforceDeployment::SUSPENDED, WorkforceDeployment::RETIRED] as $state) {
            $this->assertContains('the_employee_is_not_at_work', $of($this->employ($this->oursOffice, state: $state)), $state);
        }

        $this->assertContains('the_employee_works_in_another_office', $of($this->employ($this->theirsOffice)));
        $this->assertContains('the_employee_works_in_another_office', $of($this->employ($this->groupOffice)));

        foreach ([$this->stranger, $this->adviser] as $person) {
            $this->assertContains('this_person_cannot_have_it', $of($person));
        }

        $this->assertContains('nobody_has_it', $of(null));
        // A person gives with the right to, in this very office.
        $reads = $this->letInto($this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW], array_map(static fn ($book): int => (int) $book->id, [$this->books['ours'], $this->books['gulf'], $this->books['riyadh'] ?? $this->books['ours']])), $this->ours);
        $this->assertSame(['not_yours_to_give'], app(OrderBoard::class)->give($this->draft($this->insider), ActingFor::person($reads, $this->oursOffice))->problems);
        $this->assertSame(['not_yours_to_give'], app(OrderBoard::class)->give($this->draft($this->insider), ActingFor::person($this->stranger, $this->oursOffice))->problems);
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->assertSame(['the_office_rests'], $this->board()->give($this->draft($this->insider), ActingFor::person($this->owner, $this->oursOffice->refresh()))->problems);
        $this->assertSame(0, DB::table('workforce_orders')->count());
    }

    #[Test]
    public function an_employee_gives_only_what_belongs_to_its_own_work_and_what_it_may(): void
    {
        $this->openTheWork();
        [$layla, $omar] = [$this->employ($this->oursOffice), $this->employ($this->oursOffice, [], ['name_en' => 'Omar', 'name_ar' => 'عمر'])];
        $order = $this->take($this->given($layla));
        $give = fn (OrderDraft $draft, WorkforceDeployment $by, ?WorkforceOrder $in): Given => $this->board()->give($draft, $this->as($by, $in));
        $part = $this->draft($omar, ['parent' => $order, 'kind' => 'delegated', 'title' => 'Bring the figures']);

        $this->assertSame(['an_employee_gives_within_its_own_work'], $give($this->draft($omar), $layla, $order)->problems);
        $this->assertSame(['an_employee_gives_within_its_own_work'], $give($part, $omar, null)->problems);
        $this->forbidden = 'hand_over';
        $this->assertSame(['not_by_itself'], $give($part, $layla, $order)->problems);
        $this->forbidden = null;
        $given = $give($part, $layla, $order)->order;
        $this->assertSame([(int) $layla->id, null, (int) $this->insider->id, 1, (int) $order->id], [$given->asked_by_deployment_id, $given->asked_by_user_id, $given->on_behalf_of, $given->depth, $given->parent_id]);
        // Back to whoever it came from, over one step and over two.
        $this->assertContains('handed_back_to_where_it_came_from', $give($this->draft($layla, ['parent' => $given]), $omar, $given)->problems);
        // A part that asks for more than the whole has.
        $this->assertNotSame([], $give($this->draft($omar, ['parent' => $order, 'title' => 'More', 'limits' => ['seconds' => 999999]]), $layla, $order)->problems);
        // Work of one's own that is split and kept hands nothing back.
        $this->assertSame([], $give($this->draft($layla, ['parent' => $order, 'title' => 'Read them first']), $layla, $order)->problems);
    }

    #[Test]
    public function depth_parts_and_open_work_have_a_ceiling(): void
    {
        $this->openTheWork();
        config(['premier.workforce.ceilings.depth' => 2, 'premier.workforce.ceilings.children' => 3, 'premier.workforce.orders.children_at_once' => 2, 'premier.workforce.orders.open' => 7]);
        $layla = $this->employ($this->oursOffice);
        $whole = $this->given($this->insider);
        $parts = array_map(fn (int $one): WorkforceOrder => $this->given($layla, ['parent' => $whole, 'title' => 'Part '.$one]), [1, 2, 3]);
        $this->assertSame(['queued', 'queued', 'waiting'], array_map(fn (WorkforceOrder $one): string => $this->now($one)->stage->value, $parts));
        $this->assertContains('too_many_parts', $this->giveWork($layla, ['parent' => $whole, 'title' => 'Part 4'])->problems);
        $deep = $this->given($this->owner, ['parent' => $parts[0], 'title' => 'Under a part']);
        $this->assertContains('too_many_steps_down', $this->giveWork($layla, ['parent' => $deep, 'title' => 'Too deep'])->problems);

        $this->take($parts[0]);
        $this->board()->cancel($deep, $this->as($this->insider), 'Not needed');
        $this->complete($parts[0]);
        $this->assertStands('queued', $parts[2]);

        foreach (range(1, 4) as $one) {
            $this->given($layla, ['title' => 'Other '.$one]);
        }
        $this->assertSame(['too_much_is_open'], $this->giveWork($layla, ['title' => 'One more'])->problems);
    }

    #[Test]
    public function the_same_given_twice_is_one_piece_of_work_and_says_so(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $first = $this->giveWork($layla);
        $again = $this->giveWork($layla);
        $this->assertSame([true, false, (int) $first->order->id], [$first->created, $again->created, (int) $again->order->id]);
        // Anything else that is said makes it another one.
        $this->assertTrue($this->giveWork($layla, ['title' => 'Look at the cost'])->created);
        $this->travel(61)->seconds();
        $this->assertTrue($this->giveWork($layla)->created);

        // Named by whoever gives it, it is the same whatever happened since.
        $named = $this->given($layla, ['title' => 'Named', 'key' => 'person:1:abc']);
        $this->board()->cancel($named, $this->as($this->insider), 'Not needed');
        $this->assertSame((int) $named->id, (int) $this->giveWork($layla, ['title' => 'Named', 'key' => 'person:1:abc'])->order->id);
        $this->assertTrue($this->giveWork($this->insider, ['key' => 'person:1:abc'], in: $this->twoBooksOffice)->created);
    }

    #[Test]
    public function an_alert_is_taken_up_again_only_on_new_evidence(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $alert = fn (string $evidence): Given => $this->giveWork($layla, ['kind' => 'event', 'cameFrom' => 'heard', 'cameFromId' => 5, 'about' => 'margin_low:2026', 'evidence' => $evidence]);
        $first = $alert('eleven percent');

        // Live, it belongs there whatever is new about it.
        $this->assertFalse($alert('eleven percent')->created);
        $this->assertSame((int) $first->order->id, (int) $alert('nine percent')->order->id);

        $this->take($first->order);
        $this->complete($first->order);
        $this->assertFalse($alert('eleven percent')->created);
        $second = $alert('nine percent');
        $this->assertTrue($second->created);
        $this->assertSame([2, 2], [DB::table('workforce_orders')->where('about', 'margin_low:2026')->count(), DB::table('tasks')->where('kind', 'workforce.order')->count()]);
        // The same alert in another office is another matter.
        $this->assertTrue($this->giveWork($this->insider, ['kind' => 'event', 'cameFrom' => 'heard', 'cameFromId' => 5, 'about' => 'margin_low:2026', 'evidence' => 'nine percent'], in: $this->twoBooksOffice)->created);
    }

    #[Test]
    public function the_same_from_two_at_the_same_moment_is_one(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $other = null;
        $this->meanwhile(function () use ($layla, &$other): void {
            $other = $this->giveWork($layla, ['key' => 'person:1:abc']);
        });
        $mine = $this->giveWork($layla, ['key' => 'person:1:abc']);

        $this->assertSame([[], [], (int) $other->order->id], [$other->problems, $mine->problems, (int) $mine->order->id]);
        $this->assertSame([1, 1, 1], [DB::table('workforce_orders')->count(), DB::table('tasks')->where('kind', 'workforce.order')->count(), DB::table('workforce_events')->where('type', 'order.given')->count()]);
    }

    #[Test]
    public function work_given_to_a_department_goes_to_whoever_leads_it(): void
    {
        $this->openTheWork();
        $layla = $this->employ($this->oursOffice);
        $of = fn (WorkforceOffice $office, ?int $lead): int => (int) $this->pastTheDoors(static fn () => WorkforceDepartment::query()->create(['office_id' => $office->id, 'key' => 'finance_'.($lead ?? 'x'), 'name_en' => 'Finance '.$lead, 'name_ar' => 'المالية '.$lead, 'lead_deployment_id' => $lead])->id);
        $finance = $of($this->oursOffice, (int) $layla->id);
        $order = $this->given(null, ['department' => $finance]);
        $this->assertSame([(int) $layla->id, $finance], [$order->deployment_id, $order->department_id]);
        $this->assertContains('the_department_has_nobody_to_give_it_to', $this->giveWork(null, ['department' => $of($this->oursOffice, null)])->problems);
        $this->assertContains('department_not_found', $this->giveWork($layla, ['department' => $of($this->theirsOffice, null)])->problems);
    }

    #[Test]
    public function a_person_is_told_of_work_somebody_else_gave_them_and_of_nothing_they_may_not_open(): void
    {
        $this->openTheWork();
        $of = static fn (int $user): array => Notification::query()->withoutGlobalScopes()->where('user_id', $user)->where('type', 'like', 'workforce_%')->orderBy('id')->pluck('title')->all();
        $this->given($this->owner);
        $this->given($this->insider, ['title' => 'My own']);
        $this->assertSame([['Work was given to you'], []], [$of((int) $this->owner->id), $of((int) $this->insider->id)]);

        $order = $this->take($this->given($layla = $this->employ($this->oursOffice), ['title' => 'Asked', 'responsible' => $this->owner->id]));
        $this->board()->move($order, Stage::NeedsAnswer, $this->as($layla, $order), 'which_brand', ['note' => 'Which brand?']);
        $this->assertSame('An answer of yours is needed', last($of((int) $this->owner->id)));
        $this->assertSame([], $of((int) $this->half->id));
    }
}
