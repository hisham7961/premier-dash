<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Academy\Trial;
use App\Models\User;
use App\Models\WorkforceDeploymentVersion;

/**
 * Tests a version on exercises of its office before it works, and says what it passed. Answered by `academy`; until
 * then no version was ever tested, with `trials_are_not_there`, and so none is approved for work.
 */
interface Trials
{
    /** @param  list<int>  $exercises  numbers of `workforce_exercises`; none asks for all its curriculum names */
    public function run(WorkforceDeploymentVersion $version, array $exercises, User $by): Trial;

    /** The last one of this very version. */
    public function last(WorkforceDeploymentVersion $version): Trial;
}
