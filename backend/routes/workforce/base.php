<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Base\OfficesController;
use App\Http\Middleware\EnterWorkforceOffice;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        $administer = ['permission:'.Permissions::WORKFORCE_ADMINISTER, 'reauth'];

        Route::get('offices', [OfficesController::class, 'index'])->name('offices.index');
        Route::post('offices', [OfficesController::class, 'store'])->middleware($administer)->name('offices.store');
        Route::put('switch', [OfficesController::class, 'turnCenter'])->middleware($administer)->name('switch.update');
    },
    'office' => static function (): void {
        Route::put('state', [OfficesController::class, 'put'])->withoutMiddleware('workforce.office')
            ->middleware(['workforce.office:'.EnterWorkforceOffice::WHILE_OFF, 'permission:'.Permissions::WORKFORCE_ADMINISTER.'|'.Permissions::WORKFORCE_STOP, 'reauth'])->name('state.update');
    },
];
