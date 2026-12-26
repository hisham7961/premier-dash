<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\CarryARun;
use App\Models\StrategyDecision;
use App\Models\StrategyRemedy;
use App\Models\Task;
use App\Models\WorkforceOrder;
use App\Providers\Strategy\BoardProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\Support\WorkforceWorld;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** A duty of the law, a decision of the board and what a guardian began, each given to an employee and carried out to its result. */
final class WorkOfTheOlderCentersTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;
    use WorkforceWorld;
    use WorkInAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-05 08:00:00');
        $this->openTheOffices([P::WORKFORCE_ASSIGN, P::LEGAL_VIEW, P::STRATEGY_PREPARE]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        $this->skillsDo(['sales' => self::found()]);
        Queue::fake([CarryARun::class]);
    }

    #[Test]
    public function the_work_of_a_duty_a_decision_and_a_guardian_is_shown_under_its_own_number_with_its_state_and_its_result(): void
    {
        $layla = $this->employ($this->oursOffice, ['skills' => [['key' => 'sales', 'version' => 1]], 'permissions' => []]);
        $duty = $this->dutyOf($this->ours);

        foreach ([
            'obligation' => [$this->legalTask(['kind' => Task::OBLIGATION_REVIEW, 'title' => 'Look the return through', 'subject_type' => $duty->getMorphClass(), 'subject_id' => $duty->id]), '/legal/'],
            'decision' => [$this->workOfADecision(), '/strategy/'],
            'guardian' => [$this->workAGuardianBegan(), '/strategy/'],
        ] as $of => [$task, $center]) {
            $before = DB::table('tasks')->count();
            $about = $task->only(['kind', 'title', 'subject_type', 'subject_id', 'legal_entity_id']);
            $order = $this->given($layla, ['task' => $task, 'title' => '', 'skill' => 'sales'], $this->owner);
            $this->assertSame([$before, (int) $task->id], [DB::table('tasks')->count(), (int) $order->task_id], $of);
            $this->shows($task, $order, $center, 'open', null);

            $this->aWorkerComes();
            $order = $this->pastTheDoors(static fn () => $order->refresh());
            $this->assertSame([Stage::Completed, null], [$order->stage, $order->stage_reason], $of);
            $made = $this->results($order)->sole();
            $this->shows($task->refresh(), $order, $center, 'done', '/workforce/results/'.$made->id);
            $this->assertSame([Task::DONE, (int) $layla->id, $about], [$task->state, (int) $task->completed_by_deployment_id, $task->only(array_keys($about))], $of);
        }
    }

    /** What the center says of it, and what is said beside it in the center it came from. */
    private function shows(Task $task, WorkforceOrder $order, string $center, string $state, ?string $result): void
    {
        $row = collect($this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/tasks".($result === null ? '' : '?state=settled'))->assertOk()->json('data'))->firstWhere('id', (int) $task->id);
        $link = $this->callAs($this->owner, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/orders/{$order->id}")->assertOk()->json('data.links.0');
        $behind = $this->callAs($this->owner, 'GET', '/api/v1/workforce/mine/work-behind?tasks[]='.$task->id)->assertOk()->json('data.0.work');
        $this->assertSame([$state, $task->title], [$row['state'], $row['title']]);
        $this->assertSame(['task', $task->title], [$link['kind'], $link['title']]);
        $this->assertStringStartsWith($center, $link['to']);
        $this->assertSame([(int) $order->id, $result], [$behind['id'], $behind['result']]);
    }

    private function workOfADecision(): Task
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function (): Task {
            $decision = StrategyDecision::query()->create(['legal_entity_id' => $this->ours->id, 'kind' => 'other', 'question' => 'Invented', 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->owner->id])->refresh();
            [$task, $problems] = app(StrategyTasks::class)->open($decision, BoardProvider::WORK, new TaskAsk('Tell the suppliers', null, null), $this->owner, null);
            $this->assertSame([], $problems);

            return Task::query()->withoutGlobalScopes()->findOrFail($task);
        });
    }

    private function workAGuardianBegan(): Task
    {
        $this->salesThatFall();
        $this->look();
        $way = $this->unattended($this->ours, fn (): StrategyRemedy => StrategyRemedy::query()->where('incident_id', $this->incident('sales_fall')->id)->where('way', 'call_who_buys_less')->firstOrFail());
        $task = $this->callAs($this->owner, 'POST', $this->guardAt("/remedies/{$way->id}/choose"), ['because' => 'They know us', 'holder_id' => $this->owner->id, 'due_on' => '2026-07-12'])->assertOk();
        $this->assertSame('underway', $task->json('data.state'));

        return Task::query()->withoutGlobalScopes()->findOrFail($this->unattended($this->ours, fn (): int => (int) $way->refresh()->task_id));
    }
}
