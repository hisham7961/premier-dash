<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Rhythm;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Domain\Workforce\Rhythm\Heard;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Models\Permission;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;
use App\Models\WorkforceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProjectsInAnOffice;
use Tests\Support\RhythmOfAnOffice;
use Tests\TestCase;

/** An hour or an alert asks the Chief of Staff for a plan. What is routine begins, the rest waits for a yes, and one hour or one change is one project. */
final class ProjectsThatBeginByThemselvesTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;
    use RhythmOfAnOffice;

    /** Routine throughout, with a time of its own. */
    private const FINANCE = 'Monthly review of finance for last month';

    /** A lawyer looks at it: never begun by itself. */
    private const LAW = 'Check the health of compliance for last month';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheProjects();
        $this->isIn($this->ours, 'ZY');
        $this->travelTo(CarbonImmutable::parse('2027-07-13 09:00', 'Asia/Kuwait'));
    }

    /** @param  list<string>  $mayBegin */
    private function team(string $playbook, array $mayBegin = ['plan_work', 'hand_over'], array $but = []): WorkforceDeployment
    {
        $this->hire($this->rolesOf($playbook), but: $but + ['language' => 'en', 'level' => 4, 'may_begin' => $mayBegin]);

        return $this->pastTheDoors(function (): WorkforceDeployment {
            WorkforceDeployment::query()->whereKey(array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $this->team))->update(['level' => 4, 'responsible_user_id' => $this->insider->id]);

            return $this->team['chief_of_staff']->refresh();
        });
    }

    private function asksFor(string $request, array $as = []): WorkforceSchedule
    {
        return $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($request, $as): WorkforceSchedule {
            [$one, $problems] = app(ScheduleBook::class)->add($office, $this->team['chief_of_staff'], $as + ['names' => ['en' => 'Finance', 'ar' => 'المالية'], 'every' => 'day', 'at' => '08:00', 'input' => ['question' => $request]], $by, true);
            self::assertSame([], $problems);

            return $one;
        });
    }

    /** @return Collection<int, WorkforceProject> */
    private function projects(): Collection
    {
        return $this->pastTheDoors(static fn (): Collection => WorkforceProject::query()->orderBy('id')->get()->toBase());
    }

    private function itIs(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Kuwait'));
        $this->theClockLooks();
    }

    private function hear(string $key, ?int $incident = null): int
    {
        return app(Triggers::class)->heard(new Heard($this->pastTheDoors(fn () => WorkforceOffice::query()->with('members')->findOrFail($this->oursOffice->id)), 'alert_raised', $key, now()->toImmutable(), 'strategy_incident', $incident ?? 77, ['severity' => 'critical', 'guardian' => 'cash', 'critical' => true]));
    }

    #[Test]
    public function an_hour_that_is_due_becomes_one_project_that_begins_where_all_of_it_is_routine(): void
    {
        $this->team('month_of_finance');
        $one = $this->asksFor(self::FINANCE);

        $this->itIs('2027-07-14 08:00');
        $this->theClockLooks();
        $project = $this->projects()->sole();
        self::assertSame(['schedule', $one->id, WorkforceProject::RUNNING, $this->insider->id, 'policy'], [$project->came_from, $project->came_from_id, $project->state, $project->asked_by, $this->plan($project)->accepted_as]);
        self::assertSame(['given', $project->id, null], [($now = $this->again($one))->last_came_to, $now->last_project_id, $now->last_order_id]);

        // The next day the last one is not finished: no second stands beside it.
        $this->itIs('2027-07-15 08:00');
        self::assertCount(1, $this->projects());
        self::assertSame('still_open', $this->again($one)->last_came_to);

        // Each leads to the other.
        $page = $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/projects/{$project->id}")->assertOk();
        self::assertSame(['schedule', 'Finance', "/workforce/schedules/{$one->id}"], [$page->json('data.came_from.kind'), $page->json('data.came_from.names.en'), $page->json('data.came_from.to')]);
        $page = $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/schedules/{$one->id}")->assertOk();
        self::assertSame(['project', $project->id, "/workforce/projects/{$project->id}", null], [$page->json('data.does'), $page->json('data.last.project.id'), $page->json('data.last.project.to'), $page->json('data.last.order')]);
        self::assertSame($project->id, $page->json('data.before.0.project'));
    }

    #[Test]
    public function the_same_hour_told_again_after_its_project_is_over_makes_no_second_one(): void
    {
        $this->team('month_of_finance');
        $one = $this->asksFor(self::FINANCE);
        $this->itIs('2027-07-14 08:00');
        $project = $this->projects()->sole();
        self::assertSame([], $this->does('cancel', $project, why: 'Not today'));

        // As if the clock had been cut off before it wrote down that the hour was done.
        $this->pastTheDoors(function () use ($one): void {
            WorkforceSchedule::query()->whereKey($one->id)->update(['last_slot' => null, 'last_project_id' => null, 'next_at' => now()->utc()]);
            DB::table('work_turns')->where('about', 'schedule:'.$one->id)->delete();
        });
        $this->theClockLooks();
        self::assertCount(1, $this->projects());
        self::assertSame($project->id, $this->again($one)->last_project_id);
    }

    #[Test]
    public function what_is_not_routine_or_not_let_waits_for_a_yes_and_the_person_is_told(): void
    {
        $this->team('compliance_health');
        $this->asksFor(self::LAW);
        $this->itIs('2027-07-14 08:00');
        $project = $this->projects()->sole();
        self::assertSame([WorkforceProject::PROPOSED, WorkforcePlan::PROPOSED, null], [$project->state, $this->plan($project)->state, $project->whole_id]);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->whateverItNeeds()->count()));
        self::assertContains('A plan waits for your yes', $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS));
        self::assertSame([], $this->does('accept', $project, number: 1));
    }

    #[Test]
    public function a_chief_whose_terms_do_not_let_it_begin_plans_proposes_them(): void
    {
        $this->team('month_of_finance', []);
        $this->asksFor(self::FINANCE);
        $this->itIs('2027-07-14 08:00');
        self::assertSame(WorkforceProject::PROPOSED, $this->projects()->sole()->state);
    }

    #[Test]
    public function a_pause_of_the_schedule_keeps_the_hour_waiting_and_stops_every_part_of_its_project(): void
    {
        $chief = $this->team('month_of_finance');
        $one = $this->asksFor(self::FINANCE);
        $this->itIs('2027-07-14 08:00');
        $project = $this->projects()->sole();
        $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($one, $project): void {
            [$hold, $problems] = app(HoldDesk::class)->place($office, WorkforceHold::SCHEDULE, (int) $one->id, 'Not this week', $by);
            self::assertSame([], $problems);
            $all = WorkforceOrder::query()->whateverItNeeds()->where('project_id', $project->id)->with('deployment.version')->get();
            self::assertCount(6, $all);
            self::assertEqualsCanonicalizing($all->modelKeys(), app(HoldBook::class)->under($hold)->pluck('id')->all());

            foreach ($all as $part) {
                self::assertSame($hold->id, app(Holds::class)->on(ActingFor::employee($part->deployment, $by, $office, [], $part))?->id);
            }
        });

        $this->itIs('2027-07-15 08:00');
        self::assertSame('it_is_held', $this->again($one)->waits_why);
        self::assertSame($chief->id, $one->deployment_id);
    }

    #[Test]
    public function only_the_chief_of_staff_takes_a_request_and_only_one_that_asks_for_nothing_more(): void
    {
        $this->team('month_of_finance');
        $base = "/api/v1/workforce/offices/{$this->oursOffice->id}/schedules";
        $body = ['does' => 'project', 'every' => 'quarter', 'on_day' => 1, 'at' => '08:00'];
        $chief = $this->team['chief_of_staff']->id;
        $refused = fn (array $with): array => $this->callAs($this->insider, 'POST', $base, $with + $body)->assertUnprocessable()->json('problems');
        self::assertSame(['only_the_chief_of_staff'], $refused(['deployment' => $this->team['financial_analyst']->id, 'question' => self::FINANCE]));
        self::assertSame(['say_all_it_needs'], $refused(['deployment' => $chief, 'question' => 'Assess the launch of hair care']));
        self::assertSame(['a_project_is_asked_for_in_words'], $refused(['deployment' => $chief, 'question' => self::FINANCE, 'method' => 'sales_review']));
        $this->callAs($this->insider, 'POST', $base, ['deployment' => $chief] + $body)->assertUnprocessable()->assertJsonValidationErrors('question');

        $this->callAs($this->insider, 'POST', $base, ['deployment' => $chief, 'question' => 'Assess the launch of hair care in Saudi Arabia'] + $body)->assertCreated()
            ->assertJsonPath('data.does', 'project')->assertJsonPath('data.names.en', 'Assess the launch of hair care in Saudi Arabia');
        $whom = collect($this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/whom")->assertOk()->json('data'))->where('plans', true)->pluck('id')->all();
        self::assertSame(['d'.$chief], $whom);
    }

    #[Test]
    public function an_hour_gives_no_right_and_a_chief_who_is_none_any_more_plans_nothing(): void
    {
        $this->team('month_of_finance');
        $one = $this->asksFor(self::FINANCE);
        $this->pastTheDoors(fn () => $this->team['chief_of_staff']->employee->forceFill(['template_key' => 'cfo'])->save());
        $this->itIs('2027-07-14 08:00');
        self::assertSame(['refused', 'only_the_chief_of_staff'], [($now = $this->again($one))->last_came_to, $now->last_why]);
        self::assertCount(0, $this->projects());
    }

    #[Test]
    public function what_is_critical_becomes_one_plan_however_often_it_is_told(): void
    {
        $this->hire(['chief_of_staff'], but: ['language' => 'en', 'may_begin' => ['plan_work', 'hand_over'], 'triggers' => ['alert_raised']]);
        $this->hire(['sales_analyst', 'cash_flow_analyst', 'operations_analyst'], but: ['language' => 'en']);
        $this->pastTheDoors(fn () => WorkforceDeployment::query()->whereIn('id', array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $this->team))->update(['level' => 4, 'responsible_user_id' => $this->insider->id]));
        foreach (range(1, 5) as $_) {
            $this->hear('one');
        }
        $project = $this->projects()->sole();
        self::assertSame(['heard', 'What lies behind an alert', 'urgent', WorkforceProject::RUNNING], [$project->came_from, $project->title, $project->priority, $project->state]);
        self::assertEqualsCanonicalizing(['sales_review', 'operations_brief', 'cash_outlook'], array_column($this->plan($project)->content['steps'], 'method'));
        // Another alert while no part has begun is looked at by the same plan.
        $this->hear('two');
        self::assertCount(1, $this->projects());
        $heard = $this->pastTheDoors(static fn (): Collection => WorkforceHeard::query()->orderBy('id')->get()->toBase());
        self::assertSame([['given', [$project->id]], ['joined', [$project->id]]], $heard->map(static fn (WorkforceHeard $one): array => [$one->state, $one->projects])->all());

        // Once a part runs it knows nothing of what comes after it.
        $this->aWorkerComes();
        $this->hear('three');
        self::assertCount(2, $this->projects());
    }

    /** The Chief of Staff hears of alerts, with whoever else is named; the others can do what its plan asks for. @param  list<string>  $mayBegin  @param  list<string>  $besides */
    private function forAlerts(array $mayBegin = ['plan_work', 'hand_over'], array $besides = []): void
    {
        $this->hire(['chief_of_staff', ...$besides], but: ['language' => 'en', 'may_begin' => $mayBegin, 'triggers' => ['alert_raised']]);
        $this->hire(array_values(array_diff(['sales_analyst', 'cash_flow_analyst', 'operations_analyst'], $besides)), but: ['language' => 'en']);
        $this->pastTheDoors(fn () => WorkforceDeployment::query()->whereIn('id', array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $this->team))->update(['level' => 4, 'responsible_user_id' => $this->insider->id]));
    }

    private function theOwnerTakesOver(): void
    {
        DB::table('users')->where('id', $this->insider->id)->update(['is_active' => false]);
        $this->pastTheDoors(fn () => WorkforceDeployment::query()->update(['responsible_user_id' => $this->owner->id]));
    }

    /** @return list<array{0: string, 1: string|null, 2: int, 3: list<int>}> state, reason, pieces of work and projects, in the order they were heard */
    private function heardSoFar(): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforceHeard::query()->orderBy('id')->get()->map(static fn (WorkforceHeard $one): array => [$one->state, $one->why, count($one->orders), $one->projects])->all());
    }

    private function theChiefRests(): void
    {
        $this->inOffice($this->oursOffice, $this->owner, fn (WorkforceOffice $office, User $by) => self::assertSame([], app(HoldDesk::class)->place($office, 'employee', (int) $this->team['chief_of_staff']->id, 'Pause', $by)[1]));
    }

    private function theChiefGoesOn(): void
    {
        DB::table('workforce_holds')->update(['lifted_at' => now(), 'lifted_by' => $this->owner->id]);
        DB::table('workforce_deployments')->where('id', $this->team['chief_of_staff']->id)->update(['state' => 'active', 'suspended_from' => null]);
    }

    #[Test]
    public function an_alert_joins_only_a_plan_that_is_fresh_and_tells_its_person_again(): void
    {
        $this->forAlerts([]);
        $this->hear('one');
        $first = $this->projects()->sole();
        self::assertSame(WorkforceProject::PROPOSED, $first->state);
        self::assertCount(1, $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS));
        $this->travel(47)->hours();
        $this->hear('two');
        self::assertSame(['joined', null, 0, [$first->id]], $this->heardSoFar()[1]);
        self::assertCount(2, $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS));

        // Two days are over: what was planned then is no plan for what comes now.
        $this->travel(2)->hours();
        self::assertSame(1, $this->hear('three'));
        self::assertSame(['given', null, 0, [$this->projects()->last()->id]], $this->heardSoFar()[2]);
        self::assertCount(2, $this->projects());
        self::assertCount(3, $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS));
    }

    #[Test]
    public function an_alert_after_the_person_of_a_plan_has_gone_gets_a_plan_that_can_be_said_yes_to(): void
    {
        $this->forAlerts([]);
        $this->hear('one');
        $this->theOwnerTakesOver();
        self::assertSame(1, $this->hear('two'));
        $project = $this->projects()->last();
        self::assertSame([2, $this->owner->id, WorkforceProject::PROPOSED], [$this->projects()->count(), $project->asked_by, $project->state]);
        self::assertContains('A plan waits for your yes', $this->toldTo($this->owner, NotificationTypes::WORKFORCE_WAITS));
        self::assertSame([], $this->inOffice($this->oursOffice, $this->owner, fn (WorkforceOffice $office, User $by): array => app(ProjectDesk::class)->accept(WorkforceProject::query()->findOrFail($project->id), ActingFor::person($by, $office), 1)));
    }

    #[Test]
    public function a_schedule_that_asks_for_something_else_plans_it_beside_what_is_open(): void
    {
        $this->team('compliance_health');
        $one = $this->asksFor(self::LAW);
        $this->itIs('2027-07-14 08:00');
        $first = $this->projects()->sole();
        $this->itIs('2027-07-15 08:00');
        self::assertSame(['still_open', $first->id], [($now = $this->again($one))->last_came_to, $now->last_project_id]);

        $asks = fn (array $says) => $this->inOffice($this->oursOffice, $this->insider, function (WorkforceOffice $office, User $by) use ($one, $says): void {
            $now = WorkforceSchedule::query()->findOrFail($one->id);
            self::assertSame([], app(ScheduleBook::class)->change($now, $office, $says, $by, $now->lock_version));
        });
        // Another hour is not another question.
        $asks(['at' => '07:00']);
        $this->itIs('2027-07-18 07:00');
        self::assertSame('still_open', $this->again($one)->last_came_to);
        $asks(['input' => ['question' => 'Weekly review of sales for last month']]);
        $this->itIs('2027-07-19 07:00');
        self::assertSame(['given', 2, 'Weekly review of sales for last month'], [$this->again($one)->last_came_to, $this->projects()->count(), $this->projects()->last()->request]);
    }

    #[Test]
    public function a_schedule_somebody_else_took_over_plans_for_them(): void
    {
        $this->team('compliance_health');
        $one = $this->asksFor(self::LAW);
        $this->itIs('2027-07-14 08:00');
        $this->theOwnerTakesOver();
        $this->itIs('2027-07-15 08:00');
        self::assertSame(WorkforceSchedule::STOPPED, $this->again($one)->state);
        self::assertSame([], $this->inOffice($this->oursOffice, $this->owner, function (WorkforceOffice $office, User $by) use ($one): array {
            $now = WorkforceSchedule::query()->findOrFail($one->id);

            return app(ScheduleBook::class)->turnOn($now, $office, $by, $now->lock_version);
        }));
        $this->itIs('2027-07-18 08:00');
        self::assertSame(['given', 2, $this->owner->id], [$this->again($one)->last_came_to, $this->projects()->count(), $this->projects()->last()->asked_by]);
        self::assertContains('A plan waits for your yes', $this->toldTo($this->owner, NotificationTypes::WORKFORCE_WAITS));
    }

    #[Test]
    public function the_plan_of_an_alert_is_waited_for_while_the_chief_rests_though_another_has_begun(): void
    {
        $this->forAlerts(besides: ['sales_analyst']);
        $this->theChiefRests();
        self::assertSame(1, $this->hear('one'));
        app(Triggers::class)->goOver();
        app(Triggers::class)->goOver();
        self::assertSame([['given', 'the_employee_is_not_at_work', 1, []]], $this->heardSoFar());
        self::assertSame(['What was heard waits for a plan'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->all());

        $this->theChiefGoesOn();
        self::assertSame(1, app(Triggers::class)->goOver());
        self::assertSame(0, app(Triggers::class)->goOver());
        self::assertSame([['given', null, 1, [$this->projects()->sole()->id]]], $this->heardSoFar());
    }

    #[Test]
    public function an_alert_only_the_resting_chief_would_hear_waits_for_it(): void
    {
        $this->forAlerts();
        $this->theChiefRests();
        self::assertSame(0, $this->hear('one'));
        self::assertSame([['waiting', 'the_employee_is_not_at_work', 0, []]], $this->heardSoFar());
        self::assertSame(['What was heard waits for a plan'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->all());
        $this->theChiefGoesOn();
        self::assertSame(1, app(Triggers::class)->goOver());
        self::assertCount(1, $this->projects());
    }

    #[Test]
    public function an_alert_that_waited_until_it_was_old_is_told_again_as_one_no_plan_came_of(): void
    {
        $this->forAlerts();
        $this->theChiefRests();
        $this->hear('one');
        $this->travel(49)->hours();
        app(Triggers::class)->goOver();
        self::assertSame('nothing', $this->heardSoFar()[0][0]);
        self::assertEqualsCanonicalizing(['What was heard waits for a plan', 'No plan came of what was heard'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->all());
    }

    #[Test]
    public function an_alert_that_waited_for_the_chief_goes_on_waiting_for_its_plan_once_another_begins_with_it(): void
    {
        $this->forAlerts(besides: ['sales_analyst']);
        $this->theChiefRests();
        DB::table('workforce_deployments')->where('id', $this->team['sales_analyst']->id)->update(['state' => 'approved']);
        self::assertSame(0, $this->hear('one'));
        self::assertSame('waiting', $this->heardSoFar()[0][0]);
        DB::table('workforce_deployments')->where('id', $this->team['sales_analyst']->id)->update(['state' => 'active']);
        self::assertSame(1, app(Triggers::class)->goOver());
        self::assertSame([['given', 'the_employee_is_not_at_work', 1, []]], $this->heardSoFar());
        self::assertCount(1, $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->filter(static fn (string $title): bool => $title === 'What was heard waits for a plan'));
        $this->theChiefGoesOn();
        self::assertSame(1, app(Triggers::class)->goOver());
        self::assertCount(1, $this->projects());
    }

    #[Test]
    public function a_plan_that_could_not_be_made_in_time_is_not_made_any_more_and_that_is_told(): void
    {
        $this->forAlerts(besides: ['sales_analyst']);
        $this->theChiefRests();
        $this->hear('one');
        $this->travel(49)->hours();
        $this->theChiefGoesOn();
        app(Triggers::class)->goOver();
        app(Triggers::class)->goOver();
        self::assertSame([['given', 'it_was_no_news_any_more', 1, []]], $this->heardSoFar());
        self::assertCount(0, $this->projects());
        self::assertSame(1, $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->filter(static fn (string $title): bool => $title === 'No plan came of what was heard')->count());
    }

    #[Test]
    public function an_alert_waits_for_room_among_the_projects_and_its_person_knows(): void
    {
        config(['premier.workforce.projects.open' => 1]);
        $this->forAlerts();
        $stands = $this->askFor(self::FINANCE);
        self::assertSame(0, $this->hear('one'));
        app(Triggers::class)->goOver();
        self::assertSame([['waiting', 'too_many_open_projects', 0, []]], $this->heardSoFar());
        self::assertSame(['What was heard waits for a plan'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->all());

        self::assertSame([], $this->does('cancel', $stands, why: 'Make room'));
        self::assertSame(1, app(Triggers::class)->goOver());
        self::assertSame([['given', null, 0, [$this->projects()->last()->id]]], $this->heardSoFar());
    }

    #[Test]
    public function an_alert_nothing_can_come_of_is_told_to_whoever_answers_for_the_chief(): void
    {
        $this->forAlerts();
        // Its person is there and may no longer give work.
        $this->insider->permissionOverrides()->detach(Permission::query()->where('key', P::WORKFORCE_ASSIGN)->sole()->id);
        $this->hear('one');
        self::assertSame([['nothing', 'not_yours_to_give', 0, []]], $this->heardSoFar());
        self::assertSame(['No plan came of what was heard'], $this->toldTo($this->insider, NotificationTypes::WORKFORCE_WAITS)->all());
    }

    #[Test]
    public function an_installation_that_went_back_comes_forward_again_with_the_projects_of_its_hours(): void
    {
        $this->team('month_of_finance');
        $one = $this->asksFor(self::FINANCE);
        $this->itIs('2027-07-14 08:00');
        $project = $this->projects()->sole();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $step = require database_path('migrations/2027_07_18_090000_a_project_may_begin_by_an_hour_or_by_what_was_heard.php');
        $step->down();
        $step->up();
        $now = $this->projects()->sole();
        self::assertSame([$project->id, 'schedule', $one->id, "schedule:{$one->id}:of:{$project->id}"], [$now->id, $now->came_from, $now->came_from_id, $now->once_as]);
    }

    #[Test]
    public function the_way_back_names_the_alert_to_whoever_may_read_it_and_to_nobody_else(): void
    {
        $this->hire(['chief_of_staff', 'sales_analyst'], but: ['language' => 'en', 'triggers' => ['alert_raised']]);
        $this->pastTheDoors(fn () => WorkforceDeployment::query()->whereKey($this->team['chief_of_staff']->id)->update(['level' => 4, 'responsible_user_id' => $this->owner->id]));
        $incident = $this->incident();
        $this->hear('grave', $incident);
        $project = $this->projects()->sole();
        $address = "/api/v1/workforce/offices/{$this->oursOffice->id}/projects/{$project->id}";
        $this->callAs($this->owner, 'GET', $address)->assertOk()->assertJsonPath('data.came_from.kind', 'heard')->assertJsonPath('data.came_from.to', "/strategy/incidents/{$incident}?entity={$this->ours->id}");
        $told = $this->callAs($this->insider, 'GET', $address)->assertOk()->assertJsonPath('data.came_from.to', '/workforce/schedules?show=heard');
        self::assertStringNotContainsStringIgnoringCase('critical', json_encode($told->json('data')));
        $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/heard")->assertOk()->assertJsonPath('data.0.projects.0.id', $project->id)->assertJsonPath('data.0.is_critical', null);
    }

    private function incident(): int
    {
        return $this->pastTheDoors(function (): int {
            $its = ['legal_entity_id' => $this->ours->id];
            $words = ['en' => 'Invented', 'ar' => 'Invented'];
            $guardian = StrategyGuardian::query()->firstOrCreate($its + ['guardian' => 'cash'], ['cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14]);

            return (int) StrategyIncident::query()->create($its + [
                'guardian_id' => $guardian->id, 'guardian' => 'cash', 'cause' => 'sales_fall', 'key' => str_repeat('a', 64), 'severity' => 'critical', 'first_severity' => 'critical', 'urgency' => 'soon', 'direction' => 'down', 'needs' => [P::WORKFORCE_GOVERN],
                'titled' => $words, 'told' => $words, 'confidence' => ['level' => 'low', 'because' => []], 'detectors' => ['revenue_shift'], 'digest' => str_repeat('a', 64), 'on_day' => '2027-07-13', 'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(),
            ])->id;
        });
    }
}
