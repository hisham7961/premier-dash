<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Marketing\ExperimentsController;
use App\Http\Controllers\Api\V1\Enterprise\Marketing\ThemesController;
use Illuminate\Support\Facades\Route;

/** What people write about advertising: what a creative is about, and what was tried. The figures are views. */
return [
    'company' => static function (): void {
        $write = 'permission:'.Permissions::ENTERPRISE_IMPROVE;

        Route::middleware('permission:'.Permissions::ENTERPRISE_VIEW_MARKETING)->group(static function () use ($write): void {
            Route::prefix('experiments')->name('experiments.')->whereNumber('experiment')->group(static function () use ($write): void {
                Route::get('/', [ExperimentsController::class, 'index'])->name('index');
                Route::post('/', [ExperimentsController::class, 'store'])->middleware($write)->name('store');
                Route::get('{experiment}', [ExperimentsController::class, 'show'])->name('show');
                Route::put('{experiment}', [ExperimentsController::class, 'update'])->middleware($write)->name('update');

                foreach (['begin', 'end', 'read', 'board'] as $step) {
                    Route::post('{experiment}/'.$step, [ExperimentsController::class, $step])->middleware($write)->name($step);
                }
            });
            Route::get('creative-themes', [ThemesController::class, 'index'])->name('creative_themes.index');
            Route::put('creative-themes', [ThemesController::class, 'update'])->middleware($write)->name('creative_themes.update');
        });
    },
];
