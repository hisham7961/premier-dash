<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Tower\AlertsController;
use Illuminate\Support\Facades\Route;

/** One alert of the tower and what is done with it. Who may do what is asked of the thing behind it, see `AlertDesk`. */
return [
    'company' => static function (): void {
        Route::prefix('tower/alerts')->name('tower.alerts.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW)->where(['alert' => '[a-z][a-z._]*-\d{1,18}'])->group(static function (): void {
            Route::get('{alert}', [AlertsController::class, 'show'])->name('show');
            Route::post('{alert}/take', [AlertsController::class, 'take'])->name('take');
            Route::post('{alert}/put-off', [AlertsController::class, 'putOff'])->name('put_off');
            Route::post('{alert}/wake', [AlertsController::class, 'wake'])->name('wake');
            Route::post('{alert}/close', [AlertsController::class, 'close'])->name('close');
        });
    },
];
