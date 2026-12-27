<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Planning\BudgetDesk;
use App\Domain\Enterprise\Planning\Views\CommittedView;
use App\Domain\Enterprise\Planning\Views\DueView;
use App\Domain\Enterprise\Planning\Views\OutlookView;
use App\Domain\Enterprise\Planning\Views\PlansOfOperations;
use App\Domain\Enterprise\Planning\Views\PlanView;
use App\Domain\Enterprise\Planning\WhatIsSpentBeside;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use Illuminate\Support\ServiceProvider;

/** Budgets in versions, what is bound already, and where the year is going. */
final class PlanProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TellsTheOutlookOfBudgets::class, WhatIsSpentBeside::class);
        $this->app->tag([PlanView::class, OutlookView::class, CommittedView::class, DueView::class, PlansOfOperations::class], Areas::VIEWS);

        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_BUDGET_APPROVE, BudgetDesk::class);
        });
    }
}
