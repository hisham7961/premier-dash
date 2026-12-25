<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;

/** Words spoken aloud. The platform has no voice of its own: it understands speech and makes none, and it says so. */
final readonly class SpeaksAloud implements AnswersASkill
{
    private const WHY = 'no_voice_speaks_here';

    public function key(): string
    {
        return 'speak';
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
