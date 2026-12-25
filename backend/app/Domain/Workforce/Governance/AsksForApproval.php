<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;

/**
 * An employee asks a person to agree to something its work turns on. The work waits meanwhile. When it goes on and asks
 * the same again, it is told that it was agreed to. A no stops the work, with the reason.
 */
final readonly class AsksForApproval implements AnswersASkill
{
    public const NO_WORK = 'it_asks_out_of_a_piece_of_work';

    public function __construct(private WorkRequests $requests, private WorkApprovals $given) {}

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
        $order = $call->for->order;
        $question = ['what' => trim((string) $call->input['what']), 'why' => trim((string) ($call->input['why'] ?? ''))];

        if ($order === null) {
            return SkillResult::without(SkillResult::REFUSED, self::NO_WORK);
        }

        if ($this->given->answers($order, $question)) {
            return new SkillResult(SkillResult::DONE, words: ['en' => 'Agreed: '.$question['what'], 'ar' => 'تمت الموافقة: '.$question['what']]);
        }

        [$asked, $problems] = $this->requests->ask($call->for->office, $order, question: $question);

        return SkillResult::without(SkillResult::REFUSED, $asked === null ? ($problems[0] ?? 'needs_approval') : 'needs_approval');
    }
}
