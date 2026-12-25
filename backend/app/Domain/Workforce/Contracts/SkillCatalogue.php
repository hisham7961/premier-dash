<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

/**
 * Every skill there is, by key, the same for every office. Whether one is ready is asked of the skill, and whether
 * somebody may use it of `SkillDesk`. Answered by `skills`; until then there is none.
 */
interface SkillCatalogue
{
    /** @return array<string, Skill> by key */
    public function all(): array;

    public function get(string $key): ?Skill;
}
