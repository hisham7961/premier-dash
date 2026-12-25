<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\FollowsUp;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\Results;
use App\Models\Approval;
use App\Models\StrategyDecision;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** A request becomes a plan, the plan becomes work on the one board, and the parts come back as one result that somebody decides on. */
final class ProjectsTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    private const FINANCE = 'Monthly review of finance for last month';

    public function test_a_plan_somebody_said_yes_to_is_carried_out_and_joined(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        self::assertSame([WorkforceProject::PROPOSED, WorkforcePlan::PROPOSED, null], [$project->state, $this->plan($project)->state, $project->whole_id]);

        self::assertSame([], $this->does('accept', $project, number: 1));
        $project = $this->fresh($project);
        self::assertSame([WorkforceProject::RUNNING, Stage::Waiting], [$project->state, $project->whole->stage]);
        // Handed out by the Chief of Staff, for whoever asked, each with its own part.
        $results = $this->part($project, 'results');
        self::assertSame([$project->whole_id, (int) $this->team['chief_of_staff']->id, $this->insider->id, (int) $this->team['financial_analyst']->id, $project->id], [$results->parent_id, $results->asked_by_deployment_id, $results->on_behalf_of, $results->deployment_id, $results->project_id]);
        self::assertSame(Stage::Waiting, $this->part($project, 'checks')->stage);

        $project = $this->workersCome($project);
        self::assertSame([WorkforceProject::COMPLETED, null], [$project->state, $project->why]);
        $joined = $this->results($project->whole)->last();
        self::assertSame((int) $joined->id, $project->result_id);
        self::assertCount(5, array_filter($joined->content['parts'], static fn (array $one): bool => $one['state'] === SkillResult::DONE));
    }

    public function test_a_step_nobody_has_is_named_as_missing_in_the_joined_result(): void
    {
        $this->openTheProjects();
        $this->hire(['chief_of_staff', 'financial_analyst', 'expense_controller']);
        $project = $this->workersCome($this->begun(self::FINANCE));

        self::assertSame(WorkforceProject::COMPLETED, $project->state);
        $unknown = $this->results($project->whole)->last()->content['unknown'];
        self::assertEqualsCanonicalizing(['cash', 'owed', 'checks'], array_column(array_filter($unknown, static fn (array $one): bool => $one['key'] === 'nobody_has_this_role'), 'part'));
    }

    public function test_a_step_that_fails_and_may_be_missing_keeps_nobody_waiting(): void
    {
        $this->openTheProjects(['expense_review' => SkillResult::without(SkillResult::FAILED, 'went_wrong')]);
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $this->breaks($this->part($project, 'expenses'));
        $project = $this->workersCome($project);

        self::assertSame(WorkforceProject::COMPLETED, $project->state);
        self::assertContains('expenses', array_column($this->results($project->whole)->last()->content['unknown'], 'part'));
        self::assertNotNull($this->steps($project)['expenses']->left_out);
    }

    public function test_a_step_it_needs_that_fails_holds_the_project_up_and_says_why(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $this->breaks($this->part($project, 'results'));
        app(FollowsUp::class)->follow($project->id);

        $project = $this->fresh($project);
        self::assertSame([WorkforceProject::STUCK, 'went_wrong'], [$project->state, $project->why]);

        // A person sees to it, and it goes on.
        $order = $this->part($project, 'results');
        self::assertSame([], $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by): array => app(OrderBoard::class)->goOn($order, ActingFor::person($by, $office))));
        self::assertSame(WorkforceProject::COMPLETED, $this->workersCome($project)->state);
    }

    public function test_a_step_whose_result_a_person_refuses_does_not_count_and_the_project_says_so(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $this->pastTheDoors(fn () => WorkforceOrder::query()->whereKey($this->part($project, 'cash')->id)->update(['risk' => 'sensitive', 'reviewer_user_id' => $this->insider->id]));

        for ($i = 0; $i < 8; $i++) {
            $this->aWorkerComes();
        }

        $made = $this->results($this->part($project, 'cash'))->last();
        self::assertSame(WorkforceDeliverable::IN_REVIEW, $made->state);
        self::assertSame([], $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office, User $by): array => app(Results::class)->settle((int) $made->id, WorkforceDeliverable::REFUSED, ActingFor::person($by, $office), 'These are not our accounts')));
        $project = $this->workersCome($project);

        self::assertSame(WorkforceProject::COMPLETED, $project->state);
        $joined = $this->results($project->whole)->last()->content;
        self::assertContains('cash', array_column($joined['unknown'], 'part'));
        self::assertNotNull($this->steps($project)['cash']->left_out);
    }

    public function test_a_person_goes_on_without_a_step(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $this->breaks($this->part($project, 'results'));
        app(FollowsUp::class)->follow($project->id);

        self::assertSame([], $this->does('without', $project, step: 'results', why: 'The books are not closed'));
        self::assertSame(['step_not_found'], $this->does('without', $project, step: 'nothing', why: 'Invented'));
        $project = $this->workersCome($project);

        self::assertSame(WorkforceProject::COMPLETED, $project->state);
        self::assertContainsEquals(['part' => 'results', 'key' => 'a_person_went_on_without_it'], $this->results($project->whole)->last()->content['unknown']);
    }

    public function test_a_step_that_waits_for_a_person_too_long_is_gone_without(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        $owed = $this->part($project, 'owed');
        $this->pastTheDoors(static function () use ($owed): void {
            WorkforceOrder::query()->whereKey($owed->id)->update(['stage' => Stage::Paused->value, 'stage_reason' => 'paused', 'stage_at' => now()]);
            $owed->refresh();
        });
        app(FollowsUp::class)->follow($project->id);
        self::assertNull($this->steps($project)['owed']->left_out);

        $this->travel(4)->days();
        app(FollowsUp::class)->look();
        self::assertSame(['nobody_saw_to_it_in_time', Stage::Cancelled], [$this->steps($project)['owed']->left_out, $this->part($project, 'owed')->stage]);
    }

    public function test_the_same_request_twice_is_one_project_until_it_is_over(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);

        self::assertSame($project->id, $this->askFor('  monthly REVIEW of finance  for last month')->id);
        self::assertNotSame($project->id, $this->askFor(self::FINANCE, by: $this->owner)->id);
        self::assertSame([], $this->does('cancel', $project, why: 'Not now'));
        self::assertSame(WorkforceProject::CANCELLED, $this->fresh($project)->state);
        self::assertNotSame($project->id, $this->askFor(self::FINANCE)->id);
    }

    public function test_calling_it_off_ends_all_its_work(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);

        self::assertSame([], $this->does('cancel', $project, why: 'Not now'));
        self::assertSame([Stage::Cancelled->value], $this->pastTheDoors(static fn (): array => WorkforceOrder::query()->where('project_id', $project->id)->pluck('stage')->map->value->unique()->values()->all()));
        self::assertSame(['project_is_over'], $this->does('cancel', $project, why: 'Again'));
    }

    public function test_a_changed_plan_wants_its_own_yes_and_keeps_what_is_done_and_still_fits(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->begun(self::FINANCE);
        [$results, $expenses] = [$this->part($project, 'results'), $this->part($project, 'expenses')];
        $this->aWorkerComes();

        self::assertSame(['nothing_changed'], $this->does('change', $project, known: [], because: null));
        self::assertSame([], $this->does('change', $project, known: ['without' => ['expenses']], because: 'Looked at already'));
        // What runs goes on by the version that was accepted.
        self::assertSame([WorkforceProject::RUNNING, 1, WorkforcePlan::PROPOSED], [$this->fresh($project)->state, $this->pastTheDoors(fn (): int => $this->fresh($project)->plan()->first()->number), $this->plan($project)->state]);
        self::assertSame(['plan_changed_since'], $this->does('accept', $project, number: 1));

        self::assertSame([], $this->does('accept', $project, number: 2));
        self::assertSame([$results->id, 1], [$this->part($project, 'results')->id, $this->steps($project)['results']->kept_from]);
        self::assertSame(Stage::Cancelled, $this->stageOf($expenses));

        $project = $this->workersCome($project);
        self::assertSame(WorkforceProject::COMPLETED, $project->state);
        // What a person took out of the plan is not missing in it.
        self::assertNotContains('expenses', array_column($this->results($project->whole)->last()->content['parts'], 'key'));
        self::assertCount(1, $this->results($results));
    }

    public function test_a_finished_project_that_is_asked_for_more_goes_on_in_the_same_work(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('pressure_on_cash'));
        $project = $this->workersCome($this->begun('We are short of cash', ['without' => ['stock']]));
        self::assertSame(WorkforceProject::TO_DECIDE, $project->state);

        self::assertSame([], $this->does('change', $project, known: ['without' => []], because: 'Look at the orders too'));
        self::assertSame([], $this->does('accept', $project, number: 2));
        $again = $this->workersCome($project);

        self::assertSame([WorkforceProject::TO_DECIDE, $project->whole_id], [$again->state, $again->whole_id]);
        self::assertNotSame($project->result_id, $again->result_id);
        self::assertSame(1, $this->steps($project)['cash']->kept_from);
    }

    public function test_a_person_decides_what_follows_becomes_work_and_the_outcome_is_asked_for_on_its_day(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('pressure_on_cash'));
        $project = $this->askFor('We are short of cash', about: ['look_on' => now()->addDays(10)->toDateString(), 'expected_outcome' => 'Cash for two months']);
        self::assertSame([], $this->does('accept', $project, number: 1));
        $project = $this->workersCome($project);

        self::assertSame([], $this->does('decide', $project, yes: true, note: 'Speak to the three', next: [['title' => 'Speak to the three largest', 'due_on' => now()->addDays(3)->toDateString()]]));
        self::assertSame(['nothing_to_decide'], $this->does('decide', $project, yes: false, note: null));
        $project = $this->fresh($project);
        self::assertSame([WorkforceProject::COMPLETED, 'accepted', $this->insider->id, 'order'], [$project->state, $project->verdict, $project->decided_by, $project->led_to[0]['kind']]);

        app(FollowsUp::class)->look();
        self::assertSame(0, $this->toldOf('look'));
        $this->travel(10)->days();
        app(FollowsUp::class)->look();
        app(FollowsUp::class)->look();
        self::assertSame(1, $this->toldOf('look'));
        self::assertSame([], $this->does('outcome', $project, outcome: 'partly', note: 'One of three paid'));
        self::assertSame('partly', $this->fresh($project)->outcome);
    }

    public function test_a_matter_of_strategy_is_decided_on_the_board_of_the_company_and_nowhere_else(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('investment'));
        $project = $this->workersCome($this->begun('Should we invest in a second warehouse?'));

        self::assertSame([WorkforceProject::TO_DECIDE, 'lies_strategy_decision', 'strategy_decision'], [$project->state, $project->why, $project->led_to[0]['kind']]);
        self::assertSame(['decided_on_the_board'], $this->does('decide', $project, yes: true, note: null));
        $decision = $this->pastTheDoors(static fn (): StrategyDecision => StrategyDecision::query()->withoutGlobalScopes()->findOrFail($project->led_to[0]['id']));
        self::assertSame(['investment', StrategyDecision::OPEN], [$decision->kind, $decision->state]);

        $this->pastTheDoors(static fn () => StrategyDecision::query()->withoutGlobalScopes()->whereKey($decision->id)->update(['state' => StrategyDecision::REJECTED]));
        app(FollowsUp::class)->look();
        self::assertSame([WorkforceProject::COMPLETED, 'refused'], [$this->fresh($project)->state, $this->fresh($project)->verdict]);
    }

    public function test_a_legal_matter_waits_at_the_gate_for_somebody_who_may_approve_it(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('compliance_health'));
        $project = $this->workersCome($this->begun('How is our compliance?', ['reviewer' => 'u'.$this->owner->id]));
        self::assertSame([WorkforceProject::TO_DECIDE, 'lies_approval'], [$project->state, $project->why]);
        self::assertSame(['decided_at_the_gate'], $this->does('decide', $project, yes: true, note: null));

        $asked = Approval::query()->withoutGlobalScopes()->findOrFail($project->led_to[0]['id']);
        // Whoever asked for it does not say yes to it.
        $problems = $this->answerAtTheGate($asked->id, $this->insider, '');
        self::assertNotSame([], $problems);
        $problems = $this->answerAtTheGate($asked->id, $this->owner, 'Seen');
        self::assertSame([], $problems);
        self::assertSame([WorkforceProject::COMPLETED, 'accepted', $this->owner->id], [$this->fresh($project)->state, $this->fresh($project)->verdict, $this->fresh($project)->decided_by]);
    }

    public function test_somebody_who_may_not_begin_a_plan_asks_for_the_yes_and_it_begins_with_it(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);
        [$asked, $problems] = $this->does('askForAYes', $project, number: 1, note: null);
        self::assertSame([], $problems);

        // Another version is another question.
        self::assertSame([], $this->does('change', $project, known: ['without' => ['owed']], because: null));
        self::assertSame(Approval::SUPERSEDED, Approval::query()->withoutGlobalScopes()->findOrFail($asked->id)->status);
        [$asked] = $this->does('askForAYes', $project, number: 2, note: null);

        $problems = $this->answerAtTheGate($asked->id, $this->owner, '');
        self::assertSame([], $problems);
        self::assertSame([WorkforceProject::RUNNING, 'approval', $this->insider->id], [$this->fresh($project)->state, $this->pastTheDoors(fn (): string => $this->plan($project)->accepted_as), $this->part($project, 'results')->on_behalf_of]);
    }

    public function test_a_no_ends_a_plan_that_was_not_begun(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor(self::FINANCE);

        self::assertSame([], $this->does('refuse', $project, number: 1, why: 'Too early'));
        self::assertSame([WorkforceProject::REFUSED, WorkforcePlan::REFUSED], [$this->fresh($project)->state, $this->plan($project)->state]);
        self::assertSame(['project_is_over'], $this->does('accept', $project, number: 1));
    }

    public function test_the_chief_of_staff_begins_by_itself_only_what_is_routine_and_when_it_may(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        self::assertSame(WorkforceProject::PROPOSED, $this->askFor(self::FINANCE, begins: true)->state, 'Its terms do not let it begin a plan.');

        $this->pastTheDoors(static fn () => WorkforceProject::query()->update(['dedupe_key' => null]));
        $this->hire(['chief_of_staff'], but: ['may_begin' => ['plan_work']]);
        $known = ['chief' => 'd'.$this->team['chief_of_staff']->id];
        $project = $this->askFor(self::FINANCE, $known, begins: true);
        self::assertSame([WorkforceProject::RUNNING, 'policy', null], [$project->state, $this->plan($project)->accepted_as, $this->plan($project)->accepted_by]);

        $this->hire(['compliance_monitor']);
        self::assertSame(WorkforceProject::PROPOSED, $this->askFor('How is our compliance?', $known + ['reviewer' => 'u'.$this->owner->id], begins: true)->state);
    }

    public function test_it_carries_out_nothing_more_than_whoever_asked_may(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $narrow = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, P::WORKFORCE_ASSIGN, P::WORKFORCE_USE_AI], [$this->books['ours']->id]);
        $draft = $this->planned(self::FINANCE, by: $narrow);

        self::assertFalse($draft->canBegin());
        self::assertSame(['not_permitted'], array_values(array_unique(array_column(array_filter($draft->missing, static fn (array $one): bool => $one['step'] !== 'whole'), 'why'))));
    }

    /** Its last attempt is over, as the runner says it. */
    private function breaks(WorkforceOrder $order): void
    {
        $this->pastTheDoors(static function () use ($order): void {
            $order = WorkforceOrder::query()->findOrFail($order->id);
            self::assertSame([], app(OrderBoard::class)->move($order, Stage::Running, Actor::platform()));
            self::assertSame([], app(OrderBoard::class)->move($order->refresh(), Stage::Failed, Actor::platform(), 'went_wrong'));
        });
    }

    private function toldOf(string $what): int
    {
        return DB::table('notifications')->where('dedupe_key', 'like', 'workforce_project:%:'.$what.':%')->count();
    }
}
