<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Providers\Intelligence\BuyingDecisions;
use App\Providers\Intelligence\ExpenseKindDecisions;
use App\Providers\Intelligence\FiguresRestOn;
use App\Providers\Intelligence\PlannedCashDecisions;
use Illuminate\Support\ServiceProvider;

/** What planning for money and for purchases, and saying what an expense is, ask of the approvals, which it may not import. */
class IntelligenceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::PLANNED_CASH_APPROVE, PlannedCashDecisions::class);
            $rules->register(ApprovalOperation::REORDER_APPROVE, BuyingDecisions::class);
            $rules->register(ApprovalOperation::EXPENSE_KIND_APPROVE, ExpenseKindDecisions::class);
        });
    }

    public function boot(): void
    {
        FiguresRestOn::watch();
    }
}
