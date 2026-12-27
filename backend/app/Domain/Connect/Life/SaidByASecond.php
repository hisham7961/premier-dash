<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\User;

/** What follows once a second person said yes or no to what asking an account may cost. A yes is given to the sum that was shown. */
final readonly class SaidByASecond implements DecisionRule, HearsWhenDropped, HoldsItsRecord
{
    public function __construct(private Budgets $budgets) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        return $this->changedSince($request, $by, $decision);
    }

    public function hold(Approval $request): void
    {
        $budget = $this->about($request);
        // The account before its budget, as everybody else takes them.
        $budget === null || ConnectAccount::query()->whereKey($budget->connect_account_id)->lockForUpdate()->first();
        $this->about($request, true);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        if ($act !== Approval::APPROVED) {
            return [];
        }

        $budget = $this->about($request);
        $account = $budget?->state === ConnectBudget::PROPOSED ? ConnectAccount::query()->find($budget->connect_account_id) : null;

        return $account !== null && ! $account->isOver() && hash_equals((string) $request->payload_digest, ApprovalDigest::of(Budgets::whatIsAsked($budget, $account))) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $budget = $this->about($decided);
        $budget === null || $this->budgets->decided($budget, $decided->status === Approval::APPROVED, $by, $decided);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $budget = $this->about($request);
        $budget?->state === ConnectBudget::PROPOSED && $budget->update(['state' => ConnectBudget::REFUSED]);
    }

    private function about(Approval $request, bool $lock = false): ?ConnectBudget
    {
        return ConnectBudget::query()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($one) => $one->lockForUpdate())->find($request->subject_id);
    }
}
