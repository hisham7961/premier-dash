<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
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
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Puts one piece of work on the board, where a person sees it and lets it begin. An employee opens it for itself, and a
 * person for themselves. The same thing said twice is one piece of work.
 */
final readonly class OpensATask implements AnswersASkill
{
    public function __construct(private OrderBoard $board) {}

    public function key(): string
    {
        return 'open_task';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        $for = $call->for;
        $title = trim((string) $call->input['title']);
        $what = trim((string) ($call->input['what'] ?? '')) ?: $title;
        $isTheirs = $for->isAnEmployee();
        // It is the person behind the employee who puts it on the board, with their rights, and it waits there for a word.
        $given = $this->board->give(new OrderDraft(
            $title, mb_substr($what, 0, 2000), $isTheirs ? Assignee::employee($for->deployment) : Assignee::person($for->user), kind: 'self_initiated', detail: $what === $title ? null : $what,
            input: ['instructions' => $what], expects: ['result' => mb_substr($what, 0, 1000)], responsible: (int) self::whoAnswers($for)->id, dueOn: $call->input['due_on'] ?? null,
            key: 'open_task:'.implode(':', [$for->deployment?->id ?? 'u'.$for->user->id, $for->order?->id ?? 0, mb_strtolower(Folded::text($title.'|'.$what)), $call->input['due_on'] ?? '']), begins: false,
        ), ActingFor::person($for->user, $for->office));

        return $given->order === null ? SkillResult::without(SkillResult::REFUSED, $given->problems[0] ?? 'went_wrong')
            : new SkillResult(SkillResult::DONE, sources: [['kind' => 'order', 'id' => (int) $given->order->id, 'title' => $title, 'as_of' => now()->toDateString()]], restsOn: [Permissions::WORKFORCE_VIEW], made: [['kind' => 'order', 'id' => (int) $given->order->id]]);
    }

    /** The person who answers for the employee, as long as they reach the office, and otherwise the one it works for. */
    private static function whoAnswers(ActingFor $for): User
    {
        $answers = OfficesInReach::person($for->deployment?->responsible_user_id, (int) $for->office->id);

        return $answers !== null && OfficesInReach::holdsFor($answers, Permissions::WORKFORCE_VIEW, $for->office) ? $answers : $for->user;
    }
}
