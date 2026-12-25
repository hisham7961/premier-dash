<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;

/**
 * Permissions given to an employee for one purpose and some days. They widen the ceiling of its version and never
 * the rights of the person on whose behalf it works. Answered by `gov`; until then there are none.
 */
interface Grants
{
    /** @return list<string> the permissions that stand beside the ceiling now */
    public function besideTheCeiling(ActingFor $acting): array;
}
