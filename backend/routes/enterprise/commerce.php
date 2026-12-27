<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Commerce\PriceRulesController;
use Illuminate\Support\Facades\Route;

/*
 * What a company says of its prices. Whoever may see selling reads it, and whoever keeps the terms proposes. A second
 * person answers on the page of approvals.
 */
return [
    'company' => static function (): void {
        Route::prefix('price-rules')->name('price_rules.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW_COMMERCE)->group(static function (): void {
            Route::get('/', [PriceRulesController::class, 'index'])->name('index');
            Route::get('articles', [PriceRulesController::class, 'articles'])->name('articles');

            Route::middleware('permission:'.Permissions::ENTERPRISE_KEEP_TERMS)->group(static function (): void {
                Route::post('/', [PriceRulesController::class, 'propose'])->name('propose');
                Route::post('{rule}/end', [PriceRulesController::class, 'end'])->whereNumber('rule')->name('end');
            });
        });
    },
];
