<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Builder\ProposalsController;
use App\Http\Controllers\Api\V1\Enterprise\Builder\VersionsController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        $either = 'permission:'.Permissions::ENTERPRISE_BUILD_CONNECTORS.'|'.Permissions::ENTERPRISE_APPROVE_CONNECTORS;

        Route::prefix('builder')->name('builder.')->group(static function () use ($either): void {
            // What waits, what is in force and what it asks is for everybody who sees the center of this company.
            Route::get('versions', [VersionsController::class, 'index'])->name('versions.index');
            Route::get('versions/{version}', [VersionsController::class, 'show'])->whereNumber('version')->name('versions.show');

            Route::middleware($either)->group(static function (): void {
                Route::get('beginnings', [ProposalsController::class, 'beginnings'])->name('beginnings');
                Route::get('proposals', [ProposalsController::class, 'index'])->name('proposals.index');
                Route::get('proposals/{proposal}', [ProposalsController::class, 'show'])->whereNumber('proposal')->name('proposals.show');
            });

            Route::middleware('permission:'.Permissions::ENTERPRISE_BUILD_CONNECTORS)->group(static function (): void {
                Route::post('proposals', [ProposalsController::class, 'store'])->name('proposals.store');
                Route::delete('versions/{version}/request', [VersionsController::class, 'withdraw'])->whereNumber('version')->name('versions.withdraw');

                Route::prefix('proposals/{proposal}')->name('proposals.')->whereNumber('proposal')->group(static function (): void {
                    Route::delete('/', [ProposalsController::class, 'destroy'])->name('destroy');
                    Route::put('steps/{step}', [ProposalsController::class, 'step'])->where('step', '[a-z_]{3,12}')->name('step');
                    Route::post('lines', [ProposalsController::class, 'lines'])->name('lines');
                    Route::post('description', [ProposalsController::class, 'describe'])->name('describe');
                    Route::post('pages', [ProposalsController::class, 'pages'])->middleware('throttle:sync')->name('pages');
                    Route::post('matches', [ProposalsController::class, 'match'])->name('match');
                    Route::post('example', [ProposalsController::class, 'example'])->name('example');
                    // A right is typed for it: a password goes before, as where an account is given one.
                    Route::post('question', [ProposalsController::class, 'question'])->middleware(['reauth', 'throttle:sync'])->name('question');
                    Route::post('changes', [ProposalsController::class, 'changes'])->name('changes');
                    Route::post('version', [ProposalsController::class, 'handIn'])->name('hand_in');
                });
            });

            Route::prefix('versions/{version}')->name('versions.')->whereNumber('version')->group(static function (): void {
                Route::middleware('permission:'.Permissions::ENTERPRISE_APPROVE_CONNECTORS)->group(static function (): void {
                    Route::post('back', [VersionsController::class, 'goBack'])->middleware('reauth')->name('back');
                    Route::post('stop', [VersionsController::class, 'stop'])->name('stop');
                });
                Route::middleware(['permission:'.Permissions::ENTERPRISE_ADMINISTER, 'reauth'])->group(static function (): void {
                    Route::put('share', [VersionsController::class, 'share'])->name('share');
                    Route::delete('share', [VersionsController::class, 'keep'])->name('keep');
                });
            });
        });
    },
];
