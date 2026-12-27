<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Treasury\AccountsController;
use Illuminate\Support\Facades\Route;

/** What a person says of the money at the banks of a company. The views of the treasury go by the door of all views. */
return [
    'company' => static function (): void {
        Route::prefix('treasury')->name('treasury.')->whereNumber(['account', 'restriction', 'movement'])->middleware(['permission:'.Permissions::ENTERPRISE_VIEW_TREASURY, 'permission:'.Permissions::FINANCE_VIEW_BANK_BALANCES])->group(static function (): void {
            Route::get('accounts', [AccountsController::class, 'index'])->name('accounts');
            Route::get('movements', [AccountsController::class, 'movements'])->name('movements');

            Route::middleware('permission:'.Permissions::ENTERPRISE_RECONCILE)->group(static function (): void {
                Route::post('accounts/{account}/restrictions', [AccountsController::class, 'restrict'])->name('restrict');
                Route::post('restrictions/{restriction}/end', [AccountsController::class, 'release'])->name('release');
                Route::post('accounts/{account}/journal', [AccountsController::class, 'journal'])->name('journal');
                Route::post('movements/{movement}/said', [AccountsController::class, 'say'])->name('movements.say');
                Route::post('movements/{movement}/said/undo', [AccountsController::class, 'takeBack'])->name('movements.undo');
            });
        });
    },
];
