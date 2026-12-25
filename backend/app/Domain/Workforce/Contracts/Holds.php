<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Governance\Hold;

/**
 * What was stopped or paused, from one run to everything. Answered by `gov`; until then there is no hold because
 * nobody can place one, and nothing is allowed either.
 */
interface Holds
{
    /** The hold nearest to the whole that stands over this work now, or null. */
    public function on(ActingFor $acting): ?Hold;
}
