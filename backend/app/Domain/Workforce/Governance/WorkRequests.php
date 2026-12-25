<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;

/**
 * Work that waits for an approval has its request at the one gate, in the name of the person it is done for. The
 * request names the acts and the aim. With another aim, or in other hands, it is another request.
 */
final readonly class WorkRequests
{
    public function __construct(private AtTheGate $gate) {}

    /**
     * Called by the board after each move, in the same transaction.
     *
     * @param  list<string>|null  $acts  what the work stopped at, where whoever moved it knows
     */
    public function follow(WorkforceOffice $office, WorkforceOrder $order, ?User $by, ?array $acts = null, ?int $decided = null): void
    {
        match (true) {
            $order->stage === Stage::NeedsApproval => $this->ask($office, $order, $acts),
            $order->stage->isSettled() => $this->gate->drop(ApprovalOperation::WORKFORCE_WORK_APPROVE, $order, $by, $decided),
            default => null,
        };
    }

    /**
     * @param  list<string>|null  $acts
     * @param  array{what: string, why: string}|null  $question  what the employee wants a person to agree to
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function ask(WorkforceOffice $office, WorkforceOrder $order, ?array $acts = null, ?array $question = null): array
    {
        $aim = trim((string) $order->input_digest);
        // What was agreed to for this aim is asked for again with it: one yes covers the whole of the work.
        $before = Approval::query()->withoutGlobalScopes()->forSubject($order->getMorphClass(), (int) $order->id)->forOperation(ApprovalOperation::WORKFORCE_WORK_APPROVE)
            ->whereIn('status', [Approval::APPROVED, Approval::PENDING])->latest('id')->first()?->payload ?? [];
        $acts = array_values(array_unique([...($before['acts'] ?? []), ...($acts ?? $this->wanted($office, $order))]));
        sort($acts);

        $questions = ($before['aim'] ?? null) === $aim ? ($before['questions'] ?? []) : [];
        $question === null || WorkApprovals::isAmong($question, $questions) || $questions[] = $question;

        $payload = [
            'order' => (int) $order->id, 'deployment' => $order->deployment_id, 'acts' => $acts, 'questions' => $questions, 'aim' => $aim, 'plan' => (int) $order->plan_version,
            'limits' => $order->limits, 'risk' => $order->risk, 'work_kind' => $order->kind,
        ];

        return $this->gate->ask($office, ApprovalOperation::WORKFORCE_WORK_APPROVE, $order, (string) $order->plan_version, $payload, User::query()->findOrFail($order->on_behalf_of), about: ['deployment' => $order->deployment_id, 'order' => (int) $order->id]);
    }

    /** @return list<string> the acts a policy of this office wants an approval for */
    private function wanted(WorkforceOffice $office, WorkforceOrder $order): array
    {
        return WorkforcePolicy::query()->inForce()->where('office_id', $office->id)->where('rule', WorkforcePolicy::APPROVE)->pluck('act')->unique()->values()->all();
    }
}
