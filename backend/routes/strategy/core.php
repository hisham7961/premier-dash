<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Center\ScoreModelController;
use App\Http\Controllers\Api\V1\Strategy\Center\SwitchController;
use App\Http\Middleware\EnterStrategyCompany;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        Route::get('score-models', [ScoreModelController::class, 'index'])->name('score_models.index');
        Route::post('score-models/{model}/proposals', [ScoreModelController::class, 'propose'])->where('model', '[a-z0-9_.]+')
            ->middleware(['permission:'.Permissions::STRATEGY_ADMINISTER, 'reauth'])->name('score_models.propose');
    },
    'center' => static function (): void {
        $administer = ['permission:'.Permissions::STRATEGY_ADMINISTER, 'reauth'];

        Route::get('switch', [SwitchController::class, 'show'])->name('switch.show');
        Route::put('switch', [SwitchController::class, 'turnCenter'])->middleware($administer)->name('switch.update');
        Route::put('companies/{entity}/switch', [SwitchController::class, 'turnCompany'])->whereNumber('entity')
            ->middleware(['strategy.company:'.EnterStrategyCompany::WHILE_OFF, ...$administer])->name('companies.switch.update');
    },
];
