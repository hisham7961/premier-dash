<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\Approval;
use App\Models\FabricCaseRule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What difference a company lets pass in one kind of case, and up to where one person lets one stand alone. Somebody
 * proposes it with a reason, somebody else approves it, and it holds as the next version. What was judged by an earlier
 * one keeps its number.
 */
final readonly class ToleranceDesk
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $trail) {}

    public function propose(int $company, string $kind, string $amount, string $currency, ?string $percent, string $why, User $by): FabricCaseRule
    {
        trim($why) !== '' || throw new DecisionRefused('without_a_reason');

        return DB::transaction(function () use ($company, $kind, $amount, $currency, $percent, $why, $by): FabricCaseRule {
            OneAtATime::forAPerson($company);
            $all = FabricCaseRule::query()->where('legal_entity_id', $company)->where('kind', $kind);
            (clone $all)->where('state', FabricCaseRule::PROPOSED)->doesntExist() || throw new DecisionRefused('waits_for_a_second_person', 409);
            $rule = FabricCaseRule::query()->create([
                'legal_entity_id' => $company, 'kind' => $kind, 'version' => 1 + (int) (clone $all)->max('version'), 'amount' => $amount, 'currency' => $currency, 'percent' => $kind === FabricCaseRule::BY_HAND ? null : $percent,
                'state' => FabricCaseRule::PROPOSED, 'why' => trim($why), 'proposed_by' => $by->id, 'proposed_at' => now(),
            ])->refresh();
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE, $by, self::whatIsAsked($rule), legalEntityId: $company, subjectType: 'fabric_case_rules', subjectId: (int) $rule->id, subjectVersion: (string) $rule->version, note: $rule->why);
            $request !== null || throw new DecisionRefused($problems[0] ?? 'not_asked');
            $rule->update(['approval_id' => $request->id]);

            return $rule;
        });
    }

    /** @return array<string, mixed> */
    public static function whatIsAsked(FabricCaseRule $rule): array
    {
        return ['title' => $rule->kind, 'rule' => (int) $rule->id, 'version' => (int) $rule->version, 'amount' => $rule->amount, 'currency' => trim($rule->currency), 'percent' => $rule->percent, 'why' => $rule->why];
    }

    /** @internal for {@see SaidByASecond}, inside its transaction */
    public function decided(FabricCaseRule $rule, bool $isYes, User $by, Approval $approval): void
    {
        if (! $isYes) {
            $this->letGo($rule);

            return;
        }

        FabricCaseRule::query()->where('legal_entity_id', $rule->legal_entity_id)->where('kind', $rule->kind)->where('state', FabricCaseRule::APPROVED)->update(['state' => FabricCaseRule::ENDED, 'ended_at' => now()]);
        $rule->update(['state' => FabricCaseRule::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
        $this->trail->log('enterprise.tolerance.changed', $rule, [], ['legal_entity_id' => (int) $rule->legal_entity_id, 'kind' => $rule->kind, 'version' => (int) $rule->version, 'amount' => $rule->amount, 'currency' => trim($rule->currency), 'approval' => (int) $approval->id], $by);
    }

    /** @internal for {@see SaidByASecond} */
    public function letGo(FabricCaseRule $rule): void
    {
        $rule->update(['state' => FabricCaseRule::REFUSED]);
    }
}
