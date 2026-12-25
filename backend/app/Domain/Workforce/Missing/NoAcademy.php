<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Academy\Remark;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Feedback;
use App\Domain\Workforce\Contracts\Trials;
use App\Models\User;
use App\Models\WorkforceDeploymentVersion;

/** While nobody tests, no version was tested, which is not the same as having failed. */
final readonly class NoAcademy implements Feedback, Trials
{
    public function run(WorkforceDeploymentVersion $version, array $exercises, User $by): Trial
    {
        return Trial::never('trials_are_not_there');
    }

    public function last(WorkforceDeploymentVersion $version): Trial
    {
        return Trial::never('trials_are_not_there');
    }

    public function give(ActingFor $by, Remark $remark): array
    {
        return [null, ['feedback_is_not_there']];
    }
}
