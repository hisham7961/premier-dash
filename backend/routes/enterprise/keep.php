<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Keep\PlansController;
use App\Http\Controllers\Api\V1\Enterprise\Keep\ProceduresController;
use App\Http\Controllers\Api\V1\Enterprise\Keep\ThingsController;
use Illuminate\Support\Facades\Route;

/** What a company hangs on, its plans for the day something is gone, and how things are done there. */
return [
    'company' => static function (): void {
        Route::middleware('permission:'.Permissions::ENTERPRISE_VIEW_OPERATIONS)->whereNumber(['thing', 'plan', 'exercise', 'procedure'])->group(static function (): void {
            Route::prefix('continuity')->name('continuity.')->group(static function (): void {
                Route::get('things', [ThingsController::class, 'index'])->name('things.index');
                Route::get('plans', [PlansController::class, 'index'])->name('plans.index');
                Route::get('plans/{plan}', [PlansController::class, 'show'])->name('plans.show');
                // What the owner of a plan decides on a trial is asked of them by name.
                Route::post('exercises/{exercise}/decision', [PlansController::class, 'decide'])->name('exercises.decide');

                Route::middleware('permission:'.Permissions::ENTERPRISE_KEEP_CONTINUITY)->group(static function (): void {
                    Route::post('look', [ThingsController::class, 'look'])->middleware('throttle:analytics')->name('look');
                    Route::post('things', [ThingsController::class, 'store'])->name('things.store');
                    Route::put('things/{thing}', [ThingsController::class, 'update'])->name('things.update');
                    Route::post('things/{thing}/risk', [ThingsController::class, 'risk'])->middleware('permission:'.Permissions::LEGAL_MANAGE_OBLIGATIONS)->name('things.risk');
                    Route::post('decide', [ThingsController::class, 'decide'])->name('decide');
                    Route::post('ties', [ThingsController::class, 'tie'])->name('ties.store');
                    Route::get('choices', [PlansController::class, 'choices'])->name('choices');
                    Route::post('plans', [PlansController::class, 'store'])->name('plans.store');
                    Route::post('plans/{plan}/versions', [PlansController::class, 'draft'])->name('plans.draft');
                    Route::put('plans/{plan}/draft', [PlansController::class, 'change'])->name('plans.change');
                    Route::post('plans/{plan}/approval', [PlansController::class, 'ask'])->name('plans.ask');
                    Route::put('plans/{plan}/owner', [PlansController::class, 'handTo'])->name('plans.hand');
                    Route::post('plans/{plan}/end', [PlansController::class, 'end'])->name('plans.end');
                    Route::post('plans/{plan}/exercises', [PlansController::class, 'exercised'])->name('plans.exercised');
                });
            });

            Route::prefix('procedures')->name('procedures.')->group(static function (): void {
                Route::get('{procedure}', [ProceduresController::class, 'show'])->name('show');

                Route::middleware('permission:'.Permissions::ENTERPRISE_KEEP_PROCEDURES)->group(static function (): void {
                    Route::get('choices', [ProceduresController::class, 'choices'])->name('choices');
                    Route::post('/', [ProceduresController::class, 'store'])->name('store');
                    Route::post('{procedure}/versions', [ProceduresController::class, 'draft'])->name('draft');
                    Route::put('{procedure}/draft', [ProceduresController::class, 'change'])->name('change');
                    Route::put('{procedure}/about', [ProceduresController::class, 'about'])->name('about');
                    Route::post('{procedure}/approval', [ProceduresController::class, 'ask'])->name('ask');
                    Route::post('{procedure}/end', [ProceduresController::class, 'end'])->name('end');
                });
            });
        });
    },
];
