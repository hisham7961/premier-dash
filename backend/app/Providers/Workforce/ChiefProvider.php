<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Plans\AsksForApproval;
use App\Domain\Workforce\Plans\ChiefPlanner;
use App\Domain\Workforce\Plans\OpenProjects;
use App\Domain\Workforce\Plans\OpensATask;
use App\Domain\Workforce\Plans\PlanDecision;
use App\Domain\Workforce\Plans\ResultDecision;
use App\Domain\Workforce\Plans\WrittenPlaybooks;
use App\Domain\Workforce\Skills\AnswersASkill;
use Illuminate\Support\ServiceProvider;

/** Plans of several pieces of work: read out of a request, accepted by somebody, carried out and joined. */
final class ChiefProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\Playbooks::class, WrittenPlaybooks::class);
        $this->app->bind(Contracts\Planner::class, ChiefPlanner::class);
        $this->app->bind(Contracts\Projects::class, OpenProjects::class);
        $this->app->tag([OpensATask::class, AsksForApproval::class], AnswersASkill::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::WORKFORCE_PLAN_START, PlanDecision::class);
            $rules->register(ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT, ResultDecision::class);
        });
    }
}
