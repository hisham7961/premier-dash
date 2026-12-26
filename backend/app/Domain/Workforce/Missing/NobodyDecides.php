<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Governance\Hold;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Skills\SkillDefinition;

/** While nobody decides what may be done, nothing may. */
final readonly class NobodyDecides implements Capabilities, Grants, Holds
{
    public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
    {
        return Verdict::refused('nobody_decides');
    }

    public function on(ActingFor $acting): ?Hold
    {
        return null;
    }

    public function besideTheCeiling(ActingFor $acting, ?string $act = null): array
    {
        return [];
    }

    public function fields(ActingFor $acting, ?string $act = null): array
    {
        return [];
    }
}
