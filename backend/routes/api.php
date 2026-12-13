<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\DeviceController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorSetupController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\DashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Everything the web dashboard and the mobile app use. There is no public
| registration endpoint and there never will be: accounts are created by the
| owner. Every route below either signs someone in or requires a token.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    /*
    | Unauthenticated: sign-in only.
    */
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('login', LoginController::class)
            ->middleware('throttle:login')
            ->name('login');

        Route::post('login/two-factor', TwoFactorChallengeController::class)
            ->middleware('throttle:two-factor')
            ->name('login.two-factor');
    });

    /*
    | Authenticated.
    */
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {

        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::get('me', [SessionController::class, 'me'])->name('me');
            Route::post('logout', [SessionController::class, 'logout'])->name('logout');
            Route::post('logout-all', [SessionController::class, 'logoutAll'])->name('logout-all');

            Route::get('sessions', [SessionController::class, 'sessions'])->name('sessions');
            Route::delete('sessions/{token}', [SessionController::class, 'revokeSession'])
                ->whereNumber('token')
                ->name('sessions.revoke');

            Route::put('password', [PasswordController::class, 'update'])->name('password.update');

            Route::prefix('two-factor')->name('two-factor.')->group(function (): void {
                Route::post('begin', [TwoFactorSetupController::class, 'begin'])->name('begin');
                Route::post('confirm', [TwoFactorSetupController::class, 'confirm'])->name('confirm');
                Route::post('recovery-codes', [TwoFactorSetupController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
                Route::delete('/', [TwoFactorSetupController::class, 'disable'])->name('disable');
            });

            Route::prefix('devices')->name('devices.')->group(function (): void {
                Route::get('/', [DeviceController::class, 'index'])->name('index');
                Route::post('/', [DeviceController::class, 'store'])->name('store');
                Route::delete('{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('destroy');
            });
        });

        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');

        /*
        | Analytics. Each endpoint gates on the broadest permission its payload needs; the
        | individual figures inside gate again where they are assembled, so a route added
        | without the right middleware still cannot leak a sensitive number.
        */
        Route::get('dashboard', [DashboardController::class, 'dashboard'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::get('sales', [DashboardController::class, 'sales'])
            ->middleware('permission:sales.view')
            ->name('sales');

        Route::get('finance', [DashboardController::class, 'finance'])
            ->middleware('permission:finance.view')
            ->name('finance');

        Route::get('inventory', [DashboardController::class, 'inventory'])
            ->middleware('permission:inventory.view')
            ->name('inventory');
    });
});
