<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Ties;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Reconciled\CaseDesk;
use App\Domain\Enterprise\Reconciled\MoneySaid;
use App\Domain\Fabric\Reconcile\SaidByASecond;
use App\Domain\Fabric\Reconcile\ToleranceDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Ties\AnswerRequest;
use App\Http\Requests\Enterprise\Ties\ProposeToleranceRequest;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Models\Approval;
use App\Models\FabricCase;
use App\Models\FabricCaseRule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What difference a company lets pass, and the answer of the second person to it, to a tie and to a case. */
final class TolerancesController extends Controller
{
    use AnswersOrSaysWhyNot;

    /** As many requests as one can look through. */
    private const AT_MOST = 50;

    public function __construct(private readonly EnterpriseScope $scope, private readonly ToleranceDesk $tolerances, private readonly CaseDesk $desk, private readonly ApprovalGate $gate) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $rules = FabricCaseRule::query()->where('legal_entity_id', $company)->with(['proposedBy' => static fn ($by) => $by->withTrashed(), 'approvedBy' => static fn ($by) => $by->withTrashed()])->orderByDesc('version')->get()->groupBy('kind');
        $waiting = Approval::query()->pending()->whereIn('operation', SaidByASecond::OPERATIONS)->where('legal_entity_id', $company)->lazyById(self::AT_MOST)->filter(fn (Approval $one): bool => $this->desk->isToldTo($request->user(), $one))->take(self::AT_MOST)->collect();

        return response()->json(['data' => [
            'rules' => array_map(fn (string $kind): array => MoneySaid::word('kinds', $kind) + [
                'now' => $this->told($rules->get($kind)?->firstWhere('state', FabricCaseRule::APPROVED)), 'proposed' => $this->told($rules->get($kind)?->firstWhere('state', FabricCaseRule::PROPOSED)), 'versions' => $rules->get($kind)?->count() ?? 0,
            ], [FabricCaseRule::BY_HAND, ...FabricCase::KINDS]),
            'requests' => $waiting->map(fn (Approval $one): array => $this->desk->requestTold($request->user(), $one) + ['case' => $one->subject_type === 'fabric_cases' ? (int) $one->subject_id : null, 'about' => MoneySaid::word($one->subject_type === 'fabric_ties' ? 'pairs' : 'kinds', (string) $one->payload['title']), 'amount' => MoneySaid::amount($one->payload['difference'] ?? $one->payload['amount'] ?? null, $one->payload['currency'] ?? null)])->values()->all(),
        ]]);
    }

    public function propose(ProposeToleranceRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => (array) $this->told($this->tolerances->propose((int) $this->scope->company()->id, $request->validated('kind'), (string) $request->validated('amount'), $request->validated('currency'), $request->validated('percent') === null ? null : (string) $request->validated('percent'), $request->validated('why'), $request->user())), 201);
    }

    public function approve(AnswerRequest $request, int $entity, Approval $approval): JsonResponse
    {
        return $this->answer($request, $approval, fn (User $by): array => $this->gate->approve((int) $approval->id, $by, $request->validated('seen_digest'), $request->validated('note')));
    }

    public function refuse(AnswerRequest $request, int $entity, Approval $approval): JsonResponse
    {
        return $this->answer($request, $approval, fn (User $by): array => $this->gate->reject((int) $approval->id, $by, $request->validated('seen_digest'), $request->validated('note')));
    }

    /** @param  callable(User): array{0: ?Approval, 1: list<string>}  $says */
    private function answer(AnswerRequest $request, Approval $approval, callable $says): JsonResponse
    {
        if ((int) $approval->legal_entity_id !== (int) $this->scope->company()->id || ! in_array($approval->operation, SaidByASecond::OPERATIONS, true) || ! $this->desk->isToldTo($request->user(), $approval)) {
            return Refusal::notFound('enterprise_ties', 'no_such_request');
        }

        [$row, $problems] = $says($request->user());

        return $row === null ? GateWords::refusal($problems, 'enterprise_ties', $request->validated('seen_digest'), $approval) : response()->json(['data' => $this->desk->requestTold($request->user(), $row)]);
    }

    /** @return ?array<string, mixed> */
    private function told(?FabricCaseRule $rule): ?array
    {
        return $rule === null ? null : [
            'version' => (int) $rule->version, 'amount' => MoneySaid::amount($rule->amount, $rule->currency), 'percent' => $rule->percent === null ? null : rtrim(rtrim((string) $rule->percent, '0'), '.'), 'why' => $rule->why,
            'by' => $rule->proposedBy?->name, 'approved_by' => $rule->approvedBy?->name, 'since' => $rule->approved_at?->toIso8601String(),
        ];
    }
}
