<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Wire\AccountsController;
use App\Http\Controllers\Api\V1\Enterprise\Wire\ConnectorsController;
use App\Http\Controllers\Api\V1\Enterprise\Wire\HostsController;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SourcesController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        Route::get('connectors', [ConnectorsController::class, 'index'])->name('connectors.index');
        Route::get('connectors/{provider}', [ConnectorsController::class, 'show'])->where('provider', '[a-z][a-z0-9_]{1,63}')->name('connectors.show');

        Route::get('accounts', [AccountsController::class, 'index'])->name('accounts.index');
        Route::get('accounts/{account}', [AccountsController::class, 'show'])->whereNumber('account')->name('accounts.show');
        Route::get('sources', [SourcesController::class, 'index'])->name('sources.index');
        Route::get('sources/{source}', [SourcesController::class, 'show'])->whereNumber('source')->name('sources.show');
        Route::get('hosts', [HostsController::class, 'index'])->name('hosts.index');

        Route::middleware('permission:'.Permissions::ENTERPRISE_CONNECT)->group(static function (): void {
            Route::post('accounts', [AccountsController::class, 'store'])->name('accounts.store');
            Route::post('hosts', [HostsController::class, 'store'])->name('hosts.store');

            Route::prefix('accounts/{account}')->name('accounts.')->whereNumber('account')->group(static function (): void {
                Route::patch('/', [AccountsController::class, 'update'])->name('update');
                Route::put('secrets', [AccountsController::class, 'giveSecrets'])->middleware('reauth')->name('secrets.update');
                Route::delete('secrets', [AccountsController::class, 'takeBackSecrets'])->name('secrets.destroy');
                Route::post('consent', [AccountsController::class, 'beginConsent'])->middleware('reauth')->name('consent.begin');
                // They come from the page of the provider. That it is they who began it is proven by the word they bring back.
                Route::put('consent', [AccountsController::class, 'endConsent'])->name('consent.end');
                Route::post('sources', [AccountsController::class, 'findSources'])->middleware('throttle:sync')->name('sources.find');
            });
        });

        Route::prefix('sources/{source}/company')->name('sources.')->whereNumber('source')->middleware('permission:'.Permissions::ENTERPRISE_ASSIGN_SOURCES)->group(static function (): void {
            Route::put('/', [SourcesController::class, 'give'])->name('give');
            Route::delete('/', [SourcesController::class, 'takeBack'])->name('take_back');
        });

        Route::prefix('hosts/{host}')->name('hosts.')->whereNumber('host')->middleware(['permission:'.Permissions::ENTERPRISE_ADMINISTER, 'reauth'])->group(static function (): void {
            Route::put('decision', [HostsController::class, 'decide'])->name('decide');
            Route::delete('/', [HostsController::class, 'takeBack'])->name('destroy');
        });
    },
];
