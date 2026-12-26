<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Trust\AuthoritiesController;
use App\Http\Controllers\Api\V1\Enterprise\Trust\FigureOriginController;
use App\Http\Controllers\Api\V1\Enterprise\Trust\QuestionsController;
use Illuminate\Support\Facades\Route;

/** How far the data can be trusted: who is believed, what contradicts, what changed, and where a figure comes from. */
return [
    'company' => static function (): void {
        Route::prefix('trust')->name('trust.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW_TRUST)->group(static function (): void {
            Route::get('authorities', [AuthoritiesController::class, 'index'])->name('authorities.index');
            Route::get('targets', [AuthoritiesController::class, 'targets'])->name('targets.index');
            Route::get('conflicts', [QuestionsController::class, 'conflicts'])->name('conflicts.index');
            Route::get('conflicts/{conflict}', [QuestionsController::class, 'conflict'])->whereNumber('conflict')->name('conflicts.show');
            Route::get('drifts', [QuestionsController::class, 'drifts'])->name('drifts.index');

            Route::middleware('permission:'.Permissions::ENTERPRISE_SET_AUTHORITY)->group(static function (): void {
                Route::post('authorities/preview', [AuthoritiesController::class, 'preview'])->name('authorities.preview');
                Route::post('authorities', [AuthoritiesController::class, 'propose'])->name('authorities.propose');
                Route::post('targets', [AuthoritiesController::class, 'expect'])->name('targets.propose');
                Route::post('conflicts/{conflict}/decide', [QuestionsController::class, 'decide'])->whereNumber('conflict')->name('conflicts.decide');
                Route::post('drifts/{drift}/look', [QuestionsController::class, 'looked'])->whereNumber('drift')->name('drifts.look');
            });
        });
    },
    'views' => static function (): void {
        Route::get('figures/{figure}/trace', [FigureOriginController::class, 'show'])->where('figure', '[a-z0-9_]+')->middleware(['permission:'.Permissions::ENTERPRISE_VIEW_TRUST, 'throttle:analytics'])->name('figures.trace');
    },
];
