<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Legal\RecordPage;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseDependency;
use App\Models\EnterpriseEssential;
use App\Models\EnterpriseExercise;
use App\Models\EnterpriseRecoveryPlan;
use App\Models\EnterpriseRecoveryPlanVersion;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;

/** What the pages on which somebody acts are drawn from: the things and what is between them, the plans and what was found when they were tried. */
final readonly class ContinuityTold
{
    public function __construct(private EntityClock $clock) {}

    /** @return array<string, mixed> */
    public function things(LegalEntity $company, User $reader): array
    {
        $its = Depends::of([(int) $company->id])[(int) $company->id];
        $has = static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, (int) $company->id);
        $weak = [];

        foreach (Weak::in($its, $has) as $one) {
            // A chain or a circle is told of its first thing, a finding of one thing of itself.
            $weak[$one->things[0]][] = ['kind' => $one->kind, 'says' => WeakSaid::of($its, $one)];
        }

        $single = array_flip($its->web->single());
        $plans = EnterpriseRecoveryPlan::query()->where('legal_entity_id', $company->id)->whereNull('ended_at')->pluck('id', 'essential_id');
        EnterpriseEssential::query()->getModel()->newCollection(array_values($its->things))->load('bearsSaidBy:id,name');

        return [
            'things' => array_map(static fn (EnterpriseEssential $one): array => [
                'id' => (int) $one->id, 'lock_version' => $one->lock_version, 'kind' => $one->kind, 'kind_title' => self::say('kinds.'.$one->kind), 'name' => Depends::named($one), 'is_usual_work' => str_starts_with($one->key, 'work:'),
                'state' => $one->state, 'told_by' => $one->told_by, 'weight' => $one->weight, 'weight_title' => $one->weight === null ? null : self::say('weights.'.$one->weight),
                'share' => $one->share === null ? null : HowMuch::shown($one, $has), 'share_of' => $one->share_of, 'share_of_title' => $one->share_of === null ? null : self::say('shares_of.'.$one->share_of), 'share_to' => $one->share_to?->toDateString(),
                'bears_minutes' => $one->bears_minutes, 'bears_said_by' => $one->bearsSaidBy?->name, 'note' => $one->note, 'risk' => $one->legal_risk_id === null || ! $has(Permissions::LEGAL_VIEW) ? null : RecordPage::about((new LegalRisk)->forceFill(['id' => $one->legal_risk_id])), 'has_risk' => $one->legal_risk_id !== null,
                'plan' => isset($plans[$one->id]) ? (int) $plans[$one->id] : null, 'is_single' => isset($single[$one->id]), 'weak' => $weak[$one->id] ?? [], 'hangs' => array_map(static fn (int $id): array => ['id' => $id, 'name' => Depends::named($its->things[$id])], array_keys($its->web->hangsOn((int) $one->id))),
            ], array_values($its->things)),
            'ties' => array_map(static fn (EnterpriseDependency $one): array => [
                'id' => (int) $one->id, 'lock_version' => $one->lock_version, 'thing' => (int) $one->essential_id, 'on' => (int) $one->on_essential_id, 'how' => $one->how, 'state' => $one->state, 'readiness' => $one->readiness,
                'readiness_title' => $one->readiness === null ? null : self::say('readiness.'.$one->readiness), 'because' => $one->because,
            ], $its->ties),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function plans(LegalEntity $company): array
    {
        $today = $this->clock->today($company)->toDateString();

        return EnterpriseRecoveryPlan::query()->where('legal_entity_id', $company->id)->with(['essential', 'owner:id,name', 'versions.exercises'])->orderByRaw('ended_at is not null')->orderBy('name')->orderBy('id')->get()
            ->map(static fn (EnterpriseRecoveryPlan $one): array => self::head($one, $today))->all();
    }

    /** @return array<string, mixed>|null */
    public function plan(LegalEntity $company, int $plan, User $reader): ?array
    {
        $its = EnterpriseRecoveryPlan::query()->where('legal_entity_id', $company->id)->with(['essential', 'owner:id,name', 'endedBy:id,name', 'versions.exercises.recordedBy:id,name', 'versions.exercises.decidedBy:id,name', 'versions.writtenBy:id,name', 'versions.decidedBy:id,name', 'versions.approval'])->find($plan);

        if ($its === null) {
            return null;
        }

        $today = $this->clock->today($company)->toDateString();
        $its->versions->each(static fn (EnterpriseRecoveryPlanVersion $one) => $one->setRelation('plan', $its));

        return self::head($its, $today) + [
            'today' => $today, 'essential_id' => (int) $its->essential_id, 'owner_id' => (int) $its->owner_id, 'ended_by' => $its->endedBy?->name, 'ended_why' => $its->ended_why,
            'versions' => $its->versions->map(static fn (EnterpriseRecoveryPlanVersion $one): array => [
                'id' => (int) $one->id, 'version' => $one->version, 'lock_version' => $one->lock_version, 'standing' => $one->standingOn($today), 'standing_title' => self::say('standing.'.$one->standingOn($today)),
                'says' => $one->says, 'steps' => $one->steps, 'papers' => Papers::named((int) $one->legal_entity_id, $one->papers, $reader), 'because' => $one->because, 'back_within_minutes' => $one->back_within_minutes, 'loses_at_most_minutes' => $one->loses_at_most_minutes,
                'from' => $one->from_day?->toDateString(), 'to' => $one->to_day?->toDateString(), 'review_on' => $one->review_on?->toDateString(), 'written_by' => $one->writtenBy?->name, 'decided_by' => $one->decidedBy?->name,
                'approval' => $one->state === $one::WAITING && $one->approval !== null ? ['id' => (int) $one->approval_id, 'may_decide' => Versions::isReadBy($one, $reader) && app(ApprovalGate::class)->mayAnswer($reader, $one->approval)] : null,
            ])->all(),
            'exercises' => $its->versions->flatMap(static fn (EnterpriseRecoveryPlanVersion $one) => $one->exercises->map(static fn (EnterpriseExercise $played): array => self::exercise($played, $one, $its, $reader)))->sortByDesc('on_day')->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function head(EnterpriseRecoveryPlan $its, string $today): array
    {
        $now = $its->versions->first(static fn (EnterpriseRecoveryPlanVersion $one): bool => $one->standingOn($today) === EnterpriseRecoveryPlanVersion::IN_FORCE);
        $last = $its->versions->flatMap->exercises->sortByDesc('on_day')->first();
        $tried = $now?->exercises->first();

        return [
            'id' => (int) $its->id, 'name' => $its->name, 'for' => Depends::named($its->essential), 'owner' => $its->owner?->name, 'is_over' => $its->ended_at !== null,
            'version' => $now?->version, 'has_draft' => $its->versions->contains('state', EnterpriseRecoveryPlanVersion::DRAFT), 'waits' => $its->versions->contains('state', EnterpriseRecoveryPlanVersion::WAITING),
            'back_within_minutes' => $now?->back_within_minutes, 'loses_at_most_minutes' => $now?->loses_at_most_minutes, 'review_on' => $now?->review_on->toDateString(), 'is_due' => $now !== null && $now->review_on->toDateString() <= $today,
            'last_tried' => $last?->on_day->toDateString(), 'last_outcome' => $last === null ? null : self::say('outcomes.'.$last->outcome), 'is_tried' => $tried !== null,
            'state' => self::state($its, $now, $tried !== null, $today), 'state_title' => self::say('plan_states.'.self::state($its, $now, $tried !== null, $today)),
        ];
    }

    /** What to say of a plan in one word. One in force that nobody tried is told as that: it is a paper and no proof. */
    public static function state(EnterpriseRecoveryPlan $its, ?EnterpriseRecoveryPlanVersion $now, bool $isTried, string $today): string
    {
        return match (true) {
            $its->ended_at !== null => 'over',
            $now === null => 'not_agreed',
            $now->review_on->toDateString() <= $today => 'due',
            ! $isTried => 'never_tried',
            default => 'tried',
        };
    }

    /** @return array<string, mixed> */
    private static function exercise(EnterpriseExercise $one, EnterpriseRecoveryPlanVersion $version, EnterpriseRecoveryPlan $plan, User $reader): array
    {
        return [
            'id' => (int) $one->id, 'version' => $version->version, 'on_day' => $one->on_day->toDateString(), 'kind' => $one->kind, 'kind_title' => self::say('exercise_kinds.'.$one->kind), 'outcome' => $one->outcome, 'outcome_title' => self::say('outcomes.'.$one->outcome),
            'played' => $one->played, 'found' => $one->found, 'follows' => $one->follows, 'took_minutes' => $one->took_minutes, 'papers' => Papers::named((int) $one->legal_entity_id, $one->papers, $reader), 'recorded_by' => $one->recordedBy?->name,
            'decision' => $one->decision, 'decided_by' => $one->decidedBy?->name, 'may_decide' => $one->decided_at === null && ((int) $plan->owner_id === (int) $reader->id || $reader->actsAsOwner()),
        ];
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_keep.'.$what);
    }
}
