<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Bridges;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\RelatedParty;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Doing the work of the center, and giving it out, without a place in the compliance center. */
final class TasksOfTheCenterApiTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const KIND = 'strategy.fixture_action';

    private const OUTSIDE = 'strategy.fixture_outside';

    private const GIVES = Permissions::FINANCE_PLAN_CASH;

    private User $giver;

    private User $worker;

    private RelatedParty $record;

    private int $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->afterResolving(KindsOfWork::class, static function (KindsOfWork $kinds): void {
            $kinds->register(new KindOfWork(RelatedParty::class, self::KIND, 'An action', 'إجراء', Permissions::STRATEGY_VIEW, self::GIVES, severalAtOnce: true));
            $kinds->register(new KindOfWork(RelatedParty::class, self::OUTSIDE, 'A step outside', 'خطوة خارجية', Permissions::STRATEGY_VIEW, self::GIVES, closesOnEvidence: true));
        });
        $this->openTheStrategy();
        $this->giver = $this->holding('ours', [Permissions::STRATEGY_VIEW, self::GIVES]);
        $this->worker = $this->holding('ours', [Permissions::STRATEGY_VIEW]);
        $this->record = RelatedParty::query()->withoutLegalEntityScope()->forceCreate([
            'legal_entity_id' => $this->ours->id, 'name' => 'Example record', 'basis' => 'control', 'provenance' => 'observed',
            'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        [$task, $problems] = $this->readingAs($this->giver, fn (): array => app(StrategyTasks::class)->open($this->record, self::KIND, new TaskAsk('Do it'), $this->giver, $this->worker));
        $this->assertSame([], $problems);
        $this->task = (int) $task;
    }

    #[Test]
    public function whoever_does_the_work_reads_it_and_says_how_it_goes(): void
    {
        $this->actingAs($this->worker)->getJson($this->at('?whose=mine'))->assertOk()
            ->assertJsonPath('data.0.id', $this->task)->assertJsonPath('data.0.kind_label', 'An action')
            ->assertJsonPath('data.0.may_say_how_it_goes', true)->assertJsonPath('data.0.may_give', false);
        $this->tell($this->worker, ['state' => Task::BLOCKED])->assertStatus(422)->assertJsonPath('details.0.code', 'blocked_states_no_reason');
        $this->tell($this->worker, ['state' => Task::BLOCKED, 'reason' => 'Waiting for the bank.'])->assertOk()->assertJsonPath('data.blocked_reason', 'Waiting for the bank.');
        $before = DB::table('audit_logs')->count();
        $this->tell($this->worker, ['state' => Task::DONE, 'note' => 'It is done.'])->assertOk()->assertJsonPath('data.completion_note', 'It is done.');

        $this->assertGreaterThan($before, DB::table('audit_logs')->count());
        $this->actingAs($this->worker)->getJson($this->at())->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->worker)->getJson($this->at('?state=settled'))->assertOk()->assertJsonPath('data.0.state', Task::DONE);
        $this->tell($this->worker, ['state' => Task::OPEN])->assertStatus(422);
    }

    #[Test]
    public function what_is_done_outside_is_finished_only_by_saying_what_shows_it(): void
    {
        [$outside] = $this->readingAs($this->giver, fn (): array => app(StrategyTasks::class)->open($this->record, self::OUTSIDE, new TaskAsk('Sign it'), $this->giver, $this->worker));
        $told = collect($this->actingAs($this->worker)->getJson($this->at('?whose=mine'))->assertOk()->json('data'))->keyBy('id');
        $this->assertSame([true, false], [$told[$outside]['closes_on_evidence'], $told[$this->task]['closes_on_evidence']]);

        $this->tell($this->worker, ['state' => Task::DONE], $outside)->assertStatus(422)->assertJsonPath('details.0.code', 'this_kind_closes_on_evidence:'.self::OUTSIDE);
        $this->tell($this->worker, ['state' => Task::DONE, 'note' => 'Signed on 4 May, filed under the agreement.'], $outside)->assertOk()->assertJsonPath('data.state', Task::DONE);
        $this->tell($this->worker, ['state' => Task::DONE])->assertOk();
    }

    #[Test]
    public function calling_it_off_moving_its_day_and_handing_it_on_are_for_whoever_gives_it(): void
    {
        foreach ([['state' => Task::CANCELLED], ['target_on' => '2030-05-01']] as $said) {
            $this->tell($this->worker, $said)->assertStatus(422)->assertJsonPath('problems', ['only_whoever_gives_it_may']);
        }

        $other = $this->holding('ours', [Permissions::STRATEGY_VIEW]);
        $this->actingAs($this->worker)->putJson($this->at("/{$this->task}/holder"), ['assigned_to' => $other->id])->assertForbidden();
        $this->actingAs($this->worker)->getJson($this->at("/{$this->task}/people"))->assertForbidden();
        // Somebody who only sees the work does not say how it goes.
        $this->tell($other, ['state' => Task::DONE])->assertForbidden();

        $this->tell($this->giver, ['target_on' => '2030-05-01'])->assertOk()->assertJsonPath('data.target_on', '2030-05-01');
        $this->assertContains((int) $other->id, $this->actingAs($this->giver)->getJson($this->at("/{$this->task}/people"))->assertOk()->json('data.*.id'));
        $this->actingAs($this->giver)->putJson($this->at("/{$this->task}/holder"), ['assigned_to' => $other->id])->assertOk()->assertJsonPath('data.assigned_to', (int) $other->id);
    }

    #[Test]
    public function whoever_hands_it_on_from_the_list_of_everybodys_work_is_offered_the_same_people(): void
    {
        $other = $this->holding('ours', [Permissions::STRATEGY_VIEW]);
        // Who reads the law of the company has no business in its strategy.
        $lawyer = $this->holding('ours', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $one = collect($this->actingAs($this->owner)->getJson('/api/v1/legal/inbox/everybody?entity='.$this->ours->id)->assertOk()->json('data'))->firstWhere('hand_on.id', $this->task);
        $this->assertSame([self::KIND, (int) $this->ours->id, (int) $this->worker->id], [$one['hand_on']['kind'], $one['hand_on']['entity'], $one['hand_on']['holder']]);

        $people = '/api/v1/legal/tasks/people?'.http_build_query(['kind' => self::KIND, 'task' => $this->task, 'entity' => $this->ours->id]);
        $offered = $this->actingAs($this->owner)->getJson($people)->assertOk()->json('data.*.id');
        $this->assertEqualsCanonicalizing($this->getJson($this->at("/{$this->task}/people"))->assertOk()->json('data.*.id'), $offered);
        $this->assertSame([true, false], [in_array((int) $other->id, $offered, true), in_array((int) $lawyer->id, $offered, true)]);
        // The list costs what handing that work on costs, whatever else somebody may give out.
        $this->actingAs($lawyer)->getJson($people)->assertNotFound();
        $this->actingAs($lawyer)->getJson('/api/v1/legal/tasks/people?'.http_build_query(['kind' => self::KIND, 'entity' => $this->ours->id]))->assertForbidden();

        $this->actingAs($this->owner)->postJson("/api/v1/legal/tasks/{$this->task}/assignment", ['assigned_to' => $other->id])->assertOk();
        $this->assertSame((int) $other->id, (int) Task::query()->withoutGlobalScopes()->findOrFail($this->task)->assigned_to);
    }

    #[Test]
    public function a_person_who_cannot_hold_it_and_one_who_is_not_there_are_refused_in_the_same_words(): void
    {
        $outside = $this->holding('theirs', [Permissions::STRATEGY_VIEW]);

        foreach ([(int) $outside->id, 999999] as $nobody) {
            $this->actingAs($this->giver)->putJson($this->at("/{$this->task}/holder"), ['assigned_to' => $nobody])
                ->assertStatus(422)->assertJsonPath('problems', ['this_person_cannot_hold_it']);
        }
    }

    #[Test]
    public function the_number_of_somebody_elses_task_is_no_number_before_anything_else_is_said(): void
    {
        $foreign = $this->holding('theirs', [Permissions::STRATEGY_VIEW, self::GIVES]);
        $throughTheirs = '/api/v1/strategy/companies/'.$this->theirs->id.'/tasks/'.$this->task;

        // Through one's own company, and through the company the task belongs to.
        foreach ([$throughTheirs, $this->at("/{$this->task}")] as $address) {
            $this->actingAs($foreign)->patchJson($address, ['state' => 'nonsense'])->assertNotFound();
            $this->actingAs($foreign)->putJson($address.'/holder', [])->assertNotFound();
            $this->actingAs($foreign)->getJson($address.'/people')->assertNotFound();
        }

        $this->actingAs($foreign)->getJson($this->at())->assertNotFound();
        $this->assertSame(Task::OPEN, Task::query()->withoutGlobalScopes()->findOrFail($this->task)->state);
    }

    #[Test]
    public function a_change_of_a_task_is_made_whole_and_written_down_or_not_at_all(): void
    {
        $before = DB::table('audit_logs')->count();
        // Blocked without a reason is refused, and the day that came with it is not moved either.
        $this->tell($this->giver, ['state' => Task::BLOCKED, 'target_on' => '2030-05-01'])->assertStatus(422)->assertJsonPath('details.0.code', 'blocked_states_no_reason');
        $this->assertSame([Task::OPEN, null], array_values(Task::query()->withoutGlobalScopes()->findOrFail($this->task)->only(['state', 'target_on'])));
        $this->assertSame($before, DB::table('audit_logs')->count());

        $this->tell($this->giver, ['state' => Task::DONE, 'target_on' => '2030-05-01'])->assertOk()
            ->assertJsonPath('data.state', Task::DONE)->assertJsonPath('data.target_on', '2030-05-01');
        $this->assertSame($before + 1, DB::table('audit_logs')->count());
    }

    #[Test]
    public function whoever_held_a_task_until_a_moment_ago_no_longer_says_how_it_goes(): void
    {
        $other = $this->holding('ours', [Permissions::STRATEGY_VIEW]);
        $isHandedOn = false;
        // Handed on after it was looked up and before the change is made.
        Task::retrieved(function (Task $task) use (&$isHandedOn, $other): void {
            if (! $isHandedOn) {
                $isHandedOn = true;
                DB::table('tasks')->where('id', $task->id)->update(['assigned_to' => $other->id]);
            }
        });

        $this->tell($this->worker, ['state' => Task::DONE])->assertForbidden();
        $this->assertTrue($isHandedOn);
        $this->assertSame([Task::OPEN, null], array_values(Task::query()->withoutGlobalScopes()->findOrFail($this->task)->only(['state', 'completed_by'])));
        $this->tell($other, ['state' => Task::DONE])->assertOk();
    }

    #[Test]
    public function a_task_in_the_name_of_a_closed_account_is_listed_as_nobodys_and_says_so(): void
    {
        $this->actingAs($this->giver)->getJson($this->at('?whose=nobody'))->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->giver)->getJson($this->at())->assertJsonPath('data.0.holder_can_do_it', true);
        $this->worker->forceFill(['is_active' => false])->save();

        foreach (['', '?whose=nobody'] as $asked) {
            $this->actingAs($this->giver)->getJson($this->at($asked))->assertOk()
                ->assertJsonPath('data.0.id', $this->task)->assertJsonPath('data.0.assignee_name', $this->worker->name)->assertJsonPath('data.0.holder_can_do_it', false);
        }

        $this->tell($this->giver, ['state' => Task::CANCELLED])->assertOk()->assertJsonPath('data.holder_can_do_it', null);
        $this->actingAs($this->giver)->getJson($this->at('?whose=nobody&state=settled'))->assertOk()->assertJsonPath('data', []);
    }

    /** @param  list<string>  $permissions */
    private function holding(string $books, array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->books[$books]->id]);
    }

    /** @param  array<string, mixed>  $said */
    private function tell(User $by, array $said, ?int $task = null): TestResponse
    {
        return $this->actingAs($by)->patchJson($this->at('/'.($task ?? $this->task)), $said);
    }

    private function at(string $path = ''): string
    {
        return '/api/v1/strategy/companies/'.$this->ours->id.'/tasks'.$path;
    }
}
