<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketChoicesController;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketController;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketEntryController;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketFactController;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketFitController;
use App\Http\Controllers\Api\V1\Strategy\Markets\MarketGapController;
use App\Http\Controllers\Api\V1\Strategy\Markets\PartnerController;
use Illuminate\Support\Facades\Route;

/** Markets of one company: places, what is known of them, going in, what is missing there, and who could help. */
return [
    'company' => static function (): void {
        $follow = 'permission:'.Permissions::STRATEGY_MANAGE_WATCHLISTS;
        $judge = 'permission:'.Permissions::STRATEGY_EVALUATE_SOURCES;
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

        Route::name('markets.')->group(static function () use ($follow, $judge, $prepare): void {
            Route::get('markets', [MarketController::class, 'index'])->name('index');
            Route::post('markets', [MarketController::class, 'store'])->middleware($follow)->name('store');
            Route::get('markets/places', [MarketController::class, 'places'])->name('places');
            Route::get('markets/choices', [MarketChoicesController::class, 'index'])->name('choices');
            Route::get('market-papers', [MarketChoicesController::class, 'papers'])->middleware($judge)->name('papers');
            Route::get('market-comparison', [MarketFitController::class, 'compare'])->name('comparison');

            Route::prefix('markets/{market}')->whereNumber(['market', 'fact'])->group(static function () use ($follow, $judge, $prepare): void {
                Route::get('/', [MarketController::class, 'show'])->name('show');
                Route::patch('/', [MarketController::class, 'update'])->middleware($follow)->name('update');
                Route::post('decision', [MarketController::class, 'decide'])->middleware($follow)->name('decide');
                Route::post('reading', [MarketController::class, 'read'])->middleware($follow)->name('read');
                Route::get('facts', [MarketFactController::class, 'index'])->name('facts.index');
                Route::post('facts', [MarketFactController::class, 'store'])->middleware($judge)->name('facts.store');
                Route::get('facts/{fact}/evidence', [MarketFactController::class, 'evidence'])->name('facts.evidence');
                Route::get('series', [MarketFactController::class, 'series'])->name('series');
                Route::get('offers', [MarketFitController::class, 'offers'])->name('offers');
                Route::get('stock', [MarketFitController::class, 'stock'])->name('stock');
                Route::post('margins', [MarketFitController::class, 'margins'])->middleware($prepare)->name('margins');
            });

            Route::get('market-entries', [MarketEntryController::class, 'index'])->name('entries.index');
            Route::post('market-entries', [MarketEntryController::class, 'store'])->middleware($prepare)->name('entries.store');
            Route::post('market-entries/trial', [MarketEntryController::class, 'attempt'])->middleware($prepare)->name('entries.trial');

            Route::prefix('market-entries/{entry}')->whereNumber(['entry', 'version'])->group(static function () use ($prepare): void {
                Route::get('/', [MarketEntryController::class, 'show'])->name('entries.show');
                Route::post('versions', [MarketEntryController::class, 'revise'])->middleware($prepare)->name('entries.revise');
                Route::get('versions/{version}', [MarketEntryController::class, 'version'])->name('entries.version');
                Route::post('decision', [MarketEntryController::class, 'decide'])->middleware($prepare)->name('entries.decide');
                Route::post('tasks', [MarketEntryController::class, 'task'])->middleware($prepare)->name('entries.task');
            });

            Route::get('market-gaps', [MarketGapController::class, 'index'])->name('gaps.index');
            Route::post('market-gaps', [MarketGapController::class, 'store'])->middleware($judge)->name('gaps.store');
            Route::get('market-gaps/{gap}', [MarketGapController::class, 'show'])->whereNumber('gap')->name('gaps.show');
            Route::post('market-gaps/{gap}/decision', [MarketGapController::class, 'decide'])->whereNumber('gap')->middleware($judge)->name('gaps.decide');

            Route::get('partners', [PartnerController::class, 'index'])->name('partners.index');
            Route::post('partners', [PartnerController::class, 'store'])->middleware($judge)->name('partners.store');

            Route::prefix('partners/{party}')->whereNumber('party')->group(static function () use ($judge): void {
                Route::get('/', [PartnerController::class, 'show'])->name('partners.show');
                Route::patch('/', [PartnerController::class, 'update'])->middleware($judge)->name('partners.update');
                Route::put('checks/{point}', [PartnerController::class, 'check'])->where('point', '[a-z_]+')->middleware($judge)->name('partners.check');
                Route::post('decision', [PartnerController::class, 'decide'])->middleware($judge)->name('partners.decide');
            });
        });
    },
];
