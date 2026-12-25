<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Gov\ApprovalsController;
use App\Http\Controllers\Api\V1\Workforce\Gov\EmergencyController;
use App\Http\Controllers\Api\V1\Workforce\Gov\GovernanceController;
use App\Http\Controllers\Api\V1\Workforce\Gov\TrailController;
use Illuminate\Support\Facades\Route;

/*
| Approvals, what the employees may do, pauses and stops, and the trail of an office.
*/

// Which right a pause, a stop or a switch takes depends on what is stopped, and the desks ask for it.
$stops = 'permission:'.implode('|', [
    Permissions::WORKFORCE_STOP, Permissions::WORKFORCE_GOVERN, Permissions::WORKFORCE_ADMINISTER, Permissions::WORKFORCE_APPOINT, Permissions::WORKFORCE_MANAGE_BUDGETS,
    Permissions::STRATEGY_ADMINISTER, Permissions::STRATEGY_MANAGE_RESEARCH, Permissions::AI_MANAGE,
]);

return [
    'office' => static function () use ($stops): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $govern = 'permission:'.Permissions::WORKFORCE_GOVERN;

        Route::prefix('approvals')->name('approvals.')->whereNumber('approval')->middleware($view)->group(static function (): void {
            Route::get('/', [ApprovalsController::class, 'index'])->name('index');
            Route::get('{approval}', [ApprovalsController::class, 'show'])->name('show');
            // Each operation has a permission of its own, and the gate asks for it.
            Route::post('{approval}/approve', [ApprovalsController::class, 'approve'])->middleware(['reauth', 'guardrail:approval.grant'])->name('approve');
            Route::post('{approval}/refuse', [ApprovalsController::class, 'refuse'])->name('refuse');
            Route::post('{approval}/withdraw', [ApprovalsController::class, 'withdraw'])->name('withdraw');
        });

        Route::prefix('governance')->name('governance.')->whereNumber(['policy', 'deployment', 'grant'])->group(static function () use ($view, $govern): void {
            $asks = 'permission:'.Permissions::WORKFORCE_STAFF.'|'.Permissions::WORKFORCE_APPOINT.'|'.Permissions::WORKFORCE_GOVERN;

            Route::get('/', [GovernanceController::class, 'show'])->middleware($view)->name('show');
            Route::get('choices', [GovernanceController::class, 'choices'])->middleware($view)->name('choices');
            Route::post('policies', [GovernanceController::class, 'setPolicy'])->middleware([$govern, 'reauth'])->name('policies.store');
            Route::post('policies/{policy}/end', [GovernanceController::class, 'endPolicy'])->middleware([$govern, 'reauth'])->name('policies.end');
            Route::post('employees/{deployment}/grants', [GovernanceController::class, 'askGrant'])->middleware($asks)->name('grants.store');
            Route::post('grants/{grant}/withdraw', [GovernanceController::class, 'withdrawGrant'])->middleware($asks)->name('grants.withdraw');
            Route::post('grants/{grant}/take-back', [GovernanceController::class, 'takeGrantBack'])->middleware('permission:'.Permissions::WORKFORCE_GOVERN.'|'.Permissions::WORKFORCE_STOP)->name('grants.take_back');
        });

        Route::prefix('emergency')->name('emergency.')->whereNumber('hold')->group(static function () use ($view, $stops): void {
            Route::get('/', [EmergencyController::class, 'show'])->middleware($view)->name('show');
            Route::middleware($stops)->group(static function (): void {
                Route::get('foreseen', [EmergencyController::class, 'foreseen'])->name('foreseen');
                Route::get('targets', [EmergencyController::class, 'targets'])->name('targets');
                Route::post('/', [EmergencyController::class, 'place'])->middleware('reauth')->name('place');
                Route::post('{hold}/lift', [EmergencyController::class, 'lift'])->middleware('reauth')->name('lift');
                Route::put('switches', [EmergencyController::class, 'turn'])->middleware('reauth')->name('switches.update');
            });
        });

        Route::get('trail', TrailController::class)->middleware('permission:'.Permissions::WORKFORCE_VIEW_AUDIT)->name('trail');
    },
    'center' => static function () use ($stops): void {
        Route::prefix('emergency')->name('emergency.')->whereNumber('hold')->middleware($stops)->group(static function (): void {
            Route::get('/', [EmergencyController::class, 'show'])->name('show');
            Route::get('foreseen', [EmergencyController::class, 'foreseen'])->name('foreseen');
            Route::post('/', [EmergencyController::class, 'place'])->middleware('reauth')->name('place');
            Route::post('{hold}/lift', [EmergencyController::class, 'lift'])->middleware('reauth')->name('lift');
            Route::put('switches', [EmergencyController::class, 'turn'])->middleware('reauth')->name('switches.update');
        });
    },
    'mine' => static function (): void {
        Route::get('approvals', [ApprovalsController::class, 'mine'])->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('approvals');
    },
];
