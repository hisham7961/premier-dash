<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Brings a question to a person. In the middle of a piece of work that work waits at the gate of approvals and goes on
 * with the yes. Outside of one there is nothing to approve, so the question goes to whoever answers for the employee as
 * a piece of work of theirs.
 */
final readonly class AsksForApproval implements AnswersASkill
{
    public function __construct(private OrderBoard $board) {}

    public function key(): string
    {
        return 'ask_approval';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        return $call->for->order !== null ? $this->ofItsWork($call) : $this->ofAPerson($call);
    }

    private function ofItsWork(SkillCall $call): SkillResult
    {
        $order = $call->for->order;
        $yes = Approval::query()->forOperation(ApprovalOperation::WORKFORCE_WORK_APPROVE)->forSubject($order->getMorphClass(), (int) $order->id)->where('subject_version', (string) $order->plan_version)
            ->where('status', Approval::APPROVED)->latest('id')->first();

        // It is asked once for each version of the work. A no holds the work, so nothing comes back here with one.
        return $yes === null ? SkillResult::without(SkillResult::REFUSED, 'needs_approval')
            : new SkillResult(SkillResult::DONE, sources: [['kind' => 'approval', 'id' => (int) $yes->id, 'title' => mb_substr((string) $call->input['what'], 0, 200), 'as_of' => $yes->updated_at?->toDateString()]], restsOn: [Permissions::WORKFORCE_VIEW]);
    }

    private function ofAPerson(SkillCall $call): SkillResult
    {
        $for = $call->for;
        $what = trim((string) $call->input['what']);
        $person = self::whoAnswers($for);
        $given = $this->board->give(new OrderDraft(
            mb_substr($what, 0, 200), mb_substr(trim($what."\n".($call->input['why'] ?? '')), 0, 2000), Assignee::person($person), kind: 'approval', expects: ['result' => mb_substr($what, 0, 1000), 'form' => 'decision_paper'], responsible: (int) $person->id,
            key: 'ask_approval:'.($for->deployment?->id ?? 0).':'.$for->user->id.':'.mb_strtolower(Folded::text($what)),
        ), ActingFor::person($for->user, $for->office));

        return $given->order === null ? SkillResult::without(SkillResult::REFUSED, $given->problems[0] ?? 'went_wrong')
            : new SkillResult(SkillResult::DONE, sources: [['kind' => 'order', 'id' => (int) $given->order->id, 'title' => mb_substr($what, 0, 200), 'as_of' => now()->toDateString()]], restsOn: [Permissions::WORKFORCE_VIEW], made: [['kind' => 'order', 'id' => (int) $given->order->id]]);
    }

    /** The person who answers for the employee, as long as they reach the office, and otherwise the one it works for. */
    public static function whoAnswers(ActingFor $for): User
    {
        $answers = OfficesInReach::person($for->deployment?->responsible_user_id, (int) $for->office->id);

        return $answers !== null && OfficesInReach::holdsFor($answers, Permissions::WORKFORCE_VIEW, $for->office) ? $answers : $for->user;
    }
}
