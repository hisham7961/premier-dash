<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\StandingTasks;
use App\Domain\Legal\Work\WorkHolder;
use App\Jobs\OpenStandingTask;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalStandingTask;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/** Work that comes round again: one task a turn, and only while whoever set it still may. */
final class StandingTaskTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private User $manager;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();

        // A Sunday. Nine in the morning in Dubai is five in the morning in London.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 05:00:00', 'UTC'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $place = Jurisdiction::query()->create([
            'level' => 'country', 'code' => 'AE', 'country_code' => 'AE', 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات', 'timezone' => 'Asia/Dubai',
        ]);
        $this->entity = $this->legalEntity($this->company, ['jurisdiction_id' => $place->id]);
        $this->manager = $this->person([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->holder = $this->person();
    }

    /**
     * Somebody with the company, and so with the entity whose books are that company's.
     *
     * @param  list<string>  $and
     */
    private function person(array $and = []): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, ...$and], [$this->company->id]);
    }

    /** @param  array<string, mixed>  $but */
    private function set(array $but = []): int
    {
        return (int) $this->actingAs($this->manager)->postJson('/api/v1/legal/standing-tasks', [
            'entity_id' => $this->entity->id, 'title' => 'Reconcile the tax account', 'cadence' => 'weekly', 'weekday' => 0, 'hour' => 8,
            'days_to_do_it' => 3, 'assigned_to' => $this->holder->id, 'company_id' => $this->company->id, ...$but,
        ])->assertCreated()->json('data.id');
    }

    private function row(int $id): LegalStandingTask
    {
        return LegalStandingTask::query()->withoutLegalEntityScope()->findOrFail($id);
    }

    /** A schedule and a queue both run as nobody. */
    private function anHourPasses(): void
    {
        $this->app['auth']->forgetGuards();
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);
        $this->artisan('premier:open-standing-tasks')->assertSuccessful();
    }

    #[Test]
    public function a_turn_opens_one_task_for_whoever_is_named_and_the_same_turn_never_opens_a_second(): void
    {
        $id = $this->set();
        $this->anHourPasses();
        $this->anHourPasses();

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame(['Reconcile the tax account', (int) $this->holder->id, (int) $this->manager->id, '2026-12-23'], [
            $task->title, (int) $task->assigned_to, (int) $task->assigned_by, $task->target_on->toDateString(),
        ]);
        self::assertSame([(int) $this->entity->id, (int) $this->company->id], [(int) $task->legal_entity_id, (int) $task->company_id]);
        self::assertSame([LegalStandingTask::OPENED, '2026-W51', (int) $task->id], [
            $this->row($id)->last_outcome, $this->row($id)->last_slot, (int) $this->row($id)->last_task_id,
        ]);

        // The week after, the last one is not finished. A second one would be the same work twice.
        $this->travel(7)->days();
        $this->anHourPasses();
        self::assertSame(LegalStandingTask::STILL_OPEN, $this->row($id)->last_outcome);
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count());

        Task::query()->withoutGlobalScopes()->update(['state' => 'done', 'completed_at' => now(), 'completed_by' => $this->holder->id]);
        $this->travel(7)->days();
        $this->anHourPasses();
        self::assertSame(2, Task::query()->withoutGlobalScopes()->count());

        $runs = LegalMonitoringRun::query()->withoutLegalEntityScope()->where('subject', LegalMonitoringRun::STANDING_TASK)->orderBy('id')->get();
        self::assertSame([$id.':2026-W51', $id.':2026-W52', $id.':2026-W53'], $runs->pluck('slot')->all());
        self::assertSame([1, 0, 1], $runs->pluck('found')->all());
    }

    #[Test]
    public function of_two_runs_started_together_one_takes_the_turn_and_the_other_changes_nothing(): void
    {
        $id = $this->set();

        app(LegalEntityContext::class)->runUnscoped(function () use ($id): void {
            $now = CarbonImmutable::now();
            // Both read the row before either wrote to it.
            [$one, $two] = [$this->row($id), $this->row($id)];
            $touched = 0;
            DB::listen(function ($query) use (&$touched): void {
                $touched += str_starts_with($query->sql, 'update "legal_standing_tasks"') ? 1 : 0;
            });

            self::assertSame('2026-W51', app(StandingTasks::class)->claim($one, $this->entity, $now));
            self::assertNull(app(StandingTasks::class)->claim($two, $this->entity, $now));
            self::assertSame(2, $touched, 'both asked the database, and it answered one of them');
        });
    }

    #[Test]
    public function its_hour_is_the_hour_where_the_entity_is(): void
    {
        $this->set(['hour' => 10]);
        $this->anHourPasses();
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count(), 'it is nine in Dubai');

        $this->travel(1)->hours();
        $this->anHourPasses();
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function a_turn_whose_owner_may_no_longer_give_out_work_is_put_on_record_as_refused(): void
    {
        $withdrawn = [
            'the owner lost the permission' => [fn () => $this->manager->permissionOverrides()->detach(), StandingTasks::OWNER_MAY_NOT],
            'the owner lost the company' => [fn () => $this->manager->companies()->detach(), StandingTasks::OWNER_MAY_NOT],
            'whoever gets it lost the company' => [fn () => $this->holder->companies()->detach(), WorkHolder::NOT_THIS_ENTITY],
            // Both keep the entity in their own right, and the work was for a company that is no longer its.
            'the company was unlinked' => [function (): void {
                foreach ([$this->manager, $this->holder] as $person) {
                    UserLegalEntityAccess::query()->create(['user_id' => $person->id, 'legal_entity_id' => $this->entity->id]);
                }

                DB::table('legal_entity_companies')->update(['link_state' => 'rejected']);
            }, StandingTasks::NAMES_ANOTHER_COMPANY],
            // Winding one up takes a recorded act, which is another suite's subject.
            'the entity was wound up' => [function (): void {
                DB::statement('alter table legal_entities disable trigger user');
                DB::table('legal_entities')->where('id', $this->entity->id)->update(['status' => 'dissolved', 'dissolution_date' => '2026-12-01']);
                DB::statement('alter table legal_entities enable trigger user');
            }, StandingTasks::ENTITY_IS_GONE],
        ];

        foreach ($withdrawn as $what => [$take, $why]) {
            DB::beginTransaction();
            $id = $this->set();
            $take();
            $this->anHourPasses();

            self::assertSame([LegalStandingTask::REFUSED, $why], [$this->row($id)->last_outcome, $this->row($id)->last_why], $what);
            self::assertSame(0, Task::query()->withoutGlobalScopes()->count(), $what);
            $run = LegalMonitoringRun::query()->withoutLegalEntityScope()->sole();
            self::assertSame([LegalMonitoringRun::REFUSED, $why], [$run->state, $run->why], $what);
            DB::rollBack();
        }
    }

    #[Test]
    public function a_turn_that_was_cut_off_says_so_and_is_not_taken_for_one_that_was_done(): void
    {
        $id = $this->set();

        app(LegalEntityContext::class)->runUnscoped(function () use ($id): void {
            $slot = app(StandingTasks::class)->claim($this->row($id), $this->entity, CarbonImmutable::now());
            LegalMonitoringRun::query()->create([
                'legal_entity_id' => $this->entity->id, 'subject' => LegalMonitoringRun::STANDING_TASK, 'slot' => $id.':'.$slot,
                'cause' => LegalMonitoringRun::BY_SCHEDULE, 'state' => LegalMonitoringRun::RUNNING, 'started_at' => now(),
            ]);
        });

        (new OpenStandingTask($id, (int) $this->entity->id, now()->toIso8601String()))->failed(new RuntimeException('killed'));

        self::assertSame(LegalStandingTask::FAILED, $this->row($id)->last_outcome);
        self::assertSame(LegalMonitoringRun::FAILED, LegalMonitoringRun::query()->withoutLegalEntityScope()->sole()->state);
    }

    #[Test]
    public function it_is_set_changed_and_stopped_only_by_whoever_may_give_out_work(): void
    {
        $id = $this->set();
        $list = $this->actingAs($this->holder)->getJson('/api/v1/legal/standing-tasks')->assertOk()->json('data');
        self::assertSame([$id, '2026-12-20', 'weekly', 'Asia/Dubai'], [$list[0]['id'], $list[0]['next_on'], $list[0]['cadence']['code'], $list[0]['zone']]);

        foreach ([['post', ''], ['put', "/{$id}"], ['delete', "/{$id}"]] as [$verb, $at]) {
            $this->actingAs($this->holder)->json($verb, '/api/v1/legal/standing-tasks'.$at, [])->assertForbidden();
        }

        $whole = ['title' => 'Reconcile the tax account', 'cadence' => 'quarterly', 'day_of_month' => 5, 'month' => 2, 'assigned_to' => $this->holder->id, 'enabled' => false];
        $this->actingAs($this->manager)->putJson('/api/v1/legal/standing-tasks/'.$id, $whole)->assertOk()->assertJsonPath('data.weekday', null)->assertJsonPath('data.next_on', null);
        $this->actingAs($this->manager)->putJson('/api/v1/legal/standing-tasks/'.$id, [...$whole, 'enabled' => true])->assertOk()->assertJsonPath('data.next_on', '2027-02-05');
        $this->actingAs($this->manager)->putJson('/api/v1/legal/standing-tasks/'.$id, [...$whole, 'month' => 7])->assertUnprocessable();
        $this->actingAs($this->manager)->putJson('/api/v1/legal/standing-tasks/'.$id, [...$whole, 'cadence' => 'weekly', 'weekday' => null])->assertUnprocessable();

        $stranger = $this->userWith([Permissions::LEGAL_VIEW], [$this->other->id]);
        $this->actingAs($this->manager)->putJson('/api/v1/legal/standing-tasks/'.$id, [...$whole, 'assigned_to' => $stranger->id])
            ->assertUnprocessable()->assertJsonPath('refusals.0.code', WorkHolder::NOT_THIS_ENTITY);
        self::assertSame([(int) $this->manager->id, (int) $this->holder->id], collect($this->actingAs($this->manager)
            ->getJson('/api/v1/legal/tasks/people?kind=general&entity='.$this->entity->id)->assertOk()->json('data'))->pluck('id')->sort()->values()->all());

        $this->actingAs($this->manager)->deleteJson('/api/v1/legal/standing-tasks/'.$id)->assertOk();
        self::assertSame(['legal.standing_task_set', 'legal.standing_task_changed', 'legal.standing_task_changed', 'legal.standing_task_removed'],
            AuditLog::query()->where('action', 'like', 'legal.standing_task%')->orderBy('id')->pluck('action')->all());
    }

    #[Test]
    public function somebody_elses_instructions_are_neither_listed_nor_changed(): void
    {
        $id = $this->set();
        $outsider = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->other->id]);

        self::assertSame([], $this->actingAs($outsider)->getJson('/api/v1/legal/standing-tasks')->assertOk()->json('data'));
        $this->actingAs($outsider)->deleteJson('/api/v1/legal/standing-tasks/'.$id)->assertNotFound();
        $this->actingAs($outsider)->postJson('/api/v1/legal/standing-tasks', [
            'entity_id' => $this->entity->id, 'title' => 'Mine now', 'cadence' => 'daily', 'assigned_to' => $outsider->id,
        ])->assertNotFound();
        self::assertSame(1, LegalStandingTask::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function the_command_only_queues_what_is_due(): void
    {
        Queue::fake();
        $due = $this->set();
        $this->set(['weekday' => 3]);
        $this->set(['enabled' => false]);
        $this->anHourPasses();

        Queue::assertPushed(OpenStandingTask::class, 1);
        Queue::assertPushed(OpenStandingTask::class, fn (OpenStandingTask $job): bool => $job->standingTaskId === $due && $job->legalEntityId === (int) $this->entity->id);
    }
}
