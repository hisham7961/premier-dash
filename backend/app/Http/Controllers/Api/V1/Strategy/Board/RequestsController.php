<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Access\MissingPermission;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Board\DecisionApproval;
use App\Domain\Strategy\Board\WhatChanged;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\AnswerRequestRequest;
use App\Http\Requests\Strategy\Board\ListRequestsRequest;
use App\Http\Requests\Strategy\Board\MaySayWhyRequest;
use App\Http\Resources\Strategy\BoardAnswer;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Http\Support\Requests\AboutABudget;
use App\Http\Support\Requests\RequestInWords;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\LegalEntity;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;

/**
 * The requests of the strategic center, for whoever decides them and may not open the legal center. They are
 * the rows of the one gate: the answer is given to the same gate, under the same rules, as anywhere else.
 */
final class RequestsController extends Controller
{
    /** Where each piece keeps its own words for what stands in the way. */
    private const WORDS = [
        ApprovalOperation::RESEARCH_BUDGET_APPROVE => 'strategy_spend',
        ApprovalOperation::STRATEGY_GUARDIAN_CHANGE => 'strategy_guard',
        ApprovalOperation::STRATEGY_REMEDY_APPROVE => 'strategy_guard',
        ApprovalOperation::STRATEGY_PLAN_APPROVE => 'strategy_plans',
        ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE => 'strategy_chances',
        ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE => 'strategy_core',
    ];

    private const PER_PAGE = 25;

    public function __construct(private readonly ApprovalGate $gate, private readonly RequestsWaiting $requests, private readonly RequestInWords $words) {}

    public function index(ListRequestsRequest $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        $found = RequestsWaiting::ofTheCenter($entity)->with(['requester', 'decider'])
            ->when($request->validated('status'), static fn ($all, string $status) => $all->where('status', $status))
            ->when($request->validated('operation'), static fn ($all, string $operation) => $all->where('operation', $operation))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('requested_at')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json([
            'data' => array_map(fn (Approval $one): array => $this->present($one, $reader), $found->items()),
            'meta' => [
                'total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage(),
                'operations' => array_map(static fn (string $one): array => ['key' => $one, 'name' => RequestsWaiting::operation($one)], ApprovalOperation::OF_STRATEGY),
            ],
        ]);
    }

    public function show(Request $request, LegalEntity $entity, Approval $approval): JsonResponse
    {
        return self::isOfTheCenter($approval, $entity) ? response()->json(['data' => $this->whole($approval, $request->user())]) : Refusal::notFound('strategy_board', 'no_such_request');
    }

    public function approve(AnswerRequestRequest $request, LegalEntity $entity, Approval $approval): JsonResponse
    {
        return $this->after($request, $entity, $approval, fn (User $by): array => $this->gate->approve((int) $approval->id, $by, $request->validated('seen_digest'), $request->validated('note')));
    }

    public function refuse(AnswerRequestRequest $request, LegalEntity $entity, Approval $approval): JsonResponse
    {
        return $this->after($request, $entity, $approval, fn (User $by): array => $this->gate->reject((int) $approval->id, $by, $request->validated('seen_digest'), $request->validated('note')));
    }

    public function withdraw(MaySayWhyRequest $request, LegalEntity $entity, Approval $approval): JsonResponse
    {
        return $this->after($request, $entity, $approval, fn (User $by): array => $this->gate->withdraw((int) $approval->id, $by, $request->validated('note')));
    }

    /** @param  callable(User): array{0: Approval|null, 1: list<string>}  $answer */
    private function after(Request $request, LegalEntity $entity, Approval $approval, callable $answer): JsonResponse
    {
        if (! self::isOfTheCenter($approval, $entity)) {
            return Refusal::notFound('strategy_board', 'no_such_request');
        }

        [$row, $problems] = $answer($request->user());

        if ($row === null) {
            $words = self::WORDS[$approval->operation] ?? 'strategy_board';

            return GateWords::refusal($problems, Lang::has($words.'.not_saved', 'en') ? $words : 'strategy_board', $request->input('seen_digest'), $approval);
        }

        return response()->json(['data' => $this->whole($row, $request->user())]);
    }

    /** A request of another company, or of another part of the product, is not there. */
    private static function isOfTheCenter(Approval $approval, LegalEntity $entity): bool
    {
        return (int) $approval->legal_entity_id === (int) $entity->id && in_array($approval->operation, ApprovalOperation::OF_STRATEGY, true);
    }

    private function mayRead(Approval $one, User $reader): bool
    {
        return ((int) $one->requested_by === (int) $reader->id || $this->gate->holdsItsPermission($reader, $one) || $this->gate->mayDecideThis($reader, $one)) && $this->requests->maySee($one, $reader);
    }

    /** @return array<string, mixed> */
    private function present(Approval $one, User $reader): array
    {
        $mayRead = $this->mayRead($one, $reader);
        $mayAnswer = $mayRead && $this->gate->mayAnswer($reader, $one);
        $why = $one->isPending() && ! $mayAnswer ? $this->gate->whyNotTheirs($reader, $one) : null;
        // A budget is signed in Arabic, whoever reads it.
        $title = $one->operation === ApprovalOperation::RESEARCH_BUDGET_APPROVE && $mayRead ? AboutABudget::title($one, (array) $one->payload) : null;

        return [
            'id' => (int) $one->id, 'operation' => $one->operation, 'operation_name' => RequestsWaiting::operation($one->operation), 'status' => $one->status, 'title' => $mayRead ? $title['en'] ?? $one->payload['title'] ?? null : null, 'title_ar' => $mayRead ? $title['ar'] ?? $one->payload['title'] ?? null : null, 'withheld' => ! $mayRead,
            'version' => $one->subject_version, 'digest' => $mayRead ? $one->payload_digest : null, 'requested_by' => BoardAnswer::person($one->requester), 'requested_at' => $one->requested_at?->toIso8601String(), 'request_note' => $mayRead ? $one->request_note : null,
            'decided_by' => BoardAnswer::person($one->decider), 'decided_at' => $one->decided_at?->toIso8601String(), 'decision_note' => $mayRead ? $one->decision_note : null,
            'expires_at' => $one->expires_at?->toIso8601String(), 'consumed_at' => $one->consumed_at?->toIso8601String(),
            'may_answer' => $mayAnswer, 'may_withdraw' => $one->isPending() && (int) $one->requested_by === (int) $reader->id,
            'why_not_yours' => $why === null ? null : (Refusal::notes([$why], 'strategy_board')[0] ?? null),
            'takes' => $one->isPending() && ! $mayAnswer && $why === null ? MissingPermission::field($this->gate->permissionMissingFor($reader, $one), $reader) : null,
            'link' => BoardPages::request((int) $one->id, (int) $one->legal_entity_id), 'record' => $mayRead ? $this->recordOf($one) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function whole(Approval $one, User $reader): array
    {
        $mayRead = $this->mayRead($one, $reader);
        $record = $mayRead ? $this->requests->recordOf($one) : null;

        return [
            ...$this->present($one, $reader),
            'asked' => $mayRead ? $this->words->of($one, (array) $one->payload, $reader) : null,
            'changed_since' => $record instanceof StrategyDecisionVersion && $one->isPending() ? self::changedSince($record, $reader) : null,
            'steps' => ApprovalEvent::query()->where('approval_id', $one->id)->with('actor')->orderBy('id')->get()->map(static fn (ApprovalEvent $step): array => [
                'action' => $step->action, 'from' => $step->from_status, 'to' => $step->to_status, 'by' => $step->actor?->name, 'at' => $step->occurred_at?->toIso8601String(),
                'note' => $mayRead && $step->action !== ApprovalEvent::REFUSED ? $step->note : null,
                'because' => $mayRead && $step->action === ApprovalEvent::REFUSED ? Refusal::notes(array_values(array_filter(explode(' ', (string) $step->note))), self::catalogueOf($one)) : [],
            ])->all(),
        ];
    }

    /** What would be told once somebody said yes, told before they do. @return array<string, mixed> */
    private static function changedSince(StrategyDecisionVersion $record, User $reader): array
    {
        $told = app(WhatChanged::class)->since(app(CompanyKnowledge::class)->of($record->legalEntity()->firstOrFail()), $record);

        return WhatChanged::toldTo($reader, (int) $record->legal_entity_id, $told);
    }

    private static function catalogueOf(Approval $one): string
    {
        $words = self::WORDS[$one->operation] ?? 'strategy_board';

        return Lang::has($words.'.not_saved', 'en') ? $words : 'strategy_board';
    }

    /** @return array{type: string, id: int, link: string}|null where it is opened, for a decision of the board */
    private function recordOf(Approval $one): ?array
    {
        if ($one->operation !== DecisionApproval::OPERATION) {
            return null;
        }

        $version = $this->requests->recordOf($one);

        return $version instanceof StrategyDecisionVersion ? ['type' => 'decision', 'id' => (int) $version->decision_id, 'link' => BoardPages::decision((int) $version->decision_id, (int) $version->legal_entity_id)] : null;
    }
}
