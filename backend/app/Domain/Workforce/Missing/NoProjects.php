<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Projects;
use App\Models\WorkforceOffice;

/** While nobody keeps projects. */
final readonly class NoProjects implements Projects
{
    public function takesWork(int $project, WorkforceOffice $office): bool
    {
        return false;
    }
}
