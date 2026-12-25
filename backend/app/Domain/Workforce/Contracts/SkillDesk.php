<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * The only way to a skill. At each call it asks whether the employee holds the skill, whether the act is allowed
 * (`Capabilities`), whether something is held, whether the purse allows it and whether the input fits; it runs the
 * skill in the office under the ceiling of the version, and gives back a refusal as a result and never as an
 * exception. Answered by `skills`; until then every use is refused with `skills_are_not_there`.
 */
interface SkillDesk
{
    /** @param  array<string, mixed>  $input */
    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult;
}
