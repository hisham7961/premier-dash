<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Models\WorkforceOffice;

/**
 * How another piece of the workforce answers for a skill that stands in the library and is its work: a message, a
 * schedule, a review. It is tagged with the name of this interface; until then the skill says that it waits for it.
 */
interface AnswersASkill
{
    /** The key of the skill in the library. */
    public function key(): string;

    public function standing(WorkforceOffice $office): Standing;

    /**
     * Called by `SkillDesk` alone, after it asked everything: with the scope, the ceiling and the input as they have to be.
     * For a piece of work it runs inside a transaction with the line that remembers it, so a job is sent off after the commit.
     */
    public function run(SkillCall $call): SkillResult;
}
