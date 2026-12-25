<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Costs\Amounts;

/** Opens the purse of a run by its number, so that a run taken up again goes on with what it had left. */
interface PursesOfRuns extends Purses
{
    public function ofRun(int $run, ActingFor $acting, Amounts $estimate): PurseOfARun;
}
