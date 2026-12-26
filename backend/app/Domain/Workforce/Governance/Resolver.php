<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Terms;
use App\Models\ResearchPause;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePolicy;

/**
 * Whether an act may be done now. A no goes first: what is never done, what rests or was stopped, whoever is gone.
 * Then the narrowest of the person on whose behalf, the terms of the employee with what was lent to it, the skill,
 * its level and the policy of the office. Whatever is not known is not allowed.
 *
 * Every part is read from the database at each asking: a right, a loan or a stop that changed since the last step
 * counts at the next one. What a paid call may still cost is asked of the purse, before each of them.
 */
final readonly class Resolver implements Capabilities
{
    /** Work nobody asked for at that moment. */
    private const BY_ITSELF = ['self_initiated', 'scheduled', 'event'];

    public function __construct(
        private HoldsInForce $holds,
        private GrantsInForce $grants,
        private Policies $policies,
        private WorkApprovals $approved,
        private WorkforceSwitch $switch,
        private ResearchPauses $research,
        private WhatItCarries $carried,
    ) {}

    public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
    {
        // One question: who was given what is read once for all of its parts.
        return ReadOnce::during(fn (): Verdict => $this->settled($acting, $act, $skill));
    }

    private function settled(ActingFor $acting, string $act, ?SkillDefinition $skill): Verdict
    {
        $office = WorkforceOffice::query()->whateverTheOffice()->with('members')->find($acting->office->id);
        $person = User::query()->find($acting->user->id);

        $no = match (true) {
            in_array($act, Acts::NEVER, true) => 'never_done_here',
            ! Acts::isKnown($act) => 'act_not_known',
            // Whoever lost the office is not told how it stands there.
            $office === null, $person === null, ! in_array(OfficesInReach::whyNot($person, (int) $office->id), [null, OfficesInReach::OFF], true) => 'person_has_lost_the_office',
            ($hold = $this->holds->on($acting)) !== null => 'held_'.$hold->scope,
            ! $this->switch->worksFor($office) => 'office_does_not_work',
            default => $this->whyNotThePerson($person, $office, $act, $skill) ?? $this->whyNotOutside($office, $act),
        };

        return match (true) {
            $no !== null => Verdict::refused($no),
            // Their own hands: whatever they hold, they may.
            ! $acting->isAnEmployee() => Verdict::allowed(),
            default => $this->ofAnEmployee($acting, $office, $act, $skill),
        };
    }

    private function ofAnEmployee(ActingFor $acting, WorkforceOffice $office, string $act, ?SkillDefinition $skill): Verdict
    {
        $employee = WorkforceDeployment::query()->whateverTheOffice()->where('office_id', $office->id)
            ->with(['version' => static fn ($version) => $version->withoutGlobalScopes()])->find($acting->deployment?->id);

        if ($employee?->version === null || ! $employee->isAtWork()) {
            return Verdict::refused('employee_not_at_work');
        }

        return $this->byItsTerms($acting, $office, $employee, Terms::read($employee->version->terms), $act, $skill, $acting->order?->kind);
    }

    /**
     * What a version would allow once its employee is at work, for this person, whether it is in force or not. It goes
     * through the same steps as {@see of()} and leaves out what passes: a pause, an office that rests, a day still to
     * come, an approval that was given. Nothing is done on the word of it.
     *
     * @param  string|null  $kind  of the work: `scheduled`, `self_initiated`, or null where a person asked
     */
    public function wouldBe(WorkforceDeploymentVersion $version, User $person, WorkforceOffice $office, string $act, ?SkillDefinition $skill = null, ?string $kind = null): Verdict
    {
        $employee = (clone $version->deployment)->setRelation('version', $version);
        $no = match (true) {
            in_array($act, Acts::NEVER, true) => 'never_done_here',
            ! Acts::isKnown($act) => 'act_not_known',
            default => $this->whyNotThePerson($person, $office, $act, $skill) ?? $this->whyNotOutside($office, $act),
        };
        $terms = Terms::read($version->terms);

        return $no !== null ? Verdict::refused($no) : $this->byItsTerms(ActingFor::employee($employee, $person, $office, $terms->permissions), $office, $employee, $terms, $act, $skill, $kind);
    }

    private function byItsTerms(ActingFor $acting, WorkforceOffice $office, WorkforceDeployment $employee, Terms $terms, string $act, ?SkillDefinition $skill, ?string $kind): Verdict
    {
        if ($employee->isPersonal() && (int) $employee->employee?->for_user_id !== (int) $acting->user->id) {
            return Verdict::refused('works_for_its_person_alone');
        }

        $no = $this->whyNotTheTerms($acting, $employee, $terms, $act, $skill)
            ?? $this->whyNotTheLevel($kind, $terms->level, $terms, $act)
            ?? ($skill !== null && $skill->cost !== 'none' && $this->holds->onTheMoneyOf($office) !== null ? 'money_is_stopped' : null);

        if ($no !== null) {
            return Verdict::refused($no);
        }

        $policy = $this->policies->over($office, $employee, $act, $skill === null && in_array($act, WhatItCarries::ACTS, true) ? $this->carried->of($acting) : $skill?->data, $acting->order);

        return match (true) {
            $policy === null => Verdict::allowed(),
            $policy->rule === WorkforcePolicy::FORBID => Verdict::refused('policy_forbids'),
            $this->approved->covers($acting->order, $act) => Verdict::allowed(),
            default => Verdict::needsApproval(ApprovalOperation::WORKFORCE_WORK_APPROVE, WorkRequests::A_RULE_WANTS_IT),
        };
    }

    /** The rights of the person behind the work, as they are at this moment. */
    private function whyNotThePerson(User $person, WorkforceOffice $office, string $act, ?SkillDefinition $skill): ?string
    {
        return array_all([...array_filter([Acts::takes($act)]), ...($skill === null ? [] : $skill->permissions)], static fn (string $one): bool => OfficesInReach::holdsFor($person, $one, $office)) ? null : 'not_permitted';
    }

    /** Reading in public stands still through the one switch it has. */
    private function whyNotOutside(WorkforceOffice $office, string $act): ?string
    {
        return $act === 'research_public' && ($this->research->stopsEverything() || array_all($office->companyIds(), static fn (int $company): bool => ResearchPause::query()->withoutGlobalScopes()
            ->where(['legal_entity_id' => $company, 'what' => ResearchPause::RESEARCH, 'cause' => ResearchPause::BY_A_PERSON])->whereNull('resumed_at')->exists())) ? 'research_is_paused' : null;
    }

    private function whyNotTheTerms(ActingFor $acting, WorkforceDeployment $employee, Terms $terms, string $act, ?SkillDefinition $skill): ?string
    {
        if ($skill === null) {
            return $act === 'find_knowledge' && ! in_array('knowledge', $terms->sources, true) ? 'beyond_its_terms' : null;
        }

        // Of what the work began with, only what the terms of today still name.
        $may = $employee->allowed(self::withWhatTheyStandOn([...array_intersect($acting->ceiling ?? [], $terms->permissions), ...$this->grants->lent($acting, $act)]));

        return match (true) {
            ! array_key_exists($skill->key, $terms->skills) => 'not_among_its_skills',
            $employee->state === WorkforceDeployment::LIMITED && ! in_array($skill->key, app(StaffDesk::class)->trial($employee->version)->covers, true) => 'not_among_what_it_passed',
            array_diff($skill->permissions, $may) !== [] => 'beyond_its_terms',
            default => null,
        };
    }

    private function whyNotTheLevel(?string $kind, int $level, Terms $terms, string $act): ?string
    {
        $alone = in_array($kind, self::BY_ITSELF, true);
        $least = Acts::from($act, $alone);
        $least = $least !== null && $kind === 'self_initiated' ? max(Terms::BEGINS_FROM, $least) : $least;

        return match (true) {
            $least === null => 'only_when_asked',
            $level < $least => 'level_too_low',
            // From the third level on it begins what its terms name, and nothing else.
            $alone && $least >= Terms::BEGINS_FROM && in_array($act, Terms::MAY_BEGIN, true) && ! in_array($act, $terms->mayBegin, true) => 'does_not_begin_this_itself',
            default => null,
        };
    }

    /**
     * @param  list<string>  $rights
     * @return list<string>
     */
    private static function withWhatTheyStandOn(array $rights): array
    {
        for ($at = 0; $at < count($rights); $at++) {
            $rights = [...$rights, ...array_diff(Permissions::parentsOf($rights[$at]), $rights)];
        }

        return $rights;
    }
}
