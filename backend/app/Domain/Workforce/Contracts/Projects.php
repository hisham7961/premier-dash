<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\WorkforceOffice;

/**
 * Whether work can still be added to a project of an office. Answered by `chief`; until then there is no project,
 * and no work is given under one.
 */
interface Projects
{
    public function takesWork(int $project, WorkforceOffice $office): bool;
}
