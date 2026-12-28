<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Center\HoldersController;
use Illuminate\Support\Facades\Route;

/* What the pages of the integration center ask beside the addresses of the pieces they show. */
return [
    'company' => static function (): void {
        Route::get('holders', [HoldersController::class, 'index'])->middleware('permission:'.Permissions::ENTERPRISE_ADMINISTER)->name('holders.index');
    },
];
