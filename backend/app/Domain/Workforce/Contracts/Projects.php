<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * Whether work can still be added to a project of an office. Answered by `chief`; until then there is no project,
 * and no work is given under one.
 */
interface Projects
{
    public function takesWork(int $project, WorkforceOffice $office): bool;

    /** Whether it is a project of this office, under way or over: a result is met about once it is there. */
    public function isThere(int $project, WorkforceOffice $office): bool;

    /**
     * The steps of a project that are missing in its joined result, for whoever joins it.
     *
     * @return list<array{key: string, title: array{en: string, ar: string}, why: string}>
     */
    public function leftOut(WorkforceOrder $whole): array;
}
