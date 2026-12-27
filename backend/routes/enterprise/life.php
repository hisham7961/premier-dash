<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Connect\Life\DiagnosisFile;
use App\Http\Controllers\Api\V1\Enterprise\Life\BudgetsController;
use App\Http\Controllers\Api\V1\Enterprise\Life\DiagnosisController;
use App\Http\Controllers\Api\V1\Enterprise\Life\MovesController;
use App\Http\Controllers\Api\V1\Enterprise\Life\StoragesController;
use App\Http\Controllers\Api\V1\Enterprise\Life\VersionsController;
use Illuminate\Support\Facades\Route;

/*
| An account from its first page to its last day. Whoever touches a right gives a password again.
*/
return [
    'company' => static function (): void {
        Route::prefix('accounts/{account}')->name('accounts.')->whereNumber('account')->group(static function (): void {
            Route::get('life', [MovesController::class, 'show'])->name('life');

            Route::middleware('permission:'.Permissions::ENTERPRISE_CONNECT)->group(static function (): void {
                Route::middleware('throttle:sync')->group(static function (): void {
                    // Each of these asks the provider.
                    Route::post('test', [MovesController::class, 'test'])->name('test');
                    Route::put('right', [MovesController::class, 'rotate'])->middleware('reauth')->name('rotate');
                    Route::post('right', [MovesController::class, 'renew'])->middleware('reauth')->name('renew');
                    Route::put('version', [VersionsController::class, 'move'])->name('versions.move');
                });
                Route::post('proof', [MovesController::class, 'confirm'])->name('confirm');
                Route::post('activate', [MovesController::class, 'activate'])->name('activate');
                Route::post('pause', [MovesController::class, 'pause'])->name('pause');
                Route::post('resume', [MovesController::class, 'resume'])->name('resume');
                Route::post('disconnect', [MovesController::class, 'disconnect'])->middleware('reauth')->name('disconnect');
                Route::post('retire', [MovesController::class, 'retire'])->middleware('reauth')->name('retire');

                Route::put('storages/{storage}', [StoragesController::class, 'decide'])->whereNumber('storage')->middleware('reauth')->name('storages.decide');

                Route::get('versions/{version}', [VersionsController::class, 'show'])->whereNumber('version')->name('versions.show');
                Route::delete('version', [VersionsController::class, 'back'])->name('versions.back');
                Route::get('words', [VersionsController::class, 'words'])->name('words.index');

                Route::get('budget', [BudgetsController::class, 'show'])->name('budget.show');
                Route::post('budget', [BudgetsController::class, 'store'])->name('budget.store');
                Route::delete('budget', [BudgetsController::class, 'destroy'])->name('budget.destroy');

                Route::get('diagnosis', [DiagnosisController::class, 'show'])->name('diagnosis.show');
                Route::post('diagnosis/file', [DiagnosisController::class, 'file'])->middleware(['throttle:exports', 'guardrail:export.produce,'.DiagnosisFile::VIEW])->name('diagnosis.file');
            });

            Route::post('words/{drift}', [VersionsController::class, 'describe'])->whereNumber('drift')->middleware('permission:'.Permissions::ENTERPRISE_BUILD_CONNECTORS)->name('words.describe');
            Route::post('rights', [MovesController::class, 'allow'])->middleware(['permission:'.Permissions::ENTERPRISE_APPROVE_CONNECTORS, 'reauth'])->name('rights.allow');
        });

        Route::get('reading-stops/{stop}/look', [DiagnosisController::class, 'beforeItGoesOn'])->whereNumber('stop')->name('reading_stops.look');
    },
];
