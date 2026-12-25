<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;

/**
 * One use of a skill, as `SkillDesk` hands it over after it asked whether it may be: for whom, with which input,
 * how the run hears of it and what it may still spend. A skill reads with the scope it finds and widens nothing.
 */
final readonly class SkillCall
{
    /** @param  array<string, mixed>  $input  held to the schema of the skill already */
    public function __construct(public ActingFor $for, public array $input, public Pulse $pulse, public Purse $purse) {}
}
