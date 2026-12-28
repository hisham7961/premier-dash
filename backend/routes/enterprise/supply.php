<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Supply\SupplyRulesController;
use Illuminate\Support\Facades\Route;

/*
 * What a company says of its supply. Whoever may see supply reads it, and whoever keeps the terms says it: a second person
 * answers what changes a cost or a score. A difference between a count and the books needs the right to see the books.
 */
return [
    'company' => static function (): void {
        Route::name('supply.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW_SUPPLY)->group(static function (): void {
            Route::get('supply-rules', [SupplyRulesController::class, 'index'])->name('rules');
            Route::get('supply-rules/consignments', [SupplyRulesController::class, 'consignments'])->name('consignments');
            Route::get('stock-differences', [SupplyRulesController::class, 'differences'])->middleware('permission:'.Permissions::INVENTORY_VIEW)->name('differences');

            Route::middleware('permission:'.Permissions::ENTERPRISE_KEEP_TERMS)->group(static function (): void {
                Route::post('supply-rules', [SupplyRulesController::class, 'say'])->name('rules.say');
                Route::post('supply-rules/{rule}/end', [SupplyRulesController::class, 'end'])->whereNumber('rule')->name('rules.end');
            });

            Route::post('stock-differences/looks', [SupplyRulesController::class, 'look'])->middleware(['permission:'.Permissions::INVENTORY_VIEW, 'permission:'.Permissions::ENTERPRISE_RECONCILE])->name('look');
        });
    },
];
