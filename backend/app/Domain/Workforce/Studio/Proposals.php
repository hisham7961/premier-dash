<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Legal\Tower\DutiesInScope;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Load;
use App\Domain\Workforce\Costs\Outlook;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Models\LegalObligation;
use App\Models\StrategyPlan;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Which staff an office could do with, read from what is known: what the company does, what the law and its plans ask
 * for, and the work that lies there. Each proposal says what speaks for it, with a count and the day it was counted,
 * what it lacks, what it may cost, and whether somebody who is there or a shared employee would do. Nothing is proposed
 * where a hand is free for it.
 *
 * It is a reading: it makes nobody, gives nothing and is worked out anew each time. No model is asked.
 */
final readonly class Proposals
{
    public const APPOINT = 'appoint';

    /** Let one who is there do more at the same time. */
    public const WIDEN = 'widen';

    /** Give one who is there another skill. */
    public const TEACH = 'teach';

    /** Two do the same, and one of them has nothing to do. */
    public const JOIN = 'join';

    /** The role of one who is there has grown since they were written down. */
    public const RENEW = 'renew';

    /** Work that lies there speaks louder than a duty, and a duty louder than what a company is in general. */
    private const WEIGHT = ['work_nobody_has' => 8, 'work_waits_for_a_skill' => 8, 'work_is_late' => 6, 'hands_are_full' => 6, 'duties_are_overdue' => 5, 'role_has_grown' => 4, 'nobody_reviews' => 4, 'plans_are_in_force' => 3, 'books_nobody_reads' => 2, 'does_nothing_now' => 2, 'fits_what_the_company_does' => 1];

    /** So much waits before somebody who has no hand free is called full. */
    private const FULL = 3;

    public const MOST = 8;

    public function __construct(private StaffDesk $desk, private SkillCatalogue $skills, private Load $load, private Outlook $outlook, private OfficeClock $clock, private EnterpriseSwitch $center) {}

    /**
     * @return list<array<string, mixed>> the weightiest first, all of them
     */
    public function in(WorkforceOffice $office, User $reader): array
    {
        $today = $this->clock->today($office)->toDateString();
        $here = RolesHere::in($office, $reader);
        $staff = $this->staff($office);
        $found = [];
        $add = function (string $kind, string $of, array $about, string $why, int $count) use (&$found, $today): void {
            $found[$kind.':'.$of] ??= ['key' => $kind.':'.$of, 'kind' => $kind, 'reasons' => []] + $about;
            $found[$kind.':'.$of]['reasons'][] = ['key' => $why, 'count' => $count, 'as_of' => $today];
        };
        $appoint = function (?Template $role, string $why, int $count) use ($add, $staff): void {
            // One who is written down already is as good as there.
            $role === null || $this->isCovered($role, $staff) || $add(self::APPOINT, $role->key, ['role' => $role->key], $why, $count);
        };

        $this->byTheWork($office, $here, $staff, $add, $appoint);
        $this->byWhatIsThere($office, $reader, $here, $staff, $appoint);
        $this->byTheirRole($office, $here, $staff, $add);

        $proposals = array_map(fn (array $one): array => $this->whole($one, $office, $reader, $here, $staff), array_values($found));
        $weight = static fn (array $one): int => array_sum(array_map(static fn (array $why): int => self::WEIGHT[$why['key']], $one['reasons']));
        usort($proposals, static fn (array $a, array $b): int => [$weight($b), $a['key']] <=> [$weight($a), $b['key']]);

        return $proposals;
    }

    /**
     * What the orders of the office show.
     *
     * @param  Collection<int, array<string, mixed>>  $staff
     */
    private function byTheWork(WorkforceOffice $office, RolesHere $here, Collection $staff, callable $add, callable $appoint): void
    {
        $open = WorkforceOrder::query()->where('office_id', $office->id)->whereNotIn('stage', array_column(array_filter(Stage::cases(), static fn (Stage $one): bool => $one->isSettled()), 'value'))
            ->with('task:id,assigned_to')->get(['id', 'task_id', 'deployment_id', 'skill_key', 'department_id', 'due_at']);
        $nobodys = $open->filter(static fn (WorkforceOrder $one): bool => $one->deployment_id === null && $one->task?->assigned_to === null);

        foreach ($nobodys->whereNotNull('skill_key')->countBy('skill_key') as $skill => $count) {
            $this->forASkill((string) $skill, 'work_nobody_has', $count, $here, $staff, $add, $appoint);
        }

        foreach ($nobodys->whereNull('skill_key')->whereNotNull('department_id')->countBy('department_id') as $department => $count) {
            if (! $staff->contains(static fn (array $one): bool => $one['department'] === (int) $department)) {
                $appoint($this->firstOf(WorkforceDepartment::query()->whereKey($department)->value('key'), $here), 'work_nobody_has', $count);
            }
        }

        // Somebody has it, and their terms do not name the skill it takes.
        $lacking = $open->filter(static fn (WorkforceOrder $one): bool => $one->skill_key !== null && ($holder = $staff->get((int) $one->deployment_id)) !== null && ! in_array($one->skill_key, $holder['skills'], true));

        foreach ($lacking->countBy('skill_key') as $skill => $count) {
            $this->forASkill((string) $skill, 'work_waits_for_a_skill', $count, $here, $staff, $add, $appoint);
        }

        $late = $open->filter(static fn (WorkforceOrder $one): bool => $one->due_at !== null && $one->due_at->isPast())->countBy('deployment_id');

        foreach ($staff->filter(static fn (array $one): bool => $one['at_work'] && $one['free'] === 0) as $one) {
            foreach (array_filter(['work_is_late' => $late->get($one['id'], 0), 'hands_are_full' => $one['waiting'] >= self::FULL ? $one['waiting'] : 0]) as $why => $count) {
                $this->hasTooMuch($one, $why, $count, $staff, $add);
            }
        }

        foreach ($staff->filter(static fn (array $one): bool => $one['at_work'] && $one['skills'] !== [])->groupBy(static fn (array $one): string => $one['works_for']) as $same) {
            $idle = $same->filter(static fn (array $one): bool => $one['running'] + $one['waiting'] === 0);

            if ($same->count() > 1 && $idle->isNotEmpty()) {
                $add(self::JOIN, $same->pluck('id')->implode('-'), ['deployments' => $same->pluck('id')->all()], 'does_nothing_now', $idle->count());
            }
        }
    }

    /** What the company is, owes and planned. A count is taken only where the reader may see what is counted. */
    private function byWhatIsThere(WorkforceOffice $office, User $reader, RolesHere $here, Collection $staff, callable $appoint): void
    {
        $sees = static fn (string $right): bool => OfficesInReach::holdsFor($reader, $right, $office);
        $holds = static fn (string $skill): bool => $staff->contains(static fn (array $one): bool => in_array($skill, $one['skills'], true));
        $companies = $office->companyIds();

        if ($sees(P::LEGAL_VIEW) && ! $holds('compliance_review')) {
            $late = DutiesInScope::unmet(LegalObligation::query()->whereIn('legal_entity_id', $companies)->where('lifecycle_state', '<>', LegalObligation::CLOSED))->pastDueAt(now())->count();
            $late === 0 || $appoint($this->roleWith('compliance_review', $here), 'duties_are_overdue', $late);
        }

        if ($sees(P::STRATEGY_VIEW) && ! $holds('plan_follow_up')) {
            $plans = StrategyPlan::query()->whereIn('legal_entity_id', $companies)->where('state', StrategyPlan::IN_FORCE)->count();
            $plans === 0 || $appoint($this->roleWith('plan_follow_up', $here), 'plans_are_in_force', $plans);
        }

        $without = $staff->filter(static fn (array $one): bool => $one['wants_a_reviewer'] && ! $one['has_a_reviewer'])->count();
        $without === 0 || $staff->contains(static fn (array $one): bool => $one['role']?->department === 'audit') || $appoint($this->roleWith('review_work', $here), 'nobody_reviews', $without);

        if ($here->isReady('financial_analysis') && ! $holds('financial_analysis')) {
            $appoint($this->roleWith('financial_analysis', $here), 'books_nobody_reads', count($companies));
        }

        foreach (TemplateCatalogue::all() as $role) {
            $for = array_intersect($role->fits, $here->activities);

            if ($for !== [] && ! $role->executive && ! $role->forOnePerson && $here->of($role->key)['there']) {
                $appoint($role, 'fits_what_the_company_does', count($for));
            }
        }
    }

    /**
     * @param  array<int, string>  $skills
     * @return array<int, string> those that read the connectivity center
     */
    private function ofTheCenter(array $skills): array
    {
        return array_filter($skills, fn (string $one): bool => in_array(OfficeNeeds::ENTERPRISE, $this->skills->get($one)?->definition()->needs ?? [], true));
    }

    /**
     * Whose role has learned something since, that would have something to work with here. Nobody is given it by that: a
     * person has a version drafted, and it goes the way of every other version.
     *
     * @param  Collection<int, array<string, mixed>>  $staff
     */
    private function byTheirRole(WorkforceOffice $office, RolesHere $here, Collection $staff, callable $add): void
    {
        $turnedOn = $this->center->turnedOnAt($office->companyIds());
        // What the role had when they were written down and they do not have was left out by somebody, and stays with that.
        // Whoever came while the connectivity center was off was given the role without what reads it, in the version of today.
        $since = fn (array $one): array => array_diff(array_unique([
            ...$one['role']->learnedSince((int) $one['row']->employee->template_version), ...($turnedOn !== null && $one['row']->created_at <= $turnedOn ? $this->ofTheCenter($one['role']->skills) : []),
        ]), $one['skills']);
        $grown = $staff->filter(static fn (array $one): bool => $one['role'] !== null && ! $one['is_coming'] && $one['row']->version_id !== null && $since($one) !== []);
        $versions = $grown->isEmpty() ? collect() : WorkforceDeploymentVersion::query()->where('office_id', $office->id)->whereIn('deployment_id', $grown->keys())->get(['id', 'deployment_id', 'state', 'terms'])->groupBy('deployment_id');

        foreach ($grown as $id => $one) {
            $its = $versions->get($id, collect());

            if ($its->whereIn('state', WorkforceDeploymentVersion::OPEN)->isNotEmpty()) {
                continue;
            }

            // Whoever held it once and does not any more had it taken away.
            $held = $its->whereIn('state', [WorkforceDeploymentVersion::APPROVED, WorkforceDeploymentVersion::REPLACED])->flatMap(static fn (WorkforceDeploymentVersion $was): array => array_keys(Terms::read((array) $was->terms)->skills))->all();
            $new = array_values(array_filter(array_intersect($one['role']->skills, array_diff($since($one), $held)), $here->isReady(...)));
            // Whether somebody said no to it is known by the version of the role: the next one is asked about again.
            $new === [] || $add(self::RENEW, $one['id'].':'.$one['role']->version, ['role' => $one['role']->key, 'deployments' => [$one['id']], 'new' => $new], 'role_has_grown', count($new));
        }
    }

    /** Whoever holds it and has a hand free is there for it. One who is full does more at once, one of its role learns it, and only then somebody new. */
    private function forASkill(string $skill, string $why, int $count, RolesHere $here, Collection $staff, callable $add, callable $appoint): void
    {
        $holders = $staff->filter(static fn (array $one): bool => in_array($skill, $one['skills'], true));

        if ($this->skills->get($skill) === null || $holders->contains(static fn (array $one): bool => $one['free'] > 0 || ! $one['at_work'])) {
            return;
        }

        if ($holders->isNotEmpty()) {
            $this->hasTooMuch($holders->first(), $why, $count, $staff, $add);

            return;
        }

        $could = $staff->first(static fn (array $one): bool => in_array($skill, $one['role']?->skills ?? [], true));

        $could === null
            ? $appoint($this->roleWith($skill, $here), $why, $count)
            : $add(self::TEACH, $could['id'].':'.$skill, ['deployments' => [$could['id']], 'skill' => $skill], $why, $count);
    }

    /** @param  array<string, mixed>  $one */
    private function hasTooMuch(array $one, string $why, int $count, Collection $staff, callable $add): void
    {
        // Somebody with a free hand, or somebody who is written down for it and not at work yet.
        $canHelp = $staff->contains(static fn (array $other): bool => $other['id'] !== $one['id'] && ($other['free'] > 0 || $other['is_coming'])
            && ($one['skills'] !== [] && array_diff($one['skills'], $other['skills']) === [] || $other['is_coming'] && $one['role'] !== null && $other['role']?->key === $one['role']->key));

        if ($canHelp) {
            return;
        }

        // Where it does as much at once as may be done here, only another one helps.
        $one['at_once'] < Terms::ceilings()['at_once'] || $one['role'] === null
            ? $add(self::WIDEN, (string) $one['id'], ['deployments' => [$one['id']]], $why, $count)
            : $add(self::APPOINT, $one['role']->key, ['role' => $one['role']->key], $why, $count);
    }

    /**
     * An assistant works for one person and is no hand of the office: it neither does what lies there nor is one of two.
     *
     * @return Collection<int, array<string, mixed>> everybody else who has not retired, by number, with what they hold and how much lies before them
     */
    private function staff(WorkforceOffice $office): Collection
    {
        $load = array_column($this->load->of($office)['employees'], null, 'deployment');
        $rows = D::query()->where('office_id', $office->id)->where('state', '<>', D::RETIRED)
            ->whereHas('employee', static fn (Builder $one): Builder => $one->where('kind', '<>', WorkforceEmployee::PERSONAL))->with(['employee', 'version'])->orderBy('id')->get();
        $drafts = WorkforceDeploymentVersion::query()->whereIn('deployment_id', $rows->whereNull('version_id')->modelKeys())->orderBy('number')->get()->keyBy('deployment_id');

        return $rows->mapWithKeys(static function (D $one) use ($load, $drafts): array {
            $terms = Terms::read(($one->version ?? $drafts->get($one->id))?->terms ?? []);
            $skills = array_keys($terms->skills);
            sort($skills);
            // Two who hold the same for different brands or activities do not do the same.
            [$brands, $activities] = [$terms->brands, $terms->activities];
            sort($brands);
            sort($activities);

            return [(int) $one->id => [
                'id' => (int) $one->id, 'row' => $one, 'role' => TemplateCatalogue::get($one->employee->template_key), 'department' => $one->department_id === null ? null : (int) $one->department_id,
                'skills' => $skills, 'works_for' => implode('|', array_map(static fn (array $these): string => implode(',', $these), [$skills, $brands, $activities])),
                'at_work' => isset($load[$one->id]), 'is_coming' => in_array($one->state, [D::DRAFT, D::TESTING, D::IN_REVIEW, D::APPROVED], true), 'at_once' => $one->at_once,
                'free' => $load[$one->id]['free'] ?? 0, 'running' => $load[$one->id]['running'] ?? 0, 'waiting' => $load[$one->id]['waiting'] ?? 0,
                'wants_a_reviewer' => in_array('reviewer', $terms->review, true), 'has_a_reviewer' => $one->reviewer_user_id !== null || $one->reviewer_deployment_id !== null,
            ]];
        });
    }

    private function isCovered(Template $role, Collection $staff): bool
    {
        return $staff->contains(static fn (array $one): bool => $one['role']?->key === $role->key || array_diff($role->skills, $one['skills']) === []);
    }

    /** The plainest role that has a skill and something to work with here. */
    private function roleWith(string $skill, RolesHere $here): ?Template
    {
        return $this->plainest(array_filter(TemplateCatalogue::all(), static fn (Template $one): bool => in_array($skill, $one->skills, true)), $here, $skill);
    }

    private function firstOf(?string $department, RolesHere $here): ?Template
    {
        return $department === null ? null : $this->plainest(TemplateCatalogue::ofDepartment($department), $here);
    }

    /** @param  array<array-key, Template>  $roles */
    private function plainest(array $roles, RolesHere $here, ?string $for = null): ?Template
    {
        $roles = array_values(array_filter($roles, static fn (Template $one): bool => ! $one->executive && ! $one->forOnePerson && $one->fitsA($here->activities) !== false && $here->of($one->key, $one->skills)['there']));
        // Of two at the same level, the one whose first work it is.
        $weight = static fn (Template $one): array => [$one->level, $for === null ? 0 : (int) array_search($for, $one->skills, true), count($one->skills), $one->key];
        usort($roles, static fn (Template $a, Template $b): int => $weight($a) <=> $weight($b));

        return $roles[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private function whole(array $one, WorkforceOffice $office, User $reader, RolesHere $here, Collection $staff): array
    {
        $role = TemplateCatalogue::get($one['role'] ?? null);
        $skills = $one['new'] ?? $role?->skills ?? (isset($one['skill']) ? [$one['skill']] : []);

        return [
            ...$one, 'role' => $role?->key, 'skill' => $one['skill'] ?? null, 'deployments' => $one['deployments'] ?? [],
            'skills' => $skills, 'lacks' => $here->of($role?->key, $skills),
            'risk' => $role?->risk, 'level' => $role?->level, 'cost' => $this->cost($skills, $office, $reader),
            'instead' => $role === null || $one['kind'] === self::RENEW ? ['shared' => [], 'here' => []] : $this->instead($role, $office, $reader, $staff),
        ];
    }

    /**
     * Who would do without anybody new: a shared employee of this role the reader knows, or somebody of this office who
     * holds half of its skills and has a hand free.
     *
     * @return array{shared: list<int>, here: list<int>}
     */
    private function instead(Template $role, WorkforceOffice $office, User $reader, Collection $staff): array
    {
        $isHere = $staff->map(static fn (array $one): int => (int) $one['row']->employee_id)->values()->all();

        return [
            'shared' => $this->desk->pool($reader)->where('template_key', $role->key)->whereNotIn('id', $isHere)->orderBy('id')->limit(5)->get()->map(static fn (WorkforceEmployee $one): int => (int) $one->id)->all(),
            'here' => $staff->filter(static fn (array $one): bool => $one['free'] > 0 && count(array_intersect($role->skills, $one['skills'])) * 2 >= count($role->skills))->pluck('id')->take(5)->values()->all(),
        ];
    }

    /**
     * What work with these skills costs here, from what it did cost. Without experience it is not known and not guessed.
     *
     * @param  list<string>  $skills
     * @return array{state: string, runs: int, usual: string|null, most: string|null, currency: string|null, skills: list<string>}
     */
    private function cost(array $skills, WorkforceOffice $office, User $reader): array
    {
        $paid = array_values(array_filter($skills, fn (string $one): bool => ! in_array($this->skills->get($one)?->definition()->cost, [null, 'none'], true)));
        $unsaid = static fn (string $state): array => ['state' => $state, 'runs' => 0, 'usual' => null, 'most' => null, 'currency' => null, 'skills' => $paid];

        if ($paid === [] || ! OfficesInReach::holdsFor($reader, P::WORKFORCE_VIEW_COSTS, $office)) {
            return $unsaid($paid === [] ? 'asks_no_provider' : 'not_shown');
        }

        // One skill speaks for itself. Several are not added: nobody knows how often each will be asked for.
        $seen = $this->outlook->ofASkill($office, $paid[0]);

        return count($paid) > 1 || $seen['state'] !== 'estimated' ? $unsaid('unknown') : ['state' => 'estimated', 'skills' => $paid] + array_intersect_key($seen, array_flip(['runs', 'usual', 'most', 'currency'])) + $unsaid('estimated');
    }
}
