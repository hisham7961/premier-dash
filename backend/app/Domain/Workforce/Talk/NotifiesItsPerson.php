<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Governance\AsksForApproval;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOffice;

/** An employee tells the person it works for something about the work, inside the platform. It says whether they were told. */
final readonly class NotifiesItsPerson implements AnswersASkill
{
    public function __construct(private Messages $messages) {}

    public function key(): string
    {
        return 'notify';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        $order = $call->for->order;

        if ($order === null) {
            return SkillResult::without(SkillResult::REFUSED, AsksForApproval::NO_WORK);
        }

        $words = trim((string) $call->input['words']);
        [$message, $problems] = $this->messages->send(new MessageDraft('note', $words, ['order', (int) $order->id], Assignee::person($call->for->user), key: 'notify:'.hash('sha256', $order->id.':'.$order->plan_version.':'.$words)), $call->for);

        if ($message === null) {
            return SkillResult::without(SkillResult::REFUSED, $problems[0]);
        }

        $isTold = WorkforceMessageRead::query()->where('message_id', $message->id)->whereNotNull('told_at')->exists();

        return new SkillResult(SkillResult::DONE, restsOn: $message->needs, made: [['kind' => 'message', 'id' => (int) $message->id]], words: TalkWords::say($isTold ? 'skill.told' : 'skill.in_the_inbox'));
    }
}
