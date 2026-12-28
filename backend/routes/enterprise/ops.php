<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Operations\AgreementsController;
use App\Http\Controllers\Api\V1\Enterprise\Operations\HypothesesController;
use Illuminate\Support\Facades\Route;

/** What a person says of the money at the banks of a company. The views of the treasury go by the door of all views. */
return [
    'company' => static function (): void {
        Route::prefix('operations')->name('operations.')->whereNumber(['version', 'target', 'exception', 'hypothesis'])->middleware('permission:'.Permissions::ENTERPRISE_VIEW_OPERATIONS)->group(static function (): void {
            Route::get('agreements', [AgreementsController::class, 'index'])->name('agreements');
            Route::get('hypotheses', [HypothesesController::class, 'index'])->name('hypotheses');

            Route::middleware('permission:'.Permissions::ENTERPRISE_IMPROVE)->group(static function (): void {
                Route::post('processes', [AgreementsController::class, 'propose'])->name('processes.propose');
                Route::post('processes/{version}/end', [AgreementsController::class, 'end'])->name('processes.end');
                Route::post('targets', [AgreementsController::class, 'target'])->name('targets.propose');
                Route::post('targets/{target}/end', [AgreementsController::class, 'endTarget'])->name('targets.end');
                Route::post('targets/{target}/exceptions', [AgreementsController::class, 'except'])->name('targets.except');
                Route::post('exceptions/{exception}/end', [AgreementsController::class, 'exceptNoMore'])->name('exceptions.end');
                Route::post('hypotheses', [HypothesesController::class, 'store'])->name('hypotheses.say');
                Route::post('hypotheses/{hypothesis}/evidence', [HypothesesController::class, 'evidence'])->name('hypotheses.evidence');
                Route::post('hypotheses/{hypothesis}/result', [HypothesesController::class, 'tested'])->name('hypotheses.result');
                Route::post('hypotheses/{hypothesis}/drop', [HypothesesController::class, 'drop'])->name('hypotheses.drop');
            });
        });
    },
];
