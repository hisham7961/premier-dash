<?php

declare(strict_types=1);

namespace App\Providers\Intelligence;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Intelligence\CashFlow\PlanningAssumptionLog;
use App\Models\Approval;
use App\Models\CashFlowAssumption;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money somebody plans for, decided where every other approval is.
 *
 * A plan is asked for the moment it is entered, and what is asked is all of it: who decides, decides on
 * that amount, that day and that name. It is in no statement before the answer. The page of the cash
 * forecast and the list of approvals answer the same request, so what follows from it is written here.
 */
final readonly class PlannedCashDecisions implements DecisionRule, HearsWhenDropped
{
    /** An approved plan taken out again. It is one person's act, as it was before, and no request's. */
    public const TAKEN_OUT = 'finance.planned_cash.withdrawn';

    public function __construct(
        private ApprovalGate $gate,
        private PlanningAssumptionLog $plans,
        private AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> everything a plan says that counts for anything */
    public static function asked(CashFlowAssumption $plan): array
    {
        return [
            'plan_id' => (int) $plan->id,
            'company_id' => (int) $plan->company_id,
            'direction' => (string) $plan->direction,
            'label' => (string) $plan->label,
            'amount' => (string) $plan->amount,
            'currency' => (string) $plan->currency,
            'expected_on' => $plan->expected_on->toDateString(),
            'pays_for' => $plan->pays_for,
            'note' => $plan->note,
        ];
    }

    /**
     * Ask for a plan nobody has asked for yet, in the name of whoever entered it.
     *
     * @param  User  $by  who asks where nobody is known to have entered it
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(int $planId, User $by): array
    {
        return DB::transaction(function () use ($planId, $by): array {
            // Two people coming to one plan at once are taken one after the other, and it is asked for once.
            $plan = CashFlowAssumption::query()->whereKey($planId)->lockForUpdate()->firstOrFail();
            $waiting = $this->waitingOn($plan);

            if ($waiting !== null) {
                return [$waiting, []];
            }

            [$request, $problems] = $this->gate->request(
                ApprovalOperation::PLANNED_CASH_APPROVE,
                $plan->createdBy ?? $by,
                self::asked($plan),
                companyId: (int) $plan->company_id,
                subjectType: CashFlowAssumption::class,
                subjectId: (int) $plan->id,
            );

            if ($request !== null) {
                $plan->forceFill(['approval_id' => $request->id])->save();
            }

            return [$request, $problems];
        });
    }

    /**
     * Approve a plan, refuse it, or take it back. Which of them it is still open to is the log's to say.
     *
     * @param  string|null  $seen  the fingerprint of what they had in front of them. Without it they decide on the plan as it is
     * @return array{0: list<string>, 1: ?Approval} why nothing was decided, and the request it would have answered
     */
    public function decide(CashFlowAssumption $plan, string $status, User $by, ?string $seen = null, ?string $note = null): array
    {
        $request = $plan->status === CashFlowAssumption::PROPOSED ? $this->waitingOn($plan) : null;

        if ($request === null && $status === CashFlowAssumption::WITHDRAWN) {
            return [$this->takeOut($plan, $by), null];
        }

        if ($request === null) {
            // Entered before a plan was asked for anywhere, or by something that did not ask.
            [$request, $problems] = $this->ask((int) $plan->id, $by);

            if ($request === null) {
                return [$problems, null];
            }
        }

        $id = (int) $request->id;
        $seen ??= ApprovalDigest::of(self::asked($plan));

        [, $problems] = match ($status) {
            CashFlowAssumption::APPROVED => $this->gate->approve($id, $by, $seen, $note),
            CashFlowAssumption::REJECTED => $this->gate->reject($id, $by, $seen, $note),
            default => $this->gate->withdraw($id, $by, $note),
        };

        return [$problems, $request];
    }

    /**
     * What waits for an answer at these companies, by the plan it is about.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, Approval>
     */
    public function waitingAt(array $companyIds): Collection
    {
        return Approval::query()->pending()->forOperation(ApprovalOperation::PLANNED_CASH_APPROVE)
            ->whereIn('company_id', $companyIds)->with('requester:id,name')->get()
            ->keyBy(static fn (Approval $one): int => (int) $one->subject_id);
    }

    /**
     * What whoever answered wrote beside the answer, by the plan it is about.
     *
     * @param  list<int>  $companyIds
     * @return array<int, string>
     */
    public function notesAt(array $companyIds): array
    {
        return Approval::query()->forOperation(ApprovalOperation::PLANNED_CASH_APPROVE)
            ->whereIn('company_id', $companyIds)->whereNotNull('decision_note')->orderBy('id')
            ->pluck('decision_note', 'subject_id')->all();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $plan = CashFlowAssumption::query()->where('company_id', $request->company_id)->find($request->subject_id);

        // Its figures never change on this platform. If they did elsewhere, it is not the plan that was asked about.
        return $decision !== Approval::APPROVED
            || ($plan?->status === CashFlowAssumption::PROPOSED && ApprovalDigest::matches(self::asked($plan), (string) $request->payload_digest))
            ? []
            : [WaitingChange::MOVED_SINCE];
    }

    public function decided(Approval $decided, User $by): void
    {
        $approved = $decided->isApproved();
        $kept = $this->plans->keep((int) $decided->subject_id, $approved ? CashFlowAssumption::APPROVED : CashFlowAssumption::REJECTED, $by);

        if ($approved && $kept) {
            // It is counted from now on, which is all that was asked.
            $this->gate->consume(ApprovalOperation::PLANNED_CASH_APPROVE, (int) $decided->id, $by, (array) $decided->payload, 'planned_cash:'.$decided->subject_id);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        if ($request->status === Approval::WITHDRAWN) {
            $this->plans->keep((int) $request->subject_id, CashFlowAssumption::WITHDRAWN, $by);
        }
    }

    private function waitingOn(CashFlowAssumption $plan): ?Approval
    {
        return $plan->approval_id === null ? null : Approval::query()->pending()->find($plan->approval_id);
    }

    /** @return list<string> */
    private function takeOut(CashFlowAssumption $plan, User $by): array
    {
        return DB::transaction(function () use ($plan, $by): array {
            if (! $this->plans->keep((int) $plan->id, CashFlowAssumption::WITHDRAWN, $by)) {
                return [WaitingChange::MOVED_SINCE];
            }

            $this->audit->log(self::TAKEN_OUT, $plan, context: ['approval_id' => $plan->approval_id], actor: $by, companyId: (int) $plan->company_id);

            return [];
        });
    }
}
