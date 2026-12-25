<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use DateTimeImmutable;

/**
 * When an employee looks at something by itself. Answered by `ops`; until then no version sets a schedule in motion
 * and nobody has a next turn.
 */
interface Schedules
{
    /** Takes over the schedules a version names when it takes effect, and ends those of the one before. */
    public function follow(WorkforceDeploymentVersion $version): void;

    /** Its next turn, or null where it has none. */
    public function next(WorkforceDeployment $deployment): ?DateTimeImmutable;
}
