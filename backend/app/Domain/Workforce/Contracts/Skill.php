<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;

/**
 * Something an employee can do, bound to what exists: a tool, a report, a finished service. It computes nothing of
 * its own. Nobody calls `run` but `SkillDesk`.
 */
interface Skill
{
    public function definition(): SkillDefinition;

    /** Whether it can be used in this office now: is the data there that it needs? */
    public function standing(WorkforceOffice $office): Standing;

    public function run(SkillCall $call): SkillResult;
}
