<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Http\Controllers\Api\V1\Strategy\Spend\ResearchBudgetController;
use App\Http\Controllers\Api\V1\Strategy\Spend\ResearchLimitsController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        $yes = ['reauth', 'guardrail:approval.grant,'.ApprovalOperation::RESEARCH_BUDGET_APPROVE];

        Route::get('budget', [ResearchBudgetController::class, 'show'])->middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->name('budget.show');

        Route::middleware('permission:'.Permissions::STRATEGY_MANAGE_RESEARCH)->group(static function () use ($yes): void {
            Route::post('budgets', [ResearchBudgetController::class, 'ask'])->name('budgets.ask');
            Route::post('budgets/now', [ResearchBudgetController::class, 'askAndApprove'])->middleware($yes)->name('budgets.ask_and_approve');
            Route::post('budgets/{budget}/approve', [ResearchBudgetController::class, 'approve'])->whereNumber('budget')->middleware($yes)->name('budgets.approve');
            Route::post('budgets/{budget}/refuse', [ResearchBudgetController::class, 'refuse'])->whereNumber('budget')->name('budgets.refuse');
            Route::post('budgets/{budget}/withdraw', [ResearchBudgetController::class, 'withdraw'])->whereNumber('budget')->name('budgets.withdraw');
            Route::post('budgets/{budget}/end', [ResearchBudgetController::class, 'end'])->whereNumber('budget')->name('budgets.end');
            Route::put('research-pause', [ResearchBudgetController::class, 'pause'])->name('research_pause.update');
        });
    },
    'group' => static function (): void {
        Route::get('budget', [ResearchBudgetController::class, 'group'])->middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->name('budget.show');
    },
    'center' => static function (): void {
        $administer = ['permission:'.Permissions::STRATEGY_ADMINISTER, 'reauth'];
        $several = [...$administer, 'permission:'.Permissions::STRATEGY_VIEW_PORTFOLIO, 'permission:'.Permissions::REPORTS_VIEW_COMBINED];

        Route::get('research', [ResearchLimitsController::class, 'show'])->middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->name('research.show');
        Route::put('research/limits', [ResearchLimitsController::class, 'setLimits'])->middleware($administer)->name('research.limits.update');
        Route::put('research/pause', [ResearchLimitsController::class, 'pause'])->middleware($administer)->name('research.pause.update');
        Route::post('research/ceilings', [ResearchLimitsController::class, 'addCeiling'])->middleware($several)->name('research.ceilings.store');
        Route::put('research/ceilings/{ceiling}', [ResearchLimitsController::class, 'changeCeiling'])->whereNumber('ceiling')->middleware($several)->name('research.ceilings.update');
    },
];
