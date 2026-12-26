<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Http\Controllers\Api\V1\Workforce\Cost\BudgetsController;
use App\Http\Controllers\Api\V1\Workforce\Cost\CostsController;
use App\Http\Guardrails\GuardedExport;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        Route::middleware('permission:'.Permissions::WORKFORCE_VIEW_COSTS)->name('costs.')->group(static function (): void {
            Route::get('costs', [CostsController::class, 'show'])->name('show');
            Route::get('costs/by/{what}', [CostsController::class, 'by'])->whereIn('what', array_keys(OfficeLedger::BY))->name('by');
            Route::get('costs/of/{what}/{number}', [CostsController::class, 'part'])->whereIn('what', ['department', 'deployment', 'project', 'order', 'run'])->whereNumber('number')->name('part');
            Route::post('costs/files', [CostsController::class, 'file'])->middleware(['permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,'.GuardedExport::WORKFORCE_COSTS])->name('files');
            Route::get('costs/entries', [CostsController::class, 'entries'])->name('entries');
            Route::get('costs/load', [CostsController::class, 'load'])->name('load');
            Route::get('costs/budgets', [BudgetsController::class, 'index'])->name('budgets.index');
        });

        Route::middleware('permission:'.Permissions::WORKFORCE_MANAGE_BUDGETS)->name('costs.')->group(static function (): void {
            $yes = ['reauth', 'guardrail:approval.grant,'.ApprovalOperation::WORKFORCE_BUDGET_RAISE];

            Route::get('costs/budgets/choices', [BudgetsController::class, 'choices'])->name('budgets.choices');
            Route::post('costs/budgets', [BudgetsController::class, 'ask'])->middleware('reauth')->name('budgets.ask');
            Route::post('costs/budgets/now', [BudgetsController::class, 'askAndApprove'])->middleware($yes)->name('budgets.ask_and_approve');
            Route::post('costs/budgets/{budget}/approve', [BudgetsController::class, 'approve'])->whereNumber('budget')->middleware($yes)->name('budgets.approve');
            Route::post('costs/budgets/{budget}/refuse', [BudgetsController::class, 'refuse'])->whereNumber('budget')->name('budgets.refuse');
            Route::post('costs/budgets/{budget}/withdraw', [BudgetsController::class, 'withdraw'])->whereNumber('budget')->name('budgets.withdraw');
            Route::post('costs/budgets/{budget}/end', [BudgetsController::class, 'end'])->whereNumber('budget')->name('budgets.end');
            Route::put('costs/entries/{entry}/bill', [CostsController::class, 'bill'])->whereNumber('entry')->middleware('reauth')->name('entries.bill');
            Route::post('costs/division', [CostsController::class, 'divide'])->middleware('reauth')->name('division.store');
        });
    },
];
