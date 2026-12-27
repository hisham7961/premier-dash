<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Technology\CostRulesController;
use App\Http\Controllers\Api\V1\Enterprise\Technology\ProjectPlansController;
use Illuminate\Support\Facades\Route;

/*
 * What projects are measured against, and whose a cost is. Whoever may see technology reads them, and whoever keeps
 * plans and budgets proposes. A second person answers on the page of approvals.
 */
return [
    'company' => static function (): void {
        Route::middleware('permission:'.Permissions::ENTERPRISE_VIEW_TECHNOLOGY)->group(static function (): void {
            Route::prefix('project-plans')->name('project_plans.')->group(static function (): void {
                Route::get('/', [ProjectPlansController::class, 'index'])->name('index');
                Route::get('{plan}', [ProjectPlansController::class, 'show'])->whereNumber('plan')->name('show');

                Route::middleware('permission:'.Permissions::ENTERPRISE_PLAN_BUDGETS)->group(static function (): void {
                    Route::post('/', [ProjectPlansController::class, 'propose'])->name('propose');
                    Route::post('{plan}/end', [ProjectPlansController::class, 'end'])->whereNumber('plan')->name('end');
                    Route::post('{plan}/items/{item}/seen', [ProjectPlansController::class, 'seen'])->whereNumber(['plan', 'item'])->name('seen');
                });
            });

            Route::prefix('cost-rules')->name('cost_rules.')->group(static function (): void {
                Route::get('/', [CostRulesController::class, 'index'])->name('index');

                Route::middleware('permission:'.Permissions::ENTERPRISE_PLAN_BUDGETS)->group(static function (): void {
                    Route::post('/', [CostRulesController::class, 'propose'])->name('propose');
                    Route::post('{rule}/end', [CostRulesController::class, 'end'])->whereNumber('rule')->name('end');
                });
            });
        });
    },
];
