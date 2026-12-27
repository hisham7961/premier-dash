<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\WhatIf\ModelsController;
use App\Http\Controllers\Api\V1\Enterprise\WhatIf\ScenariosController;
use Illuminate\Support\Facades\Route;

/** What if: the questions a model answers, and what was kept of them. The right to figures is asked for each value by itself. */
return [
    'views' => static function (): void {
        Route::prefix('what-if')->name('whatif.')->middleware('permission:'.Permissions::ENTERPRISE_SIMULATE)->group(static function (): void {
            Route::get('/', [ModelsController::class, 'index'])->name('index');
            Route::get('models/{model}', [ModelsController::class, 'show'])->where('model', '[a-z_]+')->middleware('throttle:analytics')->name('models.show');
            Route::post('models/{model}/run', [ModelsController::class, 'run'])->where('model', '[a-z_]+')->middleware('throttle:analytics')->name('models.run');
            Route::post('scenarios', [ScenariosController::class, 'store'])->middleware('throttle:analytics')->name('scenarios.store');
            Route::get('scenarios/compare', [ScenariosController::class, 'compare'])->name('scenarios.compare');

            Route::whereNumber('scenario')->group(static function (): void {
                Route::get('scenarios/{scenario}', [ScenariosController::class, 'show'])->name('scenarios.show');
                Route::post('scenarios/{scenario}/again', [ScenariosController::class, 'again'])->name('scenarios.again');
                Route::post('scenarios/{scenario}/board', [ScenariosController::class, 'board'])->name('scenarios.board');
                Route::delete('scenarios/{scenario}', [ScenariosController::class, 'destroy'])->name('scenarios.destroy');
            });
        });
    },
];
