<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;

/** What was spoken as text. The platform hears a recording while somebody gives it and keeps none of them, so there is nothing an employee could open. */
final readonly class ListensToARecording implements AnswersASkill
{
    private const WHY = 'recordings_are_not_kept';

    public function key(): string
    {
        return 'listen';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::notReady(self::WHY);
    }

    public function run(SkillCall $call): SkillResult
    {
        return SkillResult::without(SkillResult::REFUSED, self::WHY);
    }
}
