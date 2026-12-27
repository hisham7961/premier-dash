<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\Written;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\OneAtATime;
use App\Models\EnterpriseEssential;
use App\Models\EnterpriseExercise;
use App\Models\EnterpriseRecoveryPlan;
use App\Models\EnterpriseRecoveryPlanVersion;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Who writes a plan for the day something is gone, changes its draft, writes down that it was played through and what was
 * decided on that. What a plan says is carried out by people: nothing of it is started from here.
 */
final readonly class Plans
{
    public function __construct(private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * @param  array{name: string, essential_id: int, owner_id: int}  $plan
     * @param  array{because: string, says: ?string, steps: list<array{text: string, who: ?string, within_minutes: ?int}>, papers: list<int>, back_within_minutes: ?int, loses_at_most_minutes: ?int}  $said
     *
     * @throws DecisionRefused
     */
    public function begin(LegalEntity $company, array $plan, array $said, User $by): EnterpriseRecoveryPlan
    {
        return $this->alone($company, function () use ($company, $plan, $said, $by): EnterpriseRecoveryPlan {
            EnterpriseEssential::query()->where('legal_entity_id', $company->id)->where('state', EnterpriseEssential::STANDS)->whereKey($plan['essential_id'])->exists() || throw new DecisionRefused('no_such_thing', 404);
            $this->mustBeOfTheCompany($company, $plan['owner_id']);
            $made = EnterpriseRecoveryPlan::query()->create($plan + ['legal_entity_id' => $company->id, 'recorded_by' => $by->id]);
            $this->write($company, $made, $said, $by);

            return $made->refresh();
        });
    }

    /**
     * Another version, for what stands is never changed. A draft that is open is written on instead.
     *
     * @throws DecisionRefused
     */
    public function draft(LegalEntity $company, int $plan, array $said, User $by): EnterpriseRecoveryPlanVersion
    {
        return $this->alone($company, function () use ($company, $plan, $said, $by): EnterpriseRecoveryPlanVersion {
            $its = $this->open($company, $plan);
            $its->versions()->where('state', EnterpriseRecoveryPlanVersion::DRAFT)->exists() && throw new DecisionRefused('a_draft_is_open', 409);

            return $this->write($company, $its, $said, $by);
        });
    }

    /** @throws DecisionRefused */
    public function change(LegalEntity $company, int $plan, int $seen, array $said, User $by): EnterpriseRecoveryPlanVersion
    {
        return $this->alone($company, function () use ($company, $plan, $seen, $said, $by): EnterpriseRecoveryPlanVersion {
            $draft = $this->open($company, $plan)->versions()->where('state', EnterpriseRecoveryPlanVersion::DRAFT)->lockForUpdate()->first() ?? throw new DecisionRefused('no_draft', 409);
            $draft->lock_version === $seen || throw new DecisionRefused('changed_meanwhile', 409);
            Papers::mustBeSeen($company, $said['papers'], $by);
            $draft->forceFill($said + ['writers' => array_values(array_unique([...$draft->writers, (int) $by->id])), 'lock_version' => $seen + 1])->save();
            $this->audit->log('enterprise.plan.changed', $draft, [], Written::named($draft), $by);

            return $draft->refresh();
        });
    }

    /** @throws DecisionRefused */
    public function handTo(LegalEntity $company, int $plan, int $owner, User $by): EnterpriseRecoveryPlan
    {
        return $this->alone($company, function () use ($company, $plan, $owner, $by): EnterpriseRecoveryPlan {
            $its = $this->open($company, $plan);
            $this->mustBeOfTheCompany($company, $owner);
            $its->forceFill(['owner_id' => $owner])->save();
            $this->audit->log('enterprise.plan.owner_changed', $its, [], ['plan' => (int) $its->id], $by);

            return $its->refresh();
        });
    }

    /** @throws DecisionRefused */
    public function end(LegalEntity $company, int $plan, string $why, User $by): void
    {
        $this->alone($company, function () use ($company, $plan, $why, $by): void {
            $its = $this->open($company, $plan);
            $its->versions()->where('state', EnterpriseRecoveryPlanVersion::WAITING)->exists() && throw new DecisionRefused('another_waits', 409);
            $its->forceFill(['ended_at' => now(), 'ended_by' => $by->id, 'ended_why' => $why])->save();
            $this->audit->log('enterprise.plan.ended', $its, [], ['plan' => (int) $its->id], $by);
        });
    }

    /**
     * That the version of that day was played through or needed in earnest, and what was found.
     *
     * @param  array{kind: string, on_day: string, played: string, found: string, follows: ?string, outcome: string, took_minutes: ?int, papers: list<int>}  $said
     *
     * @throws DecisionRefused
     */
    public function exercised(LegalEntity $company, int $plan, array $said, User $by): EnterpriseExercise
    {
        return $this->alone($company, function () use ($company, $plan, $said, $by): EnterpriseExercise {
            $its = $this->open($company, $plan);
            $said['on_day'] <= $this->clock->today($company)->toDateString() || throw new DecisionRefused('not_yet_played');
            $said['kind'] !== EnterpriseExercise::TABLETOP || $said['took_minutes'] === null || throw new DecisionRefused('a_table_takes_no_time');
            $version = $its->versions()->inForceOn($said['on_day'])->first() ?? throw new DecisionRefused('none_in_force_that_day');
            Papers::mustBeSeen($company, $said['papers'], $by);
            $made = EnterpriseExercise::query()->create($said + ['legal_entity_id' => $company->id, 'version_id' => $version->id, 'recorded_by' => $by->id]);
            $this->audit->log('enterprise.exercise.recorded', $made, [], ['kind' => $made->kind, 'outcome' => $made->outcome] + Written::named($version), $by);

            return $made->refresh();
        });
    }

    /**
     * What the owner of the plan decided on what was found.
     *
     * @throws DecisionRefused
     */
    public function decided(LegalEntity $company, int $exercise, string $decision, User $by): EnterpriseExercise
    {
        return $this->alone($company, function () use ($company, $exercise, $decision, $by): EnterpriseExercise {
            $one = EnterpriseExercise::query()->where('legal_entity_id', $company->id)->with('version.plan')->lockForUpdate()->find($exercise) ?? throw new DecisionRefused('no_such_exercise', 404);
            $one->decided_at === null || throw new DecisionRefused('decided_already', 409);
            (int) $one->version->plan->owner_id === (int) $by->id || $by->actsAsOwner() || throw new DecisionRefused('only_its_owner', 403);
            $one->forceFill(['decision' => $decision, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $this->audit->log('enterprise.exercise.decided', $one, [], ['kind' => $one->kind] + Written::named($one->version), $by);

            return $one->refresh();
        });
    }

    private function open(LegalEntity $company, int $plan): EnterpriseRecoveryPlan
    {
        $its = EnterpriseRecoveryPlan::query()->where('legal_entity_id', $company->id)->lockForUpdate()->find($plan) ?? throw new DecisionRefused('no_such_plan', 404);
        $its->ended_at === null || throw new DecisionRefused('plan_has_ended', 409);

        return $its;
    }

    /** @param  array<string, mixed>  $said */
    private function write(LegalEntity $company, EnterpriseRecoveryPlan $plan, array $said, User $by): EnterpriseRecoveryPlanVersion
    {
        Papers::mustBeSeen($company, $said['papers'], $by);
        $made = EnterpriseRecoveryPlanVersion::query()->create($said + ['legal_entity_id' => $company->id, 'enterprise_recovery_plan_id' => $plan->id, 'version' => 1 + (int) $plan->versions()->max('version'), 'state' => EnterpriseRecoveryPlanVersion::DRAFT, 'written_by' => $by->id, 'writers' => [(int) $by->id]]);
        $this->audit->log('enterprise.plan.drafted', $made, [], Written::named($made), $by);

        return $made->refresh();
    }

    /** Whoever answers for a plan has to be able to open it. */
    private function mustBeOfTheCompany(LegalEntity $company, int $person): void
    {
        $one = User::query()->where('is_active', true)->find($person);

        $one !== null && CompanyAuthority::holdsForEntity($one, Permissions::ENTERPRISE_VIEW_OPERATIONS, (int) $company->id) || throw new DecisionRefused('not_for_this_person');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function alone(LegalEntity $company, Closure $does): mixed
    {
        return DB::transaction(static function () use ($company, $does): mixed {
            OneAtATime::forAPerson((int) $company->id);

            return $does();
        });
    }
}
