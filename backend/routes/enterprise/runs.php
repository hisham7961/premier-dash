<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Runs\HealthController;
use App\Http\Controllers\Api\V1\Enterprise\Runs\RefusedController;
use App\Http\Controllers\Api\V1\Enterprise\Runs\RunsController;
use App\Http\Controllers\Api\V1\Enterprise\Runs\StopsController;
use App\Http\Controllers\Api\V1\Enterprise\Runs\StreamsController;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        Route::prefix('reading-stops')->name('reading_stops.')->middleware(['permission:'.Permissions::ENTERPRISE_ADMINISTER, 'reauth'])->group(static function (): void {
            Route::put('/', [StopsController::class, 'stopEverywhere'])->name('update');
            Route::delete('/', [StopsController::class, 'liftEverywhere'])->name('destroy');
        });
    },
    'company' => static function (): void {
        Route::get('sources/{source}/streams', [StreamsController::class, 'index'])->whereNumber('source')->name('streams.index');
        Route::get('accounts/{account}/health', [HealthController::class, 'show'])->whereNumber('account')->name('accounts.health');
        Route::get('runs', [RunsController::class, 'index'])->name('runs.index');
        Route::get('runs/{run}', [RunsController::class, 'show'])->whereNumber('run')->name('runs.show');
        Route::get('refused-rows', [RefusedController::class, 'index'])->name('refused_rows.index');
        Route::get('reading-stops', [StopsController::class, 'index'])->name('reading_stops.index');

        Route::middleware('permission:'.Permissions::ENTERPRISE_CONNECT)->group(static function (): void {
            Route::put('sources/{source}/streams/{dataset}', [StreamsController::class, 'update'])->whereNumber('source')->where('dataset', '[a-z][a-z0-9_]{1,63}')->name('streams.update');
            Route::post('sources/{source}/streams/{dataset}/runs', [StreamsController::class, 'ask'])->whereNumber('source')->where('dataset', '[a-z][a-z0-9_]{1,63}')->middleware('throttle:sync')->name('streams.ask');
            Route::put('runs/{run}/stop', [RunsController::class, 'stop'])->whereNumber('run')->name('runs.stop');
            Route::delete('runs/{run}/stop', [RunsController::class, 'goOn'])->whereNumber('run')->name('runs.go_on');
            Route::post('reading-stops', [StopsController::class, 'store'])->name('reading_stops.store');
            Route::post('reading-stops/{stop}/end', [StopsController::class, 'lift'])->whereNumber('stop')->name('reading_stops.end');
        });

        // What was read before is read otherwise from now on, and what was laid aside is settled.
        Route::middleware('permission:'.Permissions::ENTERPRISE_REPROCESS)->group(static function (): void {
            Route::post('sources/{source}/streams/{dataset}/replay', [StreamsController::class, 'replay'])->whereNumber('source')->where('dataset', '[a-z][a-z0-9_]{1,63}')->middleware(['reauth', 'throttle:sync'])->name('streams.replay');
            Route::post('refused-rows/play', [RefusedController::class, 'play'])->middleware('throttle:sync')->name('refused_rows.play');
            Route::post('refused-rows/{refused}/give-up', [RefusedController::class, 'giveUp'])->whereNumber('refused')->name('refused_rows.give_up');
        });
    },
];
