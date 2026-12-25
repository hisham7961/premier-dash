<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The yes to one piece of work: for exactly the acts it names and the aim the work had. Another aim makes another
 * version of the plan, and the yes to the one before says nothing about it.
 */
final readonly class WorkApprovals
{
    public function __construct(private ApprovalGate $gate) {}

    public function covers(?WorkforceOrder $order, string $act): bool
    {
        return $order !== null && $this->given($order)->contains(static fn (Approval $given): bool => in_array($act, (array) ($given->payload['acts'] ?? []), true));
    }

    /** @param  array{what: string, why: string}  $question  what the employee asked a person to agree to */
    public function answers(WorkforceOrder $order, array $question): bool
    {
        return $this->given($order)->contains(static fn (Approval $given): bool => self::isAmong($question, (array) ($given->payload['questions'] ?? [])));
    }

    /**
     * The table keeps an object in an order of its own, so each part is compared by itself.
     *
     * @param  array{what: string, why: string}  $question
     * @param  array<array-key, array{what: string, why: string}>  $questions
     */
    public static function isAmong(array $question, array $questions): bool
    {
        return array_any($questions, static fn (array $one): bool => $one['what'] === $question['what'] && $one['why'] === $question['why']);
    }

    /** @return Collection<int, Approval> what stands for this work with the aim, the plan and the employee it has now */
    private function given(WorkforceOrder $order): Collection
    {
        $now = WorkforceOrder::query()->whateverTheOffice()->where('office_id', $order->office_id)->find($order->id);

        return $now === null ? new Collection : Approval::query()->withoutGlobalScopes()->forSubject($now->getMorphClass(), (int) $now->id)
            ->forOperation(ApprovalOperation::WORKFORCE_WORK_APPROVE)->usable()->where('subject_version', (string) $now->plan_version)->get()
            ->filter(fn (Approval $given): bool => ($given->payload['deployment'] ?? null) === $now->deployment_id
                && hash_equals((string) ($given->payload['aim'] ?? ''), trim((string) $now->input_digest)) && $this->gate->stillGivenBy($given));
    }
}
