<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Contracts\Triggers;
use App\Domain\Workforce\Rhythm\Heard;
use App\Domain\Workforce\Rhythm\Remedy;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOrder;
use DateTimeImmutable;

/** While nobody keeps the hours, nothing begins by itself. */
final readonly class NoRhythm implements Recovery, Schedules, Triggers
{
    public function follow(WorkforceDeploymentVersion $version): void {}

    public function leaves(WorkforceDeployment $deployment): void {}

    public function next(WorkforceDeployment $deployment): ?DateTimeImmutable
    {
        return null;
    }

    public function heard(Heard $change): int
    {
        return 0;
    }

    public function for(WorkforceOrder $order, string $why): ?Remedy
    {
        return null;
    }
}
