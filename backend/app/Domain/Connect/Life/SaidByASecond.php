<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\ConnectChange;
use App\Models\User;

/** What follows once a second person said yes or no to what asking an account may cost. A yes is given to the sum that was shown. */
final readonly class SaidByASecond implements DecisionRule, HearsWhenDropped, HoldsItsRecord
{
    public function __construct(private AuditLogger $audit) {}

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

        return $account !== null && ! $account->isOver() && hash_equals((string) $request->payload_digest, ApprovalDigest::of(self::whatIsAsked($budget, $account))) ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $budget = $this->about($decided);

        if ($budget?->state !== ConnectBudget::PROPOSED) {
            return;
        }

        if ($decided->status !== Approval::APPROVED) {
            $budget->update(['state' => ConnectBudget::REFUSED]);

            return;
        }

        ConnectBudget::query()->where('connect_account_id', $budget->connect_account_id)->where('state', ConnectBudget::APPROVED)->update(['state' => ConnectBudget::ENDED, 'ended_at' => now(), 'ended_by' => $by->id]);
        $budget->update(['state' => ConnectBudget::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
        $account = ConnectAccount::query()->findOrFail($budget->connect_account_id);
        $sum = ['amount' => $budget->amount, 'currency' => trim($budget->currency)];
        // The state of the account stays as it is. A line about it is all that is written, and this is no way to a provider.
        ConnectChange::query()->create(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'what' => 'budget_approved', 'state_before' => $account->state, 'state_after' => $account->state, 'facts' => $sum, 'by' => $by->id, 'at' => now()]);
        $this->audit->log('enterprise.account.budget_approved', $account, context: [...$sum, 'version' => $budget->version, 'approval' => $decided->id], actor: $by);
    }

    /** @return array<string, mixed> what a second person says yes to */
    public static function whatIsAsked(ConnectBudget $budget, ConnectAccount $account): array
    {
        return ['title' => $account->name, 'provider' => $account->provider, 'budget' => (int) $budget->id, 'version' => (int) $budget->version, 'amount' => $budget->amount, 'currency' => trim($budget->currency), 'why' => $budget->why];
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
