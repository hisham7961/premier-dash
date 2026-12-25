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

    /**
     * Why it would be refused now, or null. Nothing is read, made or spent by asking. For whoever holds an answer from
     * before and is about to give it once more: with what that answer rests on, it is asked for those rights as well.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $restsOn
     */
    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string;
}
