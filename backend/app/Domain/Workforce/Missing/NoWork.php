<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\Playbook;
use App\Domain\Workforce\Work\RunSeen;
use App\Domain\Workforce\Work\Started;
use App\Models\WorkforceOrder;

/** While nothing can run: nothing begins, nothing is planned, and no result has passed. */
final readonly class NoWork implements Deliverables, Planner, Playbooks, Runner
{
    public function begin(WorkforceOrder $order, ActingFor $by): Started
    {
        return Started::not('runs_are_not_there');
    }

    public function stop(WorkforceOrder $order, ActingFor $by, string $why): bool
    {
        return false;
    }

    public function seen(WorkforceOrder $order): ?RunSeen
    {
        return null;
    }

    public function for(string $request, ActingFor $acting, array $known = []): PlanDraft
    {
        return new PlanDraft([], problems: ['plans_are_not_there']);
    }

    public function all(): array
    {
        return [];
    }

    public function get(string $key): ?Playbook
    {
        return null;
    }

    public function make(WorkforceOrder $order, array $results): array
    {
        return [null, ['results_are_not_there']];
    }

    public function passed(WorkforceOrder $order): ?int
    {
        return null;
    }

    public function calledOff(WorkforceOrder $order): void {}
}
