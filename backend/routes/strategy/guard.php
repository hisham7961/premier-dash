<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Guard\Guardians;
use App\Http\Controllers\Api\V1\Strategy\Guard\GuardiansController;
use App\Http\Controllers\Api\V1\Strategy\Guard\IncidentsController;
use App\Http\Controllers\Api\V1\Strategy\Guard\RemediesController;
use Illuminate\Support\Facades\Route;

/** The guardians of a company, what they found, and what is done about it. */
return [
    'company' => static function (): void {
        Route::prefix('guard')->name('guard.')->group(static function (): void {
            $administer = ['permission:'.Permissions::STRATEGY_ADMINISTER, 'reauth'];
            $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

            Route::get('/', [GuardiansController::class, 'index'])->name('index');
            Route::get('guardians/{guardian}', [GuardiansController::class, 'show'])->whereIn('guardian', Guardians::EVERY)->name('guardians.show');
            Route::put('guardians/{guardian}', [GuardiansController::class, 'update'])->whereIn('guardian', Guardians::EVERY)->middleware($administer)->name('guardians.update');
            Route::get('guardians/{guardian}/people', [GuardiansController::class, 'people'])->whereIn('guardian', Guardians::EVERY)->middleware($administer[0])->name('guardians.people');
            Route::post('guardians/{guardian}/proposals', [GuardiansController::class, 'propose'])->whereIn('guardian', Guardians::EVERY)->middleware($administer)->name('guardians.propose');
            Route::post('guardians/{guardian}/look', [GuardiansController::class, 'look'])->whereIn('guardian', Guardians::EVERY)->middleware([$prepare, 'throttle:20,1'])->name('guardians.look');
            Route::post('proposals/{proposal}/dismiss', [GuardiansController::class, 'dismiss'])->whereNumber('proposal')->middleware($administer)->name('proposals.dismiss');
            Route::get('runs/{run}', [GuardiansController::class, 'run'])->whereNumber('run')->name('runs.show');

            Route::get('incidents', [IncidentsController::class, 'index'])->name('incidents.index');
            Route::get('incidents/{incident}', [IncidentsController::class, 'show'])->whereNumber('incident')->name('incidents.show');
            Route::get('incidents/{incident}/course', [IncidentsController::class, 'course'])->whereNumber('incident')->middleware('throttle:analytics')->name('incidents.course');
            Route::get('incidents/{incident}/people', [IncidentsController::class, 'people'])->whereNumber('incident')->middleware($prepare)->name('incidents.people');

            foreach (['take', 'snooze', 'mute', 'wake', 'close', 'judge'] as $act) {
                Route::post('incidents/{incident}/'.$act, [IncidentsController::class, $act])->whereNumber('incident')->middleware($prepare)->name('incidents.'.$act);
            }

            Route::get('remedies', [RemediesController::class, 'index'])->name('remedies.index');
            Route::get('remedies/{remedy}', [RemediesController::class, 'show'])->whereNumber('remedy')->name('remedies.show');

            foreach (['choose', 'start', 'done', 'drop'] as $act) {
                Route::post('remedies/{remedy}/'.$act, [RemediesController::class, $act])->whereNumber('remedy')->middleware($prepare)->name('remedies.'.$act);
            }

            Route::put('remedies/{remedy}/cost', [RemediesController::class, 'cost'])->whereNumber('remedy')->middleware($prepare)->name('remedies.cost');
            Route::delete('remedies/{remedy}/cost', [RemediesController::class, 'takeCostBack'])->whereNumber('remedy')->middleware($prepare)->name('remedies.cost.take-back');

            Route::get('forecasts', [RemediesController::class, 'forecasts'])->name('forecasts.index');
        });
    },
];
