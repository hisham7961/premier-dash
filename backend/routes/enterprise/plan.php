<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Planning\BudgetsController;
use App\Http\Controllers\Api\V1\Enterprise\Planning\OutlooksController;
use Illuminate\Support\Facades\Route;

/*
 * Budgets in versions. Whoever may see budgets reads them, whoever keeps plans writes them, and a second person answers on
 * the page of approvals. The right to the figure behind one is asked with each, because it is another for each.
 */
return [
    'company' => static function (): void {
        Route::prefix('budgets')->name('budgets.')->whereNumber('version')->middleware('permission:'.Permissions::TARGETS_VIEW)->group(static function (): void {
            Route::get('/', [BudgetsController::class, 'index'])->name('index');
            Route::get('{version}', [BudgetsController::class, 'show'])->name('show');
            Route::get('{version}/outlooks', [OutlooksController::class, 'index'])->name('outlooks.index');

            Route::middleware('permission:'.Permissions::ENTERPRISE_PLAN_BUDGETS)->group(static function (): void {
                Route::get('choices', [BudgetsController::class, 'choices'])->name('choices');
                Route::post('/', [BudgetsController::class, 'store'])->name('store');
                Route::put('{version}', [BudgetsController::class, 'update'])->name('update');
                Route::delete('{version}', [BudgetsController::class, 'destroy'])->name('destroy');
                Route::post('{version}/outlooks', [OutlooksController::class, 'store'])->name('outlooks.store');
                Route::post('{version}/ask', [BudgetsController::class, 'ask'])->name('ask');
            });
        });
    },
];
