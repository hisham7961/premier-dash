<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Http\Controllers\Api\V1\Strategy\Officer\MandateController;
use App\Http\Controllers\Api\V1\Strategy\Officer\OfficerController;
use App\Http\Controllers\Api\V1\Strategy\Officer\WorkspaceController;
use Illuminate\Support\Facades\Route;

/** The strategy officer of a company: what it may do, what it did, and stopping it. */
return [
    'company' => static function (): void {
        Route::prefix('officer')->name('officer.')->group(static function (): void {
            $administer = 'permission:'.Permissions::STRATEGY_ADMINISTER;

            Route::get('/', [OfficerController::class, 'show'])->name('show');
            Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace');
            Route::get('runs', [OfficerController::class, 'runs'])->name('runs.index');
            Route::get('runs/{run}', [OfficerController::class, 'run'])->whereNumber('run')->name('runs.show');
            Route::post('steps/{step}/answer', [OfficerController::class, 'answer'])->whereNumber('step')->middleware('permission:'.Permissions::STRATEGY_PREPARE)->name('steps.answer');

            // Whoever wants it to stop is not asked for a password first. Letting it go on asks for one.
            Route::post('pause', [OfficerController::class, 'pause'])->middleware($administer)->name('pause');
            Route::post('stop', [OfficerController::class, 'stop'])->middleware($administer)->name('stop');
            Route::post('resume', [OfficerController::class, 'resume'])->middleware([$administer, 'reauth'])->name('resume');

            Route::get('mandates', [MandateController::class, 'index'])->name('mandates.index');
            Route::get('mandates/{mandate}', [MandateController::class, 'show'])->whereNumber('mandate')->name('mandates.show');
            Route::get('people', [MandateController::class, 'people'])->middleware($administer)->name('people');
            Route::post('mandates', [MandateController::class, 'propose'])->middleware([$administer, 'reauth'])->name('mandates.propose');
            Route::post('mandates/{mandate}/approve', [MandateController::class, 'approve'])->whereNumber('mandate')
                ->middleware([$administer, 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::STRATEGY_OFFICER_MANDATE])->name('mandates.approve');
            Route::post('mandates/{mandate}/refuse', [MandateController::class, 'refuse'])->whereNumber('mandate')->middleware([$administer, 'reauth'])->name('mandates.refuse');
            Route::post('mandates/{mandate}/withdraw', [MandateController::class, 'withdraw'])->whereNumber('mandate')->middleware($administer)->name('mandates.withdraw');
        });
    },
];
