<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Tower\AlertsController;
use App\Http\Controllers\Api\V1\Enterprise\Tower\RequestsController;
use Illuminate\Support\Facades\Route;

/** One alert of the tower and what is done with it, and one request that waits. Who may do what is asked of the thing behind it, see `AlertDesk`. */
return [
    'company' => static function (): void {
        Route::prefix('tower/alerts')->name('tower.alerts.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW)->where(['alert' => '[a-z][a-z._]*-\d{1,18}'])->group(static function (): void {
            Route::get('{alert}', [AlertsController::class, 'show'])->name('show');
            Route::post('{alert}/take', [AlertsController::class, 'take'])->name('take');
            Route::post('{alert}/put-off', [AlertsController::class, 'putOff'])->name('put_off');
            Route::post('{alert}/wake', [AlertsController::class, 'wake'])->name('wake');
            Route::post('{alert}/close', [AlertsController::class, 'close'])->name('close');
        });

        // What each request takes is asked by the gate, which knows it for every kind of request.
        Route::prefix('tower/requests/{approval}')->name('tower.requests.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW)->whereNumber('approval')->group(static function (): void {
            Route::get('/', [RequestsController::class, 'show'])->name('show');
            Route::post('approval', [RequestsController::class, 'approve'])->middleware(['reauth', 'guardrail:approval.grant'])->name('approve');
            Route::post('refusal', [RequestsController::class, 'reject'])->name('reject');
            Route::post('withdrawal', [RequestsController::class, 'withdraw'])->name('withdraw');
        });
    },
];
