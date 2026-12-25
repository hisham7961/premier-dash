<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\WorkforceOrder;

/**
 * The yes to one piece of work: for exactly the acts it names and the aim the work had. Another aim makes another
 * version of the plan, and the yes to the one before says nothing about it.
 */
final readonly class WorkApprovals
{
    public function __construct(private ApprovalGate $gate) {}

    public function covers(?WorkforceOrder $order, string $act): bool
    {
        $now = $order === null ? null : WorkforceOrder::query()->whateverTheOffice()->where('office_id', $order->office_id)->find($order->id);

        return $now !== null && Approval::query()->withoutGlobalScopes()->forSubject($now->getMorphClass(), (int) $now->id)
            ->forOperation(ApprovalOperation::WORKFORCE_WORK_APPROVE)->usable()->where('subject_version', (string) $now->plan_version)->get()
            ->contains(fn (Approval $given): bool => in_array($act, (array) ($given->payload['acts'] ?? []), true)
                && ($given->payload['deployment'] ?? null) === $now->deployment_id && hash_equals((string) ($given->payload['aim'] ?? ''), trim((string) $now->input_digest)) && $this->gate->stillGivenBy($given));
    }
}
