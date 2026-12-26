<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Links\MatchesController;
use App\Http\Controllers\Api\V1\Enterprise\Links\ThingsController;
use Illuminate\Support\Facades\Route;

/** Which things are one: the questions that wait for a person, and what a thing is made of. */
return [
    'company' => static function (): void {
        Route::middleware('permission:'.Permissions::ENTERPRISE_MATCH)->group(static function (): void {
            Route::get('matches', [MatchesController::class, 'index'])->name('matches.index');
            Route::post('matches/several', [MatchesController::class, 'several'])->name('matches.several');
            Route::post('matches/look', [MatchesController::class, 'look'])->middleware('throttle:sync')->name('matches.look');

            Route::prefix('matches/{match}')->name('matches.')->whereNumber('match')->group(static function (): void {
                Route::get('/', [MatchesController::class, 'show'])->name('show');
                Route::post('confirm', [MatchesController::class, 'confirm'])->name('confirm');
                Route::post('reject', [MatchesController::class, 'reject'])->name('reject');
                Route::post('another', [MatchesController::class, 'another'])->name('another');
            });

            Route::get('things', [ThingsController::class, 'index'])->name('things.index');
            Route::post('things/changes/{change}/undo', [ThingsController::class, 'undo'])->whereNumber('change')->name('things.undo');

            Route::prefix('things/{thing}')->name('things.')->whereNumber('thing')->group(static function (): void {
                Route::get('/', [ThingsController::class, 'show'])->name('show');
                Route::post('split', [ThingsController::class, 'split'])->name('split');
                Route::post('join', [ThingsController::class, 'join'])->name('join');
            });
        });
    },
];
