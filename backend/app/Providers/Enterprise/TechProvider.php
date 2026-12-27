<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Technology\CostRules;
use App\Domain\Enterprise\Technology\ProjectPlans;
use App\Domain\Enterprise\Technology\Views;
use Illuminate\Support\ServiceProvider;

/** Technology: what software, clouds and services bring, cost and do. */
final class TechProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Views\ProjectsView::class, Views\RecurringView::class], Areas::VIEWS);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE, ProjectPlans::class);
            $rules->register(ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE, CostRules::class);
        });
    }
}
