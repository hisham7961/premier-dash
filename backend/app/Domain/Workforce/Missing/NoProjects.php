<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Projects;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/** While nobody keeps projects. */
final readonly class NoProjects implements Projects
{
    public function takesWork(int $project, WorkforceOffice $office): bool
    {
        return false;
    }

    public function isThere(int $project, WorkforceOffice $office): bool
    {
        return false;
    }

    public function leftOut(WorkforceOrder $whole): array
    {
        return [];
    }
}
