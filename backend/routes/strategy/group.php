<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Group\CapitalController;
use App\Http\Controllers\Api\V1\Strategy\Group\CapitalOptionsController;
use App\Http\Controllers\Api\V1\Strategy\Group\GroupRecordsController;
use App\Http\Controllers\Api\V1\Strategy\Group\PortfolioController;
use App\Models\StrategyGroupView;
use Illuminate\Support\Facades\Route;

/** Several companies beside one another, and what one of them would use capital for. */
return [
    'company' => static function (): void {
        Route::prefix('capital-options')->name('capital_options.')->middleware('permission:'.Permissions::STRATEGY_VIEW_FINANCE)->group(static function (): void {
            $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

            Route::get('/', [CapitalOptionsController::class, 'index'])->name('index');
            Route::post('/', [CapitalOptionsController::class, 'store'])->middleware($prepare)->name('store');
            Route::get('{option}', [CapitalOptionsController::class, 'show'])->whereNumber('option')->name('show');
            Route::put('{option}', [CapitalOptionsController::class, 'update'])->whereNumber('option')->middleware($prepare)->name('update');
            Route::post('{option}/state', [CapitalOptionsController::class, 'move'])->whereNumber('option')->middleware($prepare)->name('move');
        });
    },
    'group' => static function (): void {
        $finance = 'permission:'.Permissions::STRATEGY_VIEW_FINANCE;
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

        Route::middleware('throttle:analytics')->group(static function () use ($finance): void {
            Route::get('overview', [PortfolioController::class, 'overview'])->name('overview');
            Route::get('performance', [PortfolioController::class, 'performance'])->middleware($finance)->name('performance');
            Route::get('ahead', [PortfolioController::class, 'ahead'])->middleware($finance)->name('ahead');
            Route::get('regions', [PortfolioController::class, 'regions'])->middleware($finance)->name('regions');
            Route::get('reports', [PortfolioController::class, 'reports'])->middleware($finance)->name('reports');
            Route::get('ground', [PortfolioController::class, 'ground'])->name('ground');
            Route::post('capital/laid', [CapitalController::class, 'laid'])->middleware($finance)->name('capital.laid');
        });
        Route::post('export', [PortfolioController::class, 'export'])
            ->middleware([$finance, 'permission:'.Permissions::STRATEGY_EXPORT, 'permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,ad_hoc'])->name('export');

        Route::get('capital', [CapitalController::class, 'index'])->middleware($finance)->name('capital.index');
        Route::post('capital/ties', [CapitalController::class, 'tie'])->middleware([$finance, $prepare])->name('capital.ties.store');
        Route::delete('capital/ties/{tie}', [CapitalController::class, 'untie'])->whereNumber('tie')->middleware([$finance, $prepare])->name('capital.ties.destroy');

        // A record of a kind that rests on figures is not found without the right to them, so the door asks for none.
        Route::prefix('records')->name('records.')->group(static function () use ($prepare): void {
            Route::get('/', [GroupRecordsController::class, 'index'])->name('index');
            Route::post('{kind}', [GroupRecordsController::class, 'store'])->whereIn('kind', StrategyGroupView::KINDS)->middleware($prepare)->name('store');
            Route::get('{record}', [GroupRecordsController::class, 'show'])->whereNumber('record')->middleware('throttle:analytics')->name('show');
            Route::put('{record}', [GroupRecordsController::class, 'update'])->whereNumber('record')->middleware($prepare)->name('update');
            Route::post('{record}/state', [GroupRecordsController::class, 'move'])->whereNumber('record')->middleware($prepare)->name('move');
            Route::get('{record}/versions', [GroupRecordsController::class, 'versions'])->whereNumber('record')->name('versions');
        });
    },
];
