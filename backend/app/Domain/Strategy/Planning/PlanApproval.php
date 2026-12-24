<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Money\Money;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A yes to one version of a plan: exactly what somebody read, by its mark. */
final readonly class PlanApproval implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public function __construct(private CompanyKnowledge $knowledge, private PlanStanding $standing, private LawUnderAPlan $law, private Changes $changes) {}

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyPlanVersion::query()->whateverItNeeds()->when($lock, static fn ($versions) => $versions->lockForUpdate())->find($request->subject_id);
    }

    /** The same whoever reads it, because the yes is given to these very words. */
    public function whatIsApproved(Model $record): WhatIsApproved
    {
        $budget = PlanStanding::budget($record);

        return new WhatIsApproved(
            title: $record->name,
            version: $record->version,
            contentDigest: PlanDigest::of($record),
            budget: count($budget) === 1 ? $budget[0] : null,
            assumptions: [
                ...array_values(array_map(static fn (array $one): string => $one['text'], array_filter($record->assumptions, static fn (array $one): bool => ($one['needs'] ?? []) === []))),
                ...(count($budget) > 1 ? array_map(static fn (Money $one): string => $one->toResponseString().' '.$one->currency, $budget) : []),
            ],
            responsibleId: $record->owner_id === null ? null : (int) $record->owner_id,
            until: $record->ends_on?->toDateString(),
            scope: implode(', ', LawUnderAPlan::places($record)) ?: null,
        );
    }

    public function preparers(Model $record): array
    {
        return array_values(array_unique([...array_map(intval(...), $record->writers), (int) $record->submitted_by]));
    }

    public function objections(Model $record, User $by): array
    {
        $company = LegalEntity::query()->findOrFail($record->legal_entity_id);
        $who = $this->knowledge->of($company);

        return array_values(array_filter([
            $record->state !== StrategyPlanVersion::WAITING ? 'not_waiting' : null,
            // Nobody says yes to a part they were not shown.
            self::isShownWhole($record, $by) ? null : 'part_not_shown',
            array_any($this->law->asNobody($who, $record), static fn (LegalStanding $one): bool => $one->state === LegalStanding::BLOCKED) ? 'law_blocks_it' : null,
            ...array_intersect($this->standing->whyNotHandedIn($who, $record->plan()->whateverItNeeds()->firstOrFail(), $record), ['days_are_over', 'written_on_an_older_one']),
        ]));
    }

    public static function isShownWhole(StrategyPlanVersion $version, User $reader): bool
    {
        $lists = [...$version->assumptions, ...$version->reasons];
        $rows = $version->keyResults()->whateverItNeeds()->get()->concat($version->initiatives()->whateverItNeeds()->get())->map(static fn (Model $one): array => ['needs' => $one->needs])->all();

        return (! PlanStanding::statesMoney($version) || PlanStanding::showsMoney($reader, (int) $version->legal_entity_id))
            && count(Needed::for([...$lists, ...$rows], $reader, (int) $version->legal_entity_id)) === count($lists) + count($rows);
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $byThem = ['decided_by' => $by->id, 'decided_at' => now()];

        if ($decided->status !== Approval::APPROVED) {
            $record->update(['state' => StrategyPlanVersion::REFUSED, ...$byThem]);

            return;
        }

        $plan = StrategyPlan::query()->whateverItNeeds()->lockForUpdate()->findOrFail($record->strategy_plan_id);
        $plan->versions()->whateverItNeeds()->where('state', StrategyPlanVersion::IN_FORCE)->update(['state' => StrategyPlanVersion::REPLACED]);
        $record->update(['state' => StrategyPlanVersion::IN_FORCE, ...$byThem]);
        // Of several ways to one end one is followed.
        $first = $plan->instead_of_id ?? $plan->id;
        StrategyPlan::query()->whateverItNeeds()->where(static fn ($family) => $family->whereKey($first)->orWhere('instead_of_id', $first))
            ->whereKeyNot($plan->id)->where('state', StrategyPlan::IN_FORCE)->update(['state' => StrategyPlan::REPLACED]);
        $plan->update(['state' => StrategyPlan::IN_FORCE, 'in_force_version_id' => $record->id, 'name' => $record->name]);
        StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_id', $plan->id)->where('state', StrategyPlanReview::OPEN)->update(['state' => StrategyPlanReview::SETTLED]);
        $this->changes->tell(LegalEntity::query()->findOrFail($plan->legal_entity_id), new Change(Change::PLAN, now()->toImmutable(), 'strategy_plans', (int) $plan->id, ['approved']));
    }

    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->state === StrategyPlanVersion::WAITING && $record->update(['state' => StrategyPlanVersion::DRAFT, 'approval_id' => null, 'submitted_by' => null, 'submitted_at' => null, 'digest' => null]);
    }
}
