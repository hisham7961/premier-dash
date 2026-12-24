<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Rivals\RivalAheadController;
use App\Http\Controllers\Api\V1\Strategy\Rivals\RivalComparisonController;
use App\Http\Controllers\Api\V1\Strategy\Rivals\RivalController;
use App\Http\Controllers\Api\V1\Strategy\Rivals\RivalPageController;
use App\Http\Controllers\Api\V1\Strategy\Rivals\RivalRecordController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        $follow = 'permission:'.Permissions::STRATEGY_MANAGE_WATCHLISTS;
        $judge = 'permission:'.Permissions::STRATEGY_EVALUATE_SOURCES;
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

        Route::name('rivals.')->group(static function () use ($follow, $judge, $prepare): void {
            Route::get('rivals', [RivalController::class, 'index'])->name('index');
            Route::post('rivals', [RivalController::class, 'store'])->middleware($follow)->name('store');

            Route::prefix('rivals/{party}')->whereNumber(['party', 'item', 'page'])->group(static function () use ($follow, $judge): void {
                Route::get('/', [RivalController::class, 'show'])->name('show');
                Route::patch('/', [RivalController::class, 'update'])->middleware($judge)->name('update');
                Route::post('decision', [RivalController::class, 'decide'])->middleware($judge)->name('decide');
                Route::post('reading', [RivalController::class, 'read'])->middleware($follow)->name('read');

                Route::get('items', [RivalRecordController::class, 'items'])->name('items.index');
                Route::post('items', [RivalRecordController::class, 'storeItem'])->middleware($judge)->name('items.store');
                Route::get('items/{item}', [RivalRecordController::class, 'item'])->name('items.show');
                Route::post('items/{item}/prices', [RivalRecordController::class, 'storePrice'])->middleware($judge)->name('prices.store');
                Route::get('sightings', [RivalRecordController::class, 'sightings'])->name('sightings.index');
                Route::post('sightings', [RivalRecordController::class, 'storeSighting'])->middleware($judge)->name('sightings.store');
                Route::get('evidence', [RivalRecordController::class, 'evidence'])->name('evidence');

                Route::get('pages', [RivalPageController::class, 'index'])->name('pages.index');
                Route::post('pages', [RivalPageController::class, 'store'])->middleware($follow)->name('pages.store');
                Route::delete('pages/{page}', [RivalPageController::class, 'destroy'])->middleware($follow)->name('pages.destroy');
            });

            Route::get('rival-comparisons', [RivalComparisonController::class, 'show'])->name('comparisons.show');
            Route::get('rival-comparisons/series', [RivalComparisonController::class, 'series'])->name('comparisons.series');
            Route::get('rival-matches', [RivalComparisonController::class, 'matches'])->name('matches.index');
            Route::put('rival-matches', [RivalComparisonController::class, 'decide'])->middleware($judge)->name('matches.decide');

            Route::whereNumber(['change', 'outlook', 'response'])->group(static function () use ($prepare): void {
                Route::get('rival-changes', [RivalAheadController::class, 'changes'])->name('changes.index');
                Route::get('rival-changes/{change}/effect', [RivalAheadController::class, 'effectOfAChange'])->name('changes.effect');
                Route::get('rival-outlooks', [RivalAheadController::class, 'outlooks'])->name('outlooks.index');
                Route::get('rival-outlooks/{outlook}/effect', [RivalAheadController::class, 'effectOfAnOutlook'])->name('outlooks.effect');
                Route::post('rival-outlooks/{outlook}/watch', [RivalAheadController::class, 'watch'])->middleware($prepare)->name('outlooks.watch');

                Route::get('rival-responses', [RivalAheadController::class, 'responses'])->name('responses.index');
                Route::post('rival-responses', [RivalAheadController::class, 'choose'])->middleware($prepare)->name('responses.store');
                Route::get('rival-responses/{response}', [RivalAheadController::class, 'response'])->name('responses.show');
                Route::patch('rival-responses/{response}', [RivalAheadController::class, 'move'])->middleware($prepare)->name('responses.update');
            });
        });
    },
];
