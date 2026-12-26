<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Facts\KeepingController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        Route::middleware('permission:'.Permissions::ENTERPRISE_ADMINISTER)->group(static function (): void {
            Route::get('keeping', [KeepingController::class, 'index'])->name('keeping.index');
            Route::put('keeping/{dataset}', [KeepingController::class, 'choose'])->middleware('reauth')->name('keeping.choose');
            Route::post('forget', [KeepingController::class, 'forget'])->middleware('reauth')->name('forget');
        });
    },
];
