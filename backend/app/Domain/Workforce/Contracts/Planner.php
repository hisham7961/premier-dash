<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Work\PlanDraft;

/**
 * Makes a plan out of what somebody asked, for an order of a project, and starts nothing. Answered by `chief`; until
 * then there is no plan, with `plans_are_not_there`.
 */
interface Planner
{
    /** @param  array<string, mixed>  $known  answers to questions of an earlier draft, by key */
    public function for(string $request, ActingFor $acting, array $known = []): PlanDraft;
}
