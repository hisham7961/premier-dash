<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Base\CenterController;
use App\Http\Middleware\EnterEnterpriseCompany;
use Illuminate\Support\Facades\Route;

$administer = ['permission:'.Permissions::ENTERPRISE_ADMINISTER, 'reauth'];

return [
    'center' => static function () use ($administer): void {
        Route::get('/', [CenterController::class, 'show'])->name('show');
        Route::put('switch', [CenterController::class, 'turnCenter'])->middleware($administer)->name('switch.update');
    },
    'company' => static function () use ($administer): void {
        Route::put('switch', [CenterController::class, 'turnCompany'])->withoutMiddleware('enterprise.company')
            ->middleware(['enterprise.company:'.EnterEnterpriseCompany::WHILE_OFF, ...$administer])->name('switch.update');
    },
];
