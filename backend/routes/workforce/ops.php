<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Ops\SchedulesController;
use App\Http\Controllers\Api\V1\Workforce\Ops\TowerController;
use Illuminate\Support\Facades\Route;

/*
| What goes on in an office, what comes again, what was heard, and how the running of it stands.
*/

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $schedule = 'permission:'.Permissions::WORKFORCE_SCHEDULE;

        Route::get('tower', [TowerController::class, 'show'])->middleware($view)->name('tower.show');
        Route::get('tower/{count}', [TowerController::class, 'count'])->where('count', '[a-z]+\.[a-z_]+')->middleware($view)->name('tower.count');
        Route::get('day', [TowerController::class, 'day'])->middleware($view)->name('tower.day');
        Route::get('heard', [TowerController::class, 'heard'])->middleware($view)->name('tower.heard');
        Route::get('health', [TowerController::class, 'health'])->middleware('permission:'.implode('|', [Permissions::WORKFORCE_STOP, Permissions::WORKFORCE_GOVERN, Permissions::WORKFORCE_ADMINISTER]))->name('tower.health');

        Route::prefix('schedules')->name('schedules.')->whereNumber('schedule')->controller(SchedulesController::class)->group(static function () use ($view, $schedule): void {
            Route::get('/', 'index')->middleware($view)->name('index');
            Route::get('coming', 'coming')->middleware($view)->name('coming');
            Route::get('{schedule}', 'show')->middleware($view)->name('show');

            Route::middleware($schedule)->group(static function (): void {
                Route::get('whom', 'whom')->name('whom');
                Route::get('fits', 'fits')->name('fits');
                Route::get('when', 'when')->name('when');
                Route::put('quiet-hours', 'quiet')->name('quiet');
                Route::post('/', 'store')->name('store');
                Route::patch('{schedule}', 'update')->name('update');
                Route::post('{schedule}/turn-on', 'turnOn')->name('turn_on');
                Route::post('{schedule}/pause', 'pause')->name('pause');
                Route::post('{schedule}/go-on', 'goOn')->name('go_on');
                Route::post('{schedule}/end', 'end')->name('end');
            });
        });
    },
    'center' => static function (): void {
        Route::get('running', [TowerController::class, 'healthOfThePlatform'])->middleware('permission:'.Permissions::WORKFORCE_ADMINISTER)->name('running');
    },
    'mine' => static function (): void {
        Route::get('tower', [TowerController::class, 'beside'])->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('tower');
    },
];
