<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Look\ExclusionController;
use App\Http\Controllers\Api\V1\Strategy\Look\FindController;
use App\Http\Controllers\Api\V1\Strategy\Look\ResearchController;
use App\Http\Controllers\Api\V1\Strategy\Look\WatchedController;
use App\Http\Controllers\Api\V1\Strategy\Look\WatchlistController;
use Illuminate\Support\Facades\Route;

/*
 * What a company goes looking for outside, what it finds, and what it follows from then on. Whoever opens the center
 * reads what was found and what changed. The words that left are for whoever may see the sources.
 */
return [
    'company' => static function (): void {
        Route::get('finds', [FindController::class, 'index'])->name('finds.index');
        Route::get('finds/{find}', [FindController::class, 'show'])->whereNumber('find')->name('finds.show');
        Route::get('exclusions', [ExclusionController::class, 'index'])->name('exclusions.index');
        Route::get('coverage', [WatchedController::class, 'coverage'])->name('coverage.show');
        Route::get('watchlists', [WatchlistController::class, 'index'])->name('watchlists.index');
        Route::get('watchlists/{watchlist}', [WatchlistController::class, 'show'])->whereNumber('watchlist')->name('watchlists.show');
        Route::get('watched/{item}', [WatchedController::class, 'show'])->whereNumber('item')->name('watched.show');
        Route::get('watch-changes', [WatchedController::class, 'changes'])->name('watch_changes.index');
        Route::get('watch-changes/{change}', [WatchedController::class, 'change'])->whereNumber('change')->name('watch_changes.show');

        Route::middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->group(static function (): void {
            Route::get('research', [ResearchController::class, 'show'])->name('research.show');
            Route::get('research/runs', [ResearchController::class, 'index'])->name('research.runs.index');
            Route::get('research/runs/{run}', [ResearchController::class, 'run'])->whereNumber('run')->name('research.runs.show');
            Route::get('research/searches', [ResearchController::class, 'searches'])->name('research.searches.index');
        });

        Route::middleware('permission:'.Permissions::STRATEGY_MANAGE_WATCHLISTS)->group(static function (): void {
            Route::middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->group(static function (): void {
                Route::post('research/plan', [ResearchController::class, 'plan'])->name('research.plan');
                Route::post('research/runs', [ResearchController::class, 'store'])->name('research.runs.store');
                Route::post('research/runs/{run}/stop', [ResearchController::class, 'stop'])->whereNumber('run')->name('research.runs.stop');
                Route::post('research/runs/{run}/again', [ResearchController::class, 'again'])->whereNumber('run')->name('research.runs.again');
            });
            Route::post('exclusions', [ExclusionController::class, 'store'])->name('exclusions.store');
            Route::post('exclusions/{exclusion}/lift', [ExclusionController::class, 'lift'])->whereNumber('exclusion')->name('exclusions.lift');
            Route::post('finds/{find}/watch', [WatchlistController::class, 'followFind'])->whereNumber('find')->name('finds.watch');
            Route::post('watchlists', [WatchlistController::class, 'store'])->name('watchlists.store');
            Route::put('watchlists/{watchlist}', [WatchlistController::class, 'update'])->whereNumber('watchlist')->name('watchlists.update');
            Route::post('watchlists/{watchlist}/state', [WatchlistController::class, 'turn'])->whereNumber('watchlist')->name('watchlists.turn');
            Route::post('watchlists/{watchlist}/items', [WatchlistController::class, 'follow'])->whereNumber('watchlist')->name('watchlists.follow');
            Route::put('watched/{item}', [WatchedController::class, 'update'])->whereNumber('item')->name('watched.update');
            Route::post('watched/{item}/state', [WatchedController::class, 'turn'])->whereNumber('item')->name('watched.turn');
            Route::post('watched/{item}/look', [WatchedController::class, 'look'])->whereNumber('item')->name('watched.look');
        });

        Route::middleware('permission:'.Permissions::STRATEGY_EVALUATE_SOURCES)->group(static function (): void {
            Route::post('finds/match-again', [FindController::class, 'matchAgain'])->name('finds.match_again');
            Route::post('finds/{find}/confirm', [FindController::class, 'confirm'])->whereNumber('find')->name('finds.confirm');
            Route::post('finds/{find}/exclude', [FindController::class, 'exclude'])->whereNumber('find')->name('finds.exclude');
            Route::post('finds/{find}/reject', [FindController::class, 'reject'])->whereNumber('find')->name('finds.reject');
            Route::post('finds/{find}/same-as', [FindController::class, 'sameAs'])->whereNumber('find')->name('finds.same_as');
            Route::post('finds/{find}/corrections', [FindController::class, 'correct'])->whereNumber('find')->name('finds.correct');
        });
    },
];
