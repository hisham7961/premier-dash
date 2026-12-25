<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Governance\AsksForApproval;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;

/**
 * An employee asks for a meeting about the work it does. There is none until its person agrees, and nobody but that
 * person hears of it before. Whom to ask in is for them to say: an employee invites nobody.
 */
final readonly class AsksForAMeeting implements AnswersASkill
{
    public function __construct(private MeetingDesk $desk) {}

    public function key(): string
    {
        return 'ask_for_a_meeting';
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

        $about = trim((string) $call->input['about']);
        [$meeting, $problems] = $this->desk->call(new MeetingDraft(
            $about, trim((string) $call->input['why']), 'review', employees: [], about: ['order', (int) $order->id], key: "order:{$order->id}:{$order->plan_version}:".hash('sha256', $about),
        ), $call->for);

        return $meeting === null ? SkillResult::without(SkillResult::REFUSED, $problems[0])
            : new SkillResult(SkillResult::DONE, made: [['kind' => 'meeting', 'id' => (int) $meeting->id]], words: TalkWords::say('skill.asked_for_a_meeting'));
    }
}
