<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Projects;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;

/** What the board of work asks about the projects of an office. It changes nothing. */
final readonly class OpenProjects implements Projects
{
    public function takesWork(int $project, WorkforceOffice $office): bool
    {
        return WorkforceProject::query()->where('office_id', $office->id)->whereKey($project)->whereIn('state', WorkforceProject::OPEN)->exists();
    }

    public function isThere(int $project, WorkforceOffice $office): bool
    {
        return WorkforceProject::query()->where('office_id', $office->id)->whereKey($project)->exists();
    }

    public function leftOut(WorkforceOrder $whole): array
    {
        // The version it goes by, or the one that is just being begun.
        $plan = WorkforcePlan::query()->where('project_id', $whole->project_id)->where('state', WorkforcePlan::ACCEPTED)->first();

        if ($plan === null || ! WorkforceProject::query()->whereKey($whole->project_id)->where('whole_id', $whole->id)->exists()) {
            return [];
        }

        $draft = $plan->draft();

        return WorkforcePlanStep::query()->with('order')->where('plan_id', $plan->id)->whereNotNull('left_out')->orderBy('id')->get()
            ->filter(static fn (WorkforcePlanStep $one): bool => $draft->step($one->key) !== null && ($one->order === null || app(Deliverables::class)->passed($one->order) === null))
            ->map(static fn (WorkforcePlanStep $one): array => ['key' => $one->key, 'title' => $draft->step($one->key)->title, 'why' => $one->left_out])->values()->all();
    }
}
