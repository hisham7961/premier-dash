<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Provision\LayoutController;
use App\Http\Controllers\Api\V1\Workforce\Provision\LayoutDraftController;
use App\Http\Controllers\Api\V1\Workforce\Provision\MyLookController;
use App\Http\Controllers\Api\V1\Workforce\Provision\RoomSetsController;
use App\Http\Controllers\Api\V1\Workforce\Provision\StaffMovesController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $arrange = 'permission:'.Permissions::WORKFORCE_DESIGN_OFFICE;

        Route::prefix('layout')->name('layout.')->whereNumber('number')->group(static function () use ($arrange): void {
            Route::get('/', [LayoutController::class, 'show'])->name('show');

            Route::middleware($arrange)->group(static function (): void {
                Route::get('choices', [LayoutController::class, 'choices'])->name('choices');
                Route::get('compare', [LayoutController::class, 'compare'])->name('compare');
                Route::get('versions', [LayoutController::class, 'versions'])->name('versions.index');
                Route::get('versions/{number}', [LayoutController::class, 'version'])->name('versions.show');
                Route::post('versions/{number}/restore', [LayoutController::class, 'goBack'])->name('versions.restore');
                Route::get('draft', [LayoutDraftController::class, 'show'])->name('draft.show');
                Route::post('draft', [LayoutDraftController::class, 'begin'])->name('draft.store');
                Route::put('draft', [LayoutDraftController::class, 'write'])->name('draft.update');
                Route::delete('draft', [LayoutDraftController::class, 'drop'])->name('draft.destroy');
                Route::post('draft/publish', [LayoutDraftController::class, 'publish'])->name('draft.publish');
                Route::put('modes', [LayoutController::class, 'keep'])->name('modes.update');
                Route::put('character', [LayoutController::class, 'character'])->name('character.update');
                Route::put('seats', [LayoutController::class, 'seat'])->name('seats.update');
                Route::post('seats/exchange', [LayoutController::class, 'exchange'])->name('seats.exchange');
            });
        });

        Route::prefix('room-sets')->name('room_sets.')->middleware($arrange)->whereNumber('set')->group(static function (): void {
            Route::get('/', [RoomSetsController::class, 'index'])->name('index');
            Route::post('/', [RoomSetsController::class, 'store'])->name('store');
            Route::put('{set}', [RoomSetsController::class, 'update'])->name('update');
            Route::delete('{set}', [RoomSetsController::class, 'destroy'])->name('destroy');
            Route::post('{set}/copy', [RoomSetsController::class, 'copy'])->name('copy');
        });

        // Which permission a move takes depends on where the employee stands, and `StaffDesk` asks for it.
        Route::prefix('deployments/{deployment}')->name('deployments.')->whereNumber('deployment')->group(static function () use ($arrange): void {
            Route::get('moves', [StaffMovesController::class, 'asked'])->name('moves');
            Route::post('transfer', [StaffMovesController::class, 'transfer'])->middleware('permission:'.Permissions::WORKFORCE_APPOINT.'|'.Permissions::WORKFORCE_STAFF)->name('transfer');
            Route::put('look', [StaffMovesController::class, 'look'])->middleware($arrange)->name('look');
        });
        Route::put('people/{person}/look', [StaffMovesController::class, 'ownLook'])->whereNumber('person')->name('people.look');
    },
    'mine' => static function (): void {
        Route::middleware('permission:'.Permissions::WORKFORCE_VIEW)->prefix('look')->name('look.')->group(static function (): void {
            Route::get('/', [MyLookController::class, 'show'])->name('show');
            Route::put('/', [MyLookController::class, 'update'])->name('update');
        });
    },
];
