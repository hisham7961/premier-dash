<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;

/** Offices that remember. `$insider` and `$stranger` manage what is remembered, `$member` only works there. */
trait RemembersInAnOffice
{
    use WorkforceWorld;

    private User $member;

    /** @param  list<string>  $more */
    private function openTheMemory(array $more = []): void
    {
        $this->openTheOffices([P::WORKFORCE_KNOWLEDGE, P::LEGAL_VIEW, ...$more]);
        $this->member = $this->userWith([P::WORKFORCE_VIEW, P::STRATEGY_VIEW, P::FINANCE_VIEW], [$this->books['ours']->id]);
        // Whether an act is open to an employee is the resolver's, which has tests of its own.
        $this->app->bind(Capabilities::class, static fn (): Capabilities => new class implements Capabilities
        {
            public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
            {
                return $act === 'find_knowledge' ? Verdict::allowed() : Verdict::refused('not_asked_here');
            }
        });
    }

    private function me(User $person, ?WorkforceOffice $office = null): ActingFor
    {
        return ActingFor::person($person, $office ?? $this->oursOffice);
    }

    /** @param  list<string>|null  $ceiling */
    private function through(WorkforceDeployment $deployment, User $for, ?WorkforceOffice $office = null, ?array $ceiling = null): ActingFor
    {
        return ActingFor::employee($deployment, $for, $office ?? $this->oursOffice, $ceiling ?? P::all());
    }

    private function kept(ActingFor $by, ToKeep $what): WorkforceKnowledge
    {
        [$id, $problems] = app(Keeper::class)->remember($by, $what);
        self::assertSame([], $problems);

        return $this->item((int) $id);
    }

    private function proposed(ActingFor $by, ToKeep $what): WorkforceKnowledge
    {
        [$id, $problems] = app(Keeper::class)->propose($by, $what);
        self::assertSame([], $problems);

        return $this->item((int) $id);
    }

    private function item(int $id): WorkforceKnowledge
    {
        return $this->pastTheDoors(static fn (): WorkforceKnowledge => WorkforceKnowledge::query()->findOrFail($id));
    }

    /** @return list<Known> */
    private function recalled(ActingFor $by, string $about, RecallLimits $limits = new RecallLimits): array
    {
        return app(Recall::class)->for($by, $about, $limits);
    }

    /** @return list<string> */
    private function told(ActingFor $by, string $about, RecallLimits $limits = new RecallLimits): array
    {
        return array_map(static fn (Known $one): string => $one->text, $this->recalled($by, $about, $limits));
    }

    private function department(string $key, ?WorkforceDepartment $under = null, ?WorkforceOffice $office = null): WorkforceDepartment
    {
        return $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => ($office ?? $this->oursOffice)->id, 'key' => $key, 'name_en' => ucfirst($key), 'name_ar' => 'قسم '.$key, 'parent_id' => $under?->id, 'position' => 1]));
    }

    private function belongs(User $person, WorkforceDepartment $department): WorkforcePerson
    {
        return $this->pastTheDoors(static fn (): WorkforcePerson => WorkforcePerson::query()->updateOrCreate(['office_id' => $department->office_id, 'user_id' => $person->id], ['department_id' => $department->id, 'part' => 'member']));
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function profileOf(LegalEntity $company, array $sections): StrategyProfileVersion
    {
        return $this->unattended($company, fn (): StrategyProfileVersion => StrategyProfileVersion::make($company, $sections, $this->owner, 'For the test'));
    }

    private static function says(string $key, array $value, array $needs = []): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, needs: $needs);
    }
}
