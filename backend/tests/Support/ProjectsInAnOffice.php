<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Plans\FollowsUp;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use App\Domain\Workforce\Work\Results;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\FollowAProject;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;
use Illuminate\Support\Facades\Queue;

/** Offices with whole teams, whose skills answer as a test tells them to, and the projects they carry out. */
trait ProjectsInAnOffice
{
    use InventedWork;
    use WorkforceWorld;

    /** @var array<string, WorkforceDeployment> by the key of the template */
    private array $team = [];

    /** @param  array<string, SkillResult|\Closure>  $do  what single skills do otherwise */
    private function openTheProjects(array $do = []): void
    {
        $this->openTheOffices([P::WORKFORCE_ASSIGN, P::WORKFORCE_REVIEW, P::WORKFORCE_STOP, P::WORKFORCE_PLAN, P::WORKFORCE_USE_AI, P::WORKFORCE_SCHEDULE, P::DASHBOARD_VIEW, P::LEGAL_VIEW, P::REPORTS_VIEW]);
        $skills = array_values(array_unique(array_merge(...array_values(array_map(static fn ($one): array => array_map(static fn ($step): string => $step->skill, $one->steps), Methods::all())))));
        $this->skillsDo($do + array_fill_keys($skills, self::found()));
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class, FollowAProject::class]);
    }

    /**
     * Puts one employee to work for each role, by the terms its template proposes.
     *
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $but  terms that differ, for every one
     */
    private function hire(array $roles, ?WorkforceOffice $office = null, array $but = []): void
    {
        foreach ($roles as $role) {
            $terms = $but + TemplateCatalogue::get($role)->terms();
            $terms['skills'] = array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => 1], $terms['skills']);
            $terms['permissions'] = [...$terms['permissions'], P::DASHBOARD_VIEW];
            $this->team[$role] = $this->employ($office ?? $this->oursOffice, $terms, ['template_key' => $role, 'template_version' => 1, 'name_en' => $role]);
        }
    }

    /** @return list<string> the roles of a playbook, whoever joins the parts first */
    private function rolesOf(string $playbook): array
    {
        return array_values(array_unique(['chief_of_staff', ...array_map(static fn (PlanStep $one): string => $one->role, app(Playbooks::class)->get($playbook)->steps)]));
    }

    /** @param  array<string, mixed>  $known */
    private function planned(string $request, array $known = [], ?User $by = null, ?WorkforceOffice $in = null): PlanDraft
    {
        return $this->inOffice($in ?? $this->oursOffice, $by ?? $this->insider, static fn (WorkforceOffice $office, User $user): PlanDraft => app(Planner::class)->for($request, ActingFor::person($user, $office), $known));
    }

    /**
     * @param  array<string, mixed>  $known
     * @param  array<string, mixed>  $about
     */
    private function askFor(string $request, array $known = [], array $about = [], bool $begins = false, ?User $by = null): WorkforceProject
    {
        [$project, $problems] = $this->inOffice($this->oursOffice, $by ?? $this->insider, static fn (WorkforceOffice $office, User $user): array => app(ProjectDesk::class)->open($request, ActingFor::person($user, $office), $known, $about, $begins));
        self::assertSame([], $problems);

        return $project;
    }

    /** @return list<string> what the desk said to one act of a person */
    private function does(string $act, WorkforceProject $project, mixed ...$with): array
    {
        $by = $with['by'] ?? $this->insider;
        unset($with['by']);

        return $this->inOffice($this->oursOffice, $by, static fn (WorkforceOffice $office, User $user): array => app(ProjectDesk::class)->{$act}($project, ActingFor::person($user, $office), ...$with));
    }

    private function begun(string $request, array $known = [], array $about = []): WorkforceProject
    {
        $project = $this->askFor($request, $known, $about);
        self::assertSame([], $this->does('accept', $project, number: $this->plan($project)->number));

        return $this->fresh($project);
    }

    private function fresh(WorkforceProject $project): WorkforceProject
    {
        return $this->pastTheDoors(static fn (): WorkforceProject => WorkforceProject::query()->with('whole')->findOrFail($project->id));
    }

    private function plan(WorkforceProject $project): WorkforcePlan
    {
        return $this->pastTheDoors(static fn (): WorkforcePlan => WorkforcePlan::query()->where('project_id', $project->id)->latest('number')->firstOrFail());
    }

    /** @return array<string, WorkforcePlanStep> the steps of the version that is carried out, by key */
    private function steps(WorkforceProject $project): array
    {
        return $this->pastTheDoors(static fn (): array => WorkforcePlanStep::query()->with('order')->where('plan_id', WorkforceProject::query()->findOrFail($project->id)->plan_id)->orderBy('id')->get()->keyBy('key')->all());
    }

    private function part(WorkforceProject $project, string $step): ?WorkforceOrder
    {
        return $this->steps($project)[$step]->order;
    }

    /** Workers come until nothing waits for one, and the project follows. */
    private function workersCome(WorkforceProject $project, int $times = 30): WorkforceProject
    {
        for ($i = 0; $i < $times; $i++) {
            $this->aWorkerComes();
            $this->reviewersPass($project);
            app(FollowsUp::class)->follow((int) $project->id);
        }

        return $this->fresh($project);
    }

    /** Whoever was asked to look at a result says that it is right. */
    private function reviewersPass(WorkforceProject $project): void
    {
        $waiting = $this->pastTheDoors(static fn (): array => WorkforceDeliverable::query()->whateverItNeeds()->where('state', WorkforceDeliverable::IN_REVIEW)->join('workforce_orders as work', 'work.id', '=', 'workforce_deliverables.order_id')
            ->where('work.project_id', $project->id)->get(['workforce_deliverables.id', 'work.reviewer_user_id'])->map(static fn (WorkforceDeliverable $one): array => [(int) $one->id, (int) $one->reviewer_user_id])->all());

        foreach ($waiting as [$result, $reviewer]) {
            self::assertSame([], $this->inOffice($this->oursOffice, User::query()->findOrFail($reviewer), static fn (WorkforceOffice $office, User $by): array => app(Results::class)->settle($result, WorkforceDeliverable::PASSED, ActingFor::person($by, $office))));
        }
    }

    /** @return list<string> what stood in the way of a yes */
    private function answerAtTheGate(int $approval, User $by, string $note = ''): array
    {
        $asked = Approval::query()->withoutGlobalScopes()->findOrFail($approval);

        return $this->inOffice($this->oursOffice, $by, static fn (WorkforceOffice $office, User $by): array => app(ApprovalGate::class)->approve($approval, $by, $asked->payload_digest, $note)[1]);
    }
}
