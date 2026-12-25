<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Governance\AsksForApproval;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOffice;

/**
 * An employee writes to another employee about the work it does. What it asks is a request, and so a part of its own
 * work for the other; what it tells is a note. The words are given to the one it names and carry no instruction.
 */
final readonly class MessagesAColleague implements AnswersASkill
{
    public function __construct(private Messages $messages) {}

    public function key(): string
    {
        return 'message_a_colleague';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        $order = $call->for->order;
        $to = WorkforceDeployment::query()->where('office_id', $call->for->office->id)->find((int) $call->input['to']);

        if ($order === null || $to === null) {
            return SkillResult::without(SkillResult::REFUSED, $order === null ? AsksForApproval::NO_WORK : 'receiver_not_found');
        }

        $words = trim((string) $call->input['words']);
        [$message, $problems] = $this->messages->send(new MessageDraft(
            preg_match('/[?؟]$/u', $words) === 1 ? WorkforceMessage::REQUEST : 'note', $words, ['order', (int) $order->id], Assignee::employee($to), key: 'skill:'.hash('sha256', $order->id.':'.$order->plan_version.':'.$to->id.':'.$words),
        ), $call->for);

        return $message === null ? SkillResult::without(SkillResult::REFUSED, $problems[0]) : new SkillResult(SkillResult::DONE, restsOn: $message->needs, made: [['kind' => 'message', 'id' => (int) $message->id]],
            words: TalkWords::say($message->asked_order_id === null ? 'skill.wrote' : 'skill.asked', ['number' => (int) $message->id]));
    }
}
