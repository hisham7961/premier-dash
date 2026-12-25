<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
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
        $came = ! $isTheirs ? null : ($for->order === null ? ['deployment', (int) $for->deployment->id] : ['order', (int) $for->order->id]);
        $given = $this->board->give(new OrderDraft(
            $title, mb_substr($what, 0, 2000), $isTheirs ? Assignee::employee($for->deployment) : Assignee::person($for->user), kind: $isTheirs ? 'event' : 'self_initiated', detail: $what === $title ? null : $what,
            input: ['instructions' => $what], expects: ['result' => mb_substr($what, 0, 1000)], dueOn: $call->input['due_on'] ?? null, cameFrom: $came[0] ?? null, cameFromId: $came[1] ?? null,
            key: 'open_task:'.implode(':', [$for->deployment?->id ?? 'u'.$for->user->id, $came[1] ?? 0, mb_strtolower(Folded::text($title.'|'.$what)), $call->input['due_on'] ?? '']), begins: false,
        ), $isTheirs ? ActingFor::employee($for->deployment, $for->user, $for->office, $for->ceiling ?? []) : $for);

        return $given->order === null ? SkillResult::without(SkillResult::REFUSED, $given->problems[0] ?? 'went_wrong')
            : new SkillResult(SkillResult::DONE, sources: [['kind' => 'order', 'id' => (int) $given->order->id, 'title' => $title, 'as_of' => now()->toDateString()]], restsOn: ['order:'.$given->order->id], made: [['kind' => 'order', 'id' => (int) $given->order->id]]);
    }
}
