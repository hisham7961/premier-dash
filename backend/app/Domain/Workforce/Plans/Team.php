<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanStep;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/**
 * Who of an office does a step: whoever has its role here and may do it for this person today. Where nobody has, that
 * is said, with who else could; nobody is given work of another role without somebody's word. Made anew for each plan.
 */
final class Team
{
    /** The role that takes requests and brings the parts together. */
    public const CHIEF = 'chief_of_staff';

    /** The act a skill falls under where it does not name one itself, as the desk of the skills reads it. */
    private const ACTS = ['none' => 'read_records', 'draft' => 'draft_document', 'task' => 'open_task', 'notice' => 'notify'];

    /** Nobody here has the role. */
    public const NOBODY = 'nobody_has_this_role';

    /** As many others are named for a step. */
    private const MOST = 5;

    /** @var array<int, WorkforceDeployment> at work here, by number */
    private array $staff;

    /** @var array<int, int> open work by employee */
    private array $busy;

    /** @var array<string, array<string, mixed>> */
    private array $skills;

    /** @var array<string, string|null> */
    private array $asked = [];

    public function __construct(private readonly ActingFor $acting, private readonly Methods $methods, private readonly SkillCatalogue $catalogue, private readonly Capabilities $capabilities, SkillStandings $standings)
    {
        $office = $acting->office;
        $this->staff = WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->with(['employee', 'department', 'version', 'responsible', 'office'])->orderBy('id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => $one->employee !== null && $one->version !== null && ! TemplateCatalogue::get($one->employee->template_key)?->forOnePerson && $one->isAtWork())->keyBy('id')->all();
        $this->busy = DB::table('workforce_orders')->where('office_id', $office->id)->whereNotNull('deployment_id')->whereNotIn('stage', Stage::settled())->groupBy('deployment_id')->selectRaw('deployment_id, count(*) as open')->pluck('open', 'deployment_id')->all();
        $this->skills = $standings->in($office, $acting->user);
    }

    public static function of(ActingFor $acting): self
    {
        return app()->make(self::class, ['acting' => $acting]);
    }

    public function has(int $deployment): bool
    {
        return isset($this->staff[$deployment]);
    }

    /** Whoever brings the parts together: the Chief of Staff, and nobody in that place without somebody's word. */
    public function chief(): ?WorkforceDeployment
    {
        return $this->whoIs(self::CHIEF)[0] ?? null;
    }

    /** Whether this is the employee who turns a request into a plan. */
    public static function isChief(?WorkforceDeployment $one): bool
    {
        return $one?->employee?->template_key === self::CHIEF;
    }

    /** @return list<int> who could bring it together where nobody is Chief of Staff: those who lead something here */
    public function couldJoin(): array
    {
        return array_slice(array_column($this->byLoad(array_filter($this->staff, static fn (WorkforceDeployment $one): bool => TemplateCatalogue::get($one->employee->template_key)?->executive === true)), 'id'), 0, self::MOST);
    }

    /** Whether this one hands work on by itself, for the person behind it. */
    public function handsOn(WorkforceDeployment $chief): bool
    {
        return $this->capabilities->of($this->as($chief), 'hand_over')->why === null;
    }

    /** A step with who does it, or with why nobody does and who could. */
    public function fill(PlanStep $step, ?int $chosen, bool $takeInstead, ?int $but = null): PlanStep
    {
        $method = $this->method($step);

        if ($method === null) {
            return $step->with(['why' => 'method_is_not_there']);
        }

        if ($chosen !== null) {
            $one = $this->staff[$chosen] ?? null;

            return $step->with(['deployment' => $chosen, 'why' => $one === null ? 'the_employee_is_not_at_work' : $this->whyNot($one, $method), 'instead' => []]);
        }

        // Whoever joins the parts does none of them, where a person hands them out: it would be handed back to them.
        $may = array_filter($this->staff, static fn (WorkforceDeployment $one): bool => (int) $one->id !== $but);
        $holders = $this->whoIs((string) $step->role, $may);
        $able = array_values(array_filter($holders, fn (WorkforceDeployment $one): bool => $this->whyNot($one, $method) === null));

        if ($able !== []) {
            return $step->with(['deployment' => (int) $able[0]->id, 'why' => null, 'instead' => []]);
        }

        $others = array_slice(array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $this->byLoad(array_filter($may, fn (WorkforceDeployment $one): bool => ! in_array($one, $holders, true) && $this->whyNot($one, $method) === null))), 0, self::MOST);

        return $takeInstead && $others !== [] ? $step->with(['deployment' => $others[0], 'why' => null, 'instead' => []])
            : $step->with(['deployment' => null, 'why' => $holders === [] ? ($others === [] ? $this->whyNobodyCould($method) ?? self::NOBODY : self::NOBODY) : $this->whyNot($holders[0], $method), 'instead' => $others]);
    }

    /**
     * The step with the person who looks at its result, where its risk asks for one and the employee has nobody of
     * their own. Where nobody could, nobody would take the work, so that is said.
     */
    public function reviewed(PlanStep $step, ?User $wanted, bool $theyHandItOut): PlanStep
    {
        $worker = $this->staff[$step->deployment ?? 0] ?? null;
        $asks = $step->risk === 'sensitive' ? 'person' : ($worker?->version?->terms['review'][$step->risk] ?? 'none');

        if ($worker === null || ! in_array($asks, ['person', 'qualified'], true)) {
            return $step;
        }

        $theirs = $worker->reviewer_user_id;

        if ($theirs !== null && ! ($theyHandItOut && (int) $theirs === (int) $this->acting->user->id)) {
            return $step;
        }

        $may = $wanted !== null && ! ($theyHandItOut && (int) $wanted->id === (int) $this->acting->user->id) && OfficesInReach::holdsFor($wanted, Permissions::WORKFORCE_REVIEW, $this->acting->office);

        return $may ? $step->with(['reviewer' => (int) $wanted->id]) : $step->with(['deployment' => null, 'why' => 'nobody_to_review_it']);
    }

    public function method(PlanStep $step): ?Method
    {
        return $this->methods->get($step->method ?? Methods::ONE_SKILL.$step->skill);
    }

    public function one(int $deployment): ?WorkforceDeployment
    {
        return $this->staff[$deployment] ?? null;
    }

    public function office(): WorkforceOffice
    {
        return $this->acting->office;
    }

    /** What keeps an employee from a kind of work, for this person, today. */
    private function whyNot(WorkforceDeployment $one, Method $method): ?string
    {
        return ($this->asked[$one->id.' '.$method->key] ??= $this->ask($one, $method) ?? '') ?: null;
    }

    private function ask(WorkforceDeployment $one, Method $method): ?string
    {
        $needed = $method->needs();

        if (! $method->isFor(array_column($one->version->terms['skills'] ?? [], 'key'))) {
            return 'has_not_the_skills';
        }

        foreach ($needed as $key) {
            if (($this->skills[$key]['ready'] ?? false) === false) {
                return $this->skills[$key]['why'] ?? 'skill_is_not_there';
            }

            $skill = $this->catalogue->get($key);
            $is = $skill->definition();
            // One that an approval opens is planned: the work asks for it when it comes to that.
            $verdict = $this->capabilities->of($this->as($one), $skill instanceof Ability ? $skill->act : self::ACTS[$is->effect], $is);

            if (! $verdict->allowed && ! $verdict->needsAnApproval()) {
                return $verdict->why;
            }
        }

        return null;
    }

    /** Where no role would help: the skill itself is not ready here, or the person may not have it used. */
    private function whyNobodyCould(Method $method): ?string
    {
        foreach ($method->needs() as $key) {
            if (($this->skills[$key]['ready'] ?? false) === false) {
                return $this->skills[$key]['why'] ?? 'skill_is_not_there';
            }
        }

        return null;
    }

    private function as(WorkforceDeployment $one): ActingFor
    {
        return ActingFor::employee($one, $this->acting->user, $this->acting->office, $one->version->terms['permissions'] ?? []);
    }

    /**
     * @param  array<int, WorkforceDeployment>|null  $among
     * @return list<WorkforceDeployment>
     */
    private function whoIs(string $role, ?array $among = null): array
    {
        return $this->byLoad(array_filter($among ?? $this->staff, static fn (WorkforceDeployment $one): bool => $one->employee->template_key === $role));
    }

    /**
     * The one with the least open work first.
     *
     * @param  array<int, WorkforceDeployment>  $some
     * @return list<WorkforceDeployment>
     */
    private function byLoad(array $some): array
    {
        usort($some, fn (WorkforceDeployment $one, WorkforceDeployment $other): int => [(int) ($this->busy[$one->id] ?? 0), $one->id] <=> [(int) ($this->busy[$other->id] ?? 0), $other->id]);

        return $some;
    }
}
