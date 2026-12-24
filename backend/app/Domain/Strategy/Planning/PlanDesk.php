<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyAnalysis;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * How a plan comes about: a draft is begun, written on, handed in and answered. The version in force is never
 * written on. Whoever wants another strategy writes a draft on it, says what changed, and somebody who may
 * approves exactly what they read.
 */
final readonly class PlanDesk
{
    public const TABLE = 'strategy_plan_versions';

    public function __construct(
        private PlanWriting $writing, private PlanStanding $standing, private ApprovalGate $gate, private LawUnderAPlan $law, private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $says  the frame of the first draft and any of its parts
     * @param  array<string, mixed>|null  $question
     * @param  list<array<string, mixed>>  $steps
     * @return array{0: StrategyPlanVersion|null, 1: list<string>}
     */
    public function begin(Knowledge $who, array $says, User $by, ?StrategyPlan $insteadOf = null, ?array $question = null, array $steps = []): array
    {
        return $this->whole(function () use ($who, $says, $by, $insteadOf, $question, $steps): array {
            $plan = StrategyPlan::query()->create([
                'legal_entity_id' => $who->company->id, 'name' => $says['name'], 'started_by' => $by->id, 'question' => $question,
                // Every other way hangs on the first one, so that they are one family.
                'instead_of_id' => $insteadOf === null ? null : ($insteadOf->instead_of_id ?? $insteadOf->id),
            ]);
            $draft = StrategyPlanVersion::query()->create([
                'legal_entity_id' => $who->company->id, 'strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => $question === null ? StrategyPlanVersion::BY_A_PERSON : StrategyPlanVersion::FROM_A_QUESTION,
                'name' => $says['name'], 'language' => $says['language'], 'made_by' => $by->id, 'writers' => [(int) $by->id], 'steps' => $steps, 'profile_version_id' => $who->versionId,
            ])->refresh();
            $source = $insteadOf === null || isset($says['objectives']) ? null : $insteadOf->versions()->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->first();

            if ($source !== null) {
                $draft->fill([...self::carried($source), 'name' => $says['name'], 'language' => $says['language']])->save();
                PlanWriting::copy($source, $draft);
            }

            $problems = $this->writing->write($who, $draft, $says, $by);

            if ($problems !== []) {
                return [null, $problems];
            }

            $draft->save();
            $this->audit->log('strategy.plan.begun', $plan, ['version' => 1, 'from_a_question' => $question !== null], actor: $by);

            return [$draft, []];
        });
    }

    /**
     * A draft on what is in force, or on the last version there was.
     *
     * @param  array<string, mixed>  $with  what the draft says from the start: origin, reasons, assumptions, because, trade_off
     * @return array{0: StrategyPlanVersion|null, 1: list<string>}
     */
    public function draft(Knowledge $who, StrategyPlan $plan, ?StrategyPlanVersion $on, ?User $by, array $with = []): array
    {
        return $this->whole(function () use ($who, $plan, $on, $by, $with): array {
            $plan = StrategyPlan::query()->whateverItNeeds()->lockForUpdate()->findOrFail($plan->id);
            $on ??= $plan->inForce()->whateverItNeeds()->first() ?? $plan->versions()->whateverItNeeds()->orderByDesc('version')->firstOrFail();

            if ($plan->state === StrategyPlan::ENDED) {
                return [null, ['plan_is_over']];
            }

            $draft = new StrategyPlanVersion;
            $draft->forceFill([
                ...self::carried($on), 'legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'version' => (int) $plan->versions()->whateverItNeeds()->max('version') + 1,
                'origin' => StrategyPlanVersion::BY_A_PERSON, 'written_on_id' => $on->id, 'made_by' => $by?->id, 'writers' => $by === null ? [] : [(int) $by->id], 'profile_version_id' => $who->versionId, ...$with,
            ])->save();
            PlanWriting::copy($on, $draft);
            $this->audit->log('strategy.plan.drafted', $plan, ['version' => $draft->version, 'written_on' => $on->version, 'origin' => $draft->origin], actor: $by);

            return [$draft, []];
        });
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  int  $revision  the one the writer read
     * @return list<string>
     */
    public function save(Knowledge $who, StrategyPlanVersion $draft, array $says, int $revision, User $by): array
    {
        return $this->whole(function () use ($who, $draft, $says, $revision, $by): array {
            $draft = StrategyPlanVersion::query()->lockForUpdate()->findOrFail($draft->id);
            $stop = match (true) {
                $draft->state !== StrategyPlanVersion::DRAFT => 'not_a_draft',
                $draft->revision !== $revision => 'somebody_wrote_meanwhile',
                default => null,
            };

            if ($stop !== null) {
                return [null, [$stop]];
            }

            $problems = $this->writing->write($who, $draft, $says, $by);

            if ($problems !== []) {
                return [null, $problems];
            }

            $draft->fill(['revision' => $revision + 1, 'writers' => array_values(array_unique([...$draft->writers, (int) $by->id])), 'profile_version_id' => $who->versionId])->save();
            $draft->version === 1 && $draft->plan()->update(['name' => $draft->name]);
            $this->audit->log('strategy.plan.written', $draft->plan, ['version' => $draft->version, 'parts' => array_keys($says)], actor: $by);

            return [$draft, []];
        })[1];
    }

    /** @return list<string> */
    public function leave(StrategyPlanVersion $draft, User $by): array
    {
        return $this->whole(function () use ($draft, $by): array {
            $draft = StrategyPlanVersion::query()->lockForUpdate()->findOrFail($draft->id);

            if ($draft->state !== StrategyPlanVersion::DRAFT) {
                return [null, ['not_a_draft']];
            }

            $draft->update(['state' => StrategyPlanVersion::LEFT, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit->log('strategy.plan.draft_left', $draft->plan, ['version' => $draft->version], actor: $by);

            return [$draft, []];
        })[1];
    }

    /**
     * Hand a draft in. From here on it says what it says, with the analyses it stands on and a mark of the law
     * it was written against.
     *
     * @return list<string>
     */
    public function submit(Knowledge $who, StrategyPlanVersion $draft, int $revision, User $by): array
    {
        return $this->whole(function () use ($who, $draft, $revision, $by): array {
            $plan = StrategyPlan::query()->lockForUpdate()->findOrFail($draft->strategy_plan_id);
            $draft = StrategyPlanVersion::query()->lockForUpdate()->findOrFail($draft->id);
            $problems = array_values(array_filter([
                $draft->state !== StrategyPlanVersion::DRAFT ? 'not_a_draft' : null,
                $draft->revision !== $revision ? 'somebody_wrote_meanwhile' : null,
                $plan->state === StrategyPlan::ENDED ? 'plan_is_over' : null,
                $plan->versions()->whateverItNeeds()->where('state', StrategyPlanVersion::WAITING)->exists() ? 'another_waits' : null,
                ...$this->standing->whyNotHandedIn($who, $plan, $draft),
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $draft->fill(['analyses' => $this->analysesOf($plan), 'law_marks' => $this->law->marks($who, $draft), 'submitted_by' => $by->id, 'submitted_at' => now()])->save();
            $draft->refresh()->fill(['digest' => PlanDigest::of($draft), 'state' => StrategyPlanVersion::WAITING])->save();
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::STRATEGY_PLAN_APPROVE, $by, app(PlanApproval::class)->whatIsApproved($draft)->payload(), legalEntityId: (int) $draft->legal_entity_id,
                subjectType: self::TABLE, subjectId: (int) $draft->id, subjectVersion: (string) $draft->version, note: $draft->because,
            );

            if ($request !== null) {
                $draft->update(['approval_id' => $request->id]);
                $this->audit->log('strategy.plan.handed_in', $plan, ['version' => $draft->version], actor: $by);
            }

            return [$draft, $request === null ? $problems : []];
        })[1];
    }

    /** @return list<string> */
    public function answer(StrategyPlanVersion $version, bool $yes, User $by, string $seenDigest, ?string $note = null): array
    {
        return match (true) {
            $version->state !== StrategyPlanVersion::WAITING || $version->approval_id === null => ['not_waiting'],
            $yes => $this->gate->approve((int) $version->approval_id, $by, $seenDigest, $note)[1],
            default => $this->gate->reject((int) $version->approval_id, $by, $seenDigest, $note)[1],
        };
    }

    /** @return list<string> */
    public function takeBack(StrategyPlanVersion $version, User $by): array
    {
        return $version->state !== StrategyPlanVersion::WAITING || $version->approval_id === null ? ['not_waiting'] : $this->gate->withdraw((int) $version->approval_id, $by)[1];
    }

    /**
     * A plan that is not followed any more, with why and what came of it. What it said stays readable.
     *
     * @return list<string>
     */
    public function end(StrategyPlan $plan, string $because, User $by): array
    {
        return $this->whole(function () use ($plan, $because, $by): array {
            $plan = StrategyPlan::query()->lockForUpdate()->findOrFail($plan->id);
            $problems = array_values(array_filter([
                $plan->state === StrategyPlan::ENDED ? 'plan_is_over' : null,
                $plan->versions()->whateverItNeeds()->where('state', StrategyPlanVersion::WAITING)->exists() ? 'another_waits' : null,
            ]));

            if ($problems === []) {
                $plan->update(['state' => StrategyPlan::ENDED, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because]);
                StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_id', $plan->id)->where('state', StrategyPlanReview::OPEN)->update(['state' => StrategyPlanReview::SETTLED]);
                $this->audit->log('strategy.plan.ended', $plan, [], actor: $by);
            }

            return [$plan, $problems];
        })[1];
    }

    /** @return list<array{id: int, kind: string, items: list<int>}> the analyses as they stand now, by the points that are kept in them */
    private function analysesOf(StrategyPlan $plan): array
    {
        return StrategyAnalysis::query()->whateverItNeeds()->where('state', StrategyAnalysis::LIVE)
            ->where(static fn ($its) => $its->whereNull('strategy_plan_id')->orWhere('strategy_plan_id', $plan->id))
            ->with(['items' => static fn ($items) => $items->whateverItNeeds()->where('state', 'kept')->orderBy('id')])->orderBy('id')->get()
            ->map(static fn (StrategyAnalysis $one): array => ['id' => (int) $one->id, 'kind' => $one->kind, 'items' => $one->items->map(static fn ($item): int => (int) $item->id)->all()])->all();
    }

    /** @return array<string, mixed> what a new version takes over from another */
    private static function carried(StrategyPlanVersion $from): array
    {
        return $from->only(['name', 'language', 'summary', 'starts_on', 'ends_on', 'owner_id', 'countries', 'segment_keys', 'offer_keys', 'themes', 'assumptions', 'risks']);
    }

    /**
     * All of it or nothing: a refusal leaves no half of a plan behind.
     *
     * @param  \Closure(): array{0: mixed, 1: list<string>}  $work
     * @return array{0: mixed, 1: list<string>}
     */
    private function whole(\Closure $work): array
    {
        $problems = [];

        try {
            return DB::transaction(static function () use ($work, &$problems): array {
                [$record, $problems] = $work();

                return $problems === [] ? [$record, []] : throw new RuntimeException('taken back');
            });
        } catch (RuntimeException $e) {
            return $problems === [] ? throw $e : [null, array_values(array_unique($problems))];
        }
    }
}
