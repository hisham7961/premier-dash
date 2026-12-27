<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Planning\BudgetDesk;
use Illuminate\Support\ServiceProvider;

/** Budgets in versions, what is bound already, and where the year is going. */
final class PlanProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_BUDGET_APPROVE, BudgetDesk::class);
        });
    }
}
