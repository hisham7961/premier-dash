<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectBudget;
use App\Models\User;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * What asking an account may cost in a month of the calendar: somebody with the right says a sum and why, and it holds
 * once somebody else has approved it. How much of it is left is told by {@see Spending}.
 */
final readonly class Budgets
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $audit, private LegalEntityContext $entities, private AccountDesk $desk) {}

    /** A sum for a month in the currency the questions are billed in. It holds once somebody else has said yes to it. */
    public function propose(ConnectAccount $account, string $amount, string $why, User $by): ConnectBudget
    {
        $costs = $this->desk->manifestOf($account)->costs();
        $why = Reason::of($why);
        $costs !== null || throw NotSo::because('asking_is_free');
        isset($costs['each']) || throw NotSo::because('costs_without_a_price');
        $account->isOver() && throw NotSo::because('account_is_over');
        BigDecimal::of($amount)->isPositive() || throw NotSo::because('sum_unfit');

        return $this->inside($account, function () use ($account, $amount, $why, $costs, $by): ConnectBudget {
            $now = ConnectAccount::query()->lockForUpdate()->findOrFail($account->id);
            $its = ConnectBudget::query()->where('connect_account_id', $now->id);
            (clone $its)->where('state', ConnectBudget::PROPOSED)->exists() && throw NotSo::because('sum_waits_already');
            $budget = ConnectBudget::query()->create([
                'legal_entity_id' => $now->legal_entity_id, 'connect_account_id' => $now->id, 'version' => 1 + (int) (clone $its)->max('version'), 'amount' => $amount, 'currency' => $costs['each']['currency'],
                'state' => ConnectBudget::PROPOSED, 'why' => $why, 'proposed_by' => $by->id, 'proposed_at' => now(),
            ])->refresh();
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_ASKING_BUDGET, $by, self::whatIsAsked($budget, $now), legalEntityId: (int) $now->legal_entity_id, subjectType: 'connect_budgets', subjectId: (int) $budget->id, subjectVersion: (string) $budget->version, note: $why);
            $request !== null || throw NotSo::because('sum_not_asked');
            $budget->update(['approval_id' => $request->id]);
            $this->desk->written($now, 'budget_proposed', $now->state, $by, ['amount' => $budget->amount, 'currency' => $budget->currency]);

            return $budget;
        });
    }

    /** From now on nothing that costs is asked. */
    public function end(ConnectAccount $account, User $by): void
    {
        $this->inside($account, function () use ($account, $by): void {
            $now = ConnectAccount::query()->lockForUpdate()->findOrFail($account->id);
            $live = ConnectBudget::query()->where('connect_account_id', $now->id)->whereIn('state', [ConnectBudget::PROPOSED, ConnectBudget::APPROVED])->lockForUpdate()->get();

            foreach ($live as $one) {
                $wasAsked = $one->state === ConnectBudget::PROPOSED;
                $one->update(['state' => ConnectBudget::ENDED, 'ended_at' => now(), 'ended_by' => $by->id]);
                $wasAsked && $one->approval_id !== null && $this->gate->supersede((int) $one->approval_id, $by);
            }

            if ($live->isNotEmpty()) {
                $this->desk->written($now, 'budget_ended', $now->state, $by);
                $this->audit->log('enterprise.account.budget_ended', $now, actor: $by);
            }
        });
    }

    /** @return array<string, mixed> what a second person says yes to */
    public static function whatIsAsked(ConnectBudget $budget, ConnectAccount $account): array
    {
        return ['title' => $account->name, 'provider' => $account->provider, 'budget' => (int) $budget->id, 'version' => (int) $budget->version, 'amount' => $budget->amount, 'currency' => trim($budget->currency), 'why' => $budget->why];
    }

    /** @internal for {@see SaidByASecond}, inside its transaction */
    public function decided(ConnectBudget $budget, bool $isYes, User $by, ?Approval $approval): void
    {
        if ($budget->state !== ConnectBudget::PROPOSED) {
            return;
        }

        if (! $isYes) {
            $budget->update(['state' => ConnectBudget::REFUSED]);

            return;
        }

        ConnectBudget::query()->where('connect_account_id', $budget->connect_account_id)->where('state', ConnectBudget::APPROVED)->update(['state' => ConnectBudget::ENDED, 'ended_at' => now(), 'ended_by' => $by->id]);
        $budget->update(['state' => ConnectBudget::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
        $account = ConnectAccount::query()->findOrFail($budget->connect_account_id);
        $this->desk->written($account, 'budget_approved', $account->state, $by, ['amount' => $budget->amount, 'currency' => trim($budget->currency)]);
        $this->audit->log('enterprise.account.budget_approved', $account, context: ['amount' => $budget->amount, 'currency' => trim($budget->currency), 'version' => $budget->version, 'approval' => $approval?->id], actor: $by);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private function inside(ConnectAccount $account, Closure $does): mixed
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, static fn (): mixed => DB::transaction($does));
    }
}
