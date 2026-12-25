<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Skills\SkillResult;

/** While nobody answers for skills. */
final readonly class NoSkills implements SkillCatalogue, SkillDesk
{
    public function all(): array
    {
        return [];
    }

    public function get(string $key): ?Skill
    {
        return null;
    }

    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
    {
        return SkillResult::without(SkillResult::REFUSED, 'skills_are_not_there');
    }

    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): string
    {
        return 'skills_are_not_there';
    }
}
