<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Skills\SkillDefinition;

/**
 * Whether an act may be done now: the narrowest of the person on whose behalf, the ceiling of the version, the
 * skill, the level, the policy of the office, a hold and the budget. Asked at each act and never remembered; what
 * is not known is not allowed. Answered by `gov`; until then everything is refused with `nobody_decides`.
 */
interface Capabilities
{
    /** @param  string  $act  of the closed list `Governance\Acts` */
    public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict;
}
