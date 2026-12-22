<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\DecisionDesk;
use App\Domain\Legal\Guardrails\FindingKind;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailPreview;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Guardrails\PolicyReader;
use App\Domain\Legal\Guardrails\UnitReader;
use App\Http\Controllers\Controller;
use App\Http\Guardrails\GuardrailPresenter;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailRelease;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * What the guardrails do about one entity, what is waiting for somebody, and what was decided.
 *
 * Reads only. A decision is answered from the trace that was stored with it, so a policy edited
 * since does not change what this says about last month.
 */
final class GuardrailController extends Controller
{
    /** How far back a count on these screens goes. */
    private const DAYS = 30;

    /** @var list<string> What the presenter reads off a decision, loaded with it. */
    private const PEOPLE = [
        'actor:id,name', 'policyVersion', 'releases.granter:id,name', 'releases.holder:id,name', 'releases.revoker:id,name',
    ];

    public function __construct(
        private readonly GuardrailPresenter $present,
        private readonly UnitReader $units,
    ) {}

    /** Every word the screens use, the operations there are, and what a policy may say. */
    public function vocabulary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'words' => GuardrailVocabulary::words(),
                'operations' => GuardrailVocabulary::operations(),
                'behaviours_allowed' => GuardrailVocabulary::allowedBehaviours(),
                'longest_release_hours' => [
                    LegalGuardrailRelease::OVERRIDE => DecisionDesk::longest(LegalGuardrailRelease::OVERRIDE),
                    LegalGuardrailRelease::CORRECTION => DecisionDesk::longest(LegalGuardrailRelease::CORRECTION),
                    LegalGuardrailRelease::EMERGENCY => DecisionDesk::longest(LegalGuardrailRelease::EMERGENCY),
                ],
            ],
            'meta' => ['sentences' => GuardrailVocabulary::sentences()],
        ]);
    }

    /**
     * What each operation would meet for this entity if somebody tried it now, and why.
     *
     * Asked of the same evaluator the operations themselves meet. A company of the entity that a
     * policy treats differently gets its own line.
     */
    public function standing(LegalEntity $entity, GuardrailPreview $preview, PolicyReader $policies): JsonResponse
    {
        $id = (int) $entity->id;
        $answers = $preview->rightNow([], [$id]);
        $counts = $this->countsFor($id);
        $operations = [];

        foreach (GuardedOperation::keys() as $operation) {
            $operations[] = [
                'operation' => $operation,
                'answers' => array_values(array_map(
                    fn (array $answer): array => $this->present->answer($answer['operation'], $answer['unit'], $answer['assessment']),
                    array_filter($answers, static fn (array $answer): bool => $answer['operation'] === $operation),
                )),
                'decided' => $counts[$operation] ?? array_fill_keys(LegalGuardrailDecision::EFFECTS, 0),
            ];
        }

        return response()->json([
            'data' => [
                'entity' => $this->present->entity($id),
                'operations' => $operations,
                'waiting' => $this->waiting()->where('legal_entity_id', $id)->count(),
                'policies_not_applied' => array_map(
                    static fn (array $left): array => ['reason' => GuardrailVocabulary::problem($left['reason'])] + $left,
                    $policies->inForce($entity->linkedCompanyIds(), [$id])['unrunnable'],
                ),
            ],
            'meta' => ['as_of' => now()->toIso8601String(), 'days' => self::DAYS],
        ]);
    }

    /**
     * Operations somebody is waiting to be allowed, oldest first.
     *
     * Across everything the reader has selected and not one entity, because a person who may
     * release them needs one list and not one per company.
     */
    public function holds(Request $request, ApprovalGate $gate, CompanyContext $companies): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $held = $this->waiting()->with(self::PEOPLE)->orderBy('decided_at')->limit(200)->get();
        $ids = $held->modelKeys();

        $approvals = Approval::query()
            ->pending()
            ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
            ->where('subject_type', '=', LegalGuardrailDecision::SUBJECT_TYPE)
            ->whereIn('subject_id', $ids)
            ->with(['requester:id,name', 'decider:id,name'])
            ->get()
            ->keyBy('subject_id');

        $escalated = $this->putInFrontOfMore($ids);
        $mayDecide = $gate->mayDecide($user, ApprovalOperation::GUARDRAIL_RELEASE);

        return response()->json([
            'data' => $held->map(function (LegalGuardrailDecision $decision) use ($approvals, $escalated, $mayDecide, $user): array {
                /** @var Approval|null $approval */
                $approval = $approvals->get($decision->id);

                return $this->present->decision($decision)
                    + self::answerable($decision, $approval, $mayDecide, $user)
                    + self::nextStep($decision, $escalated);
            })->values()->all(),
            'meta' => [
                'as_of' => now()->toIso8601String(),
                'may_decide' => $mayDecide,
                'companies_without_an_entity' => $this->unmatched($companies->ids()),
            ],
        ]);
    }

    /** What was decided, newest first. */
    public function decisions(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'entity' => ['sometimes', 'integer', 'min:1'],
            'operation' => ['sometimes', Rule::in(GuardedOperation::keys())],
            'effect' => ['sometimes', Rule::in(LegalGuardrailDecision::EFFECTS)],
            'finding' => ['sometimes', Rule::in(FindingKind::DECIDED)],
            'policy' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = LegalGuardrailDecision::query()
            ->when(isset($asked['entity']), fn ($q) => $q->where('legal_entity_id', $asked['entity']))
            ->when(isset($asked['operation']), fn ($q) => $q->where('operation', $asked['operation']))
            ->when(isset($asked['effect']), fn ($q) => $q->where('effect', $asked['effect']))
            ->when(isset($asked['finding']), fn ($q) => $q->where('finding', $asked['finding']))
            ->when(isset($asked['policy']), fn ($q) => $q->whereHas(
                'policyVersion', fn ($version) => $version->where('legal_guardrail_policy_id', $asked['policy']),
            ))
            // The moments are in UTC, and the days asked for are the reader's own.
            ->when(isset($asked['from']), fn ($q) => $q->where('decided_at', '>=', BusinessTime::dayStart($asked['from'])))
            ->when(isset($asked['to']), fn ($q) => $q->where('decided_at', '<', BusinessTime::dayStart($asked['to'])->addDay()))
            ->with(self::PEOPLE)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->paginate((int) ($asked['per_page'] ?? 25));

        return response()->json([
            'data' => array_map(fn (LegalGuardrailDecision $row): array => $this->present->decision($row), $page->items()),
            'meta' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'as_of' => now()->toIso8601String(),
            ],
        ]);
    }

    /** One decision, with the whole of how it was reached and what became of it. */
    public function decision(Request $request, LegalGuardrailDecision $decision, ApprovalGate $gate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $decision->load(self::PEOPLE);

        $approvals = Approval::query()
            ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
            ->forSubject(LegalGuardrailDecision::SUBJECT_TYPE, (int) $decision->id)
            ->with(['requester:id,name', 'decider:id,name'])
            ->orderBy('id')
            ->get();
        $waiting = $decision->releases->isEmpty() ? $approvals->firstWhere('status', Approval::PENDING) : null;

        return response()->json([
            'data' => $this->present->decision($decision) + [
                'trace' => $this->present->trace($decision),
                'approvals' => $approvals->map(static fn (Approval $row): array => GuardrailPresenter::approval($row))->all(),
            ] + self::answerable(
                $decision,
                $approvals->firstWhere('status', Approval::PENDING),
                $gate->mayDecide($user, ApprovalOperation::GUARDRAIL_RELEASE) && $decision->stoppedTheOperation(),
                $user,
            ) + ($waiting === null
                ? ['escalates_at' => null, 'escalated' => false]
                : self::nextStep($decision, $this->putInFrontOfMore([(int) $decision->id]))),
            'meta' => ['as_of' => now()->toIso8601String()],
        ]);
    }

    /**
     * What this reader may answer, wherever they meet the operation: in the list, or on its own page
     * from a notice about it.
     *
     * @return array{asked: array<string, mixed>|null, may: array<string, bool>}
     */
    private static function answerable(LegalGuardrailDecision $decision, ?Approval $approval, bool $mayDecide, User $user): array
    {
        $own = (int) $decision->actor_id === (int) $user->id;
        // The owner may answer their own, and the record says so.
        $mayAnswer = $mayDecide && (! $own || $user->is_owner);

        return [
            'asked' => $approval === null ? null : [
                'approval_id' => (int) $approval->id,
                // Sent back with the answer, so that what was agreed to is what was shown.
                'seen_digest' => (string) $approval->payload_digest,
                'asked_at' => $approval->requested_at?->toIso8601String(),
            ],
            'may' => [
                // Once, for exactly this request. Never one's own.
                'release' => $mayDecide && $approval !== null && ! $own,
                'override' => $mayAnswer && $decision->actor_id !== null,
                'correct' => $mayAnswer,
                'emergency' => $mayAnswer && $decision->actor_id !== null
                    && in_array($decision->finding, [FindingKind::ENGINE_UNAVAILABLE, FindingKind::RULE_STALE, FindingKind::INTEGRATION_UNAVAILABLE], true),
                'own' => $own,
            ],
        ];
    }

    /**
     * The task that put each of these in front of more people, by decision.
     *
     * @param  list<int>  $decisionIds
     * @return Collection<int, int>
     */
    private function putInFrontOfMore(array $decisionIds): Collection
    {
        return Task::query()
            ->where('kind', Task::GUARDRAIL_ESCALATION)
            ->where('subject_type', '=', (new LegalGuardrailDecision)->getMorphClass())
            ->whereIn('subject_id', $decisionIds)
            ->pluck('id', 'subject_id');
    }

    /**
     * What becomes of an operation that waits if nobody answers it.
     *
     * @param  Collection<int, int>  $escalated
     * @return array{escalates_at: string|null, escalated: bool}
     */
    private static function nextStep(LegalGuardrailDecision $decision, Collection $escalated): array
    {
        $hours = $decision->policyVersion?->escalate_after_hours;

        return [
            'escalates_at' => $hours === null ? null : $decision->decided_at?->addHours($hours)->toIso8601String(),
            'escalated' => $escalated->has($decision->id),
        ];
    }

    /**
     * Held, and nobody has answered yet.
     *
     * @return Builder<LegalGuardrailDecision>
     */
    private function waiting(): Builder
    {
        return LegalGuardrailDecision::query()
            ->where('effect', LegalGuardrailDecision::HELD)
            ->whereDoesntHave('releases')
            ->whereIn('legal_guardrail_decisions.id', Approval::query()
                ->pending()
                ->forOperation(ApprovalOperation::GUARDRAIL_RELEASE)
                ->where('subject_type', '=', LegalGuardrailDecision::SUBJECT_TYPE)
                ->select('subject_id'));
    }

    /** @return array<string, array<string, int>> */
    private function countsFor(int $legalEntityId): array
    {
        $counts = [];

        $rows = LegalGuardrailDecision::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('decided_at', '>=', now()->subDays(self::DAYS))
            ->selectRaw('operation, effect, count(*) as n')
            ->groupBy('operation', 'effect')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $counts[(string) $row->operation] ??= array_fill_keys(LegalGuardrailDecision::EFFECTS, 0);
            $counts[(string) $row->operation][(string) $row->effect] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * Selected companies matched to no legal entity. Their registers cannot be read, and an empty
     * list for them would look like a clean one.
     *
     * @param  list<int>  $companyIds
     * @return list<array{id: int, name: string, name_ar: string}>
     */
    private function unmatched(array $companyIds): array
    {
        $alone = [];

        foreach ($this->units->of($companyIds, []) as $unit) {
            if ($unit->legalEntityId === null) {
                $alone = [...$alone, ...$unit->companyIds];
            }
        }

        return $this->present->companiesOf($alone)['companies'];
    }
}
