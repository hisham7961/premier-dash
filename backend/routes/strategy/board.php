<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Board\AccountabilityController;
use App\Http\Controllers\Api\V1\Strategy\Board\DecisionsController;
use App\Http\Controllers\Api\V1\Strategy\Board\InboxController;
use App\Http\Controllers\Api\V1\Strategy\Board\RequestsController;
use App\Http\Controllers\Api\V1\Strategy\Board\ResearchReportController;
use App\Http\Controllers\Api\V1\Strategy\Board\SessionsController;
use Illuminate\Support\Facades\Route;

/** The one list of what waits, the requests, the decisions, the war room, and what came of it all. */
return [
    'company' => static function (): void {
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;
        $approve = 'permission:'.Permissions::STRATEGY_APPROVE;

        Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
        Route::put('inbox/marks', [InboxController::class, 'mark'])->name('inbox.mark');
        Route::post('inbox/decisions', [InboxController::class, 'take'])->middleware($prepare)->name('inbox.take');

        // What each request takes is asked by the gate, which knows it for every kind of request.
        Route::prefix('requests')->name('requests.')->whereNumber('approval')->group(static function (): void {
            Route::get('/', [RequestsController::class, 'index'])->name('index');
            Route::get('{approval}', [RequestsController::class, 'show'])->middleware('throttle:analytics')->name('show');
            Route::post('{approval}/approve', [RequestsController::class, 'approve'])->middleware(['reauth', 'guardrail:approval.grant'])->name('approve');
            Route::post('{approval}/refuse', [RequestsController::class, 'refuse'])->middleware('reauth')->name('refuse');
            Route::post('{approval}/withdraw', [RequestsController::class, 'withdraw'])->name('withdraw');
        });

        Route::get('board-material', [DecisionsController::class, 'material'])->name('decisions.material');
        Route::prefix('decisions')->name('decisions.')->whereNumber(['decision', 'version'])->group(static function () use ($prepare): void {
            Route::get('/', [DecisionsController::class, 'index'])->name('index');
            Route::get('people', [DecisionsController::class, 'people'])->middleware($prepare)->name('people');
            Route::get('{decision}', [DecisionsController::class, 'show'])->name('show');
            Route::get('{decision}/versions/{version}', [DecisionsController::class, 'version'])->name('versions.show');
            Route::get('{decision}/differences', [DecisionsController::class, 'compare'])->name('compare');
            Route::get('{decision}/evidence', [DecisionsController::class, 'evidence'])->name('evidence');
            Route::get('{decision}/changes', [DecisionsController::class, 'changed'])->middleware('throttle:analytics')->name('changed');

            Route::middleware($prepare)->group(static function (): void {
                Route::post('/', [DecisionsController::class, 'store'])->middleware('offer.once')->name('store');
                Route::patch('{decision}', [DecisionsController::class, 'change'])->name('change');
                Route::put('{decision}/version', [DecisionsController::class, 'write'])->name('write');

                foreach (['submit', 'withdraw', 'defer', 'resume', 'close', 'reopen'] as $act) {
                    Route::post('{decision}/'.$act, [DecisionsController::class, $act])->name($act);
                }

                Route::post('{decision}/begin', [DecisionsController::class, 'begin'])->middleware('reauth')->name('begin');
                Route::post('{decision}/outcome', [DecisionsController::class, 'measure'])->middleware('throttle:analytics')->name('measure');
                Route::post('{decision}/lessons', [DecisionsController::class, 'lesson'])->name('lessons.store');
                Route::post('{decision}/tasks', [DecisionsController::class, 'work'])->name('tasks.store');
                Route::post('{decision}/sessions', [SessionsController::class, 'convene'])->middleware('throttle:20,1')->name('sessions.store');
            });
        });

        Route::prefix('board-sessions')->name('board_sessions.')->whereNumber('session')->group(static function () use ($prepare): void {
            Route::get('/', [SessionsController::class, 'index'])->name('index');
            Route::get('{session}', [SessionsController::class, 'show'])->name('show');
            Route::put('{session}/mark', [SessionsController::class, 'mark'])->name('mark');
            Route::delete('{session}/mark', [SessionsController::class, 'unmark'])->name('unmark');
            Route::post('{session}/words', [SessionsController::class, 'words'])->middleware(['permission:'.Permissions::STRATEGY_USE_AI, 'throttle:20,1'])->name('words');
            Route::post('{session}/tasks', [SessionsController::class, 'settle'])->middleware($prepare)->name('settle');
        });

        Route::get('accountability', [AccountabilityController::class, 'show'])->name('accountability');
        Route::put('lessons/{lesson}', [AccountabilityController::class, 'review'])->whereNumber('lesson')->middleware($approve)->name('lessons.review');
        Route::put('calibrations/{calibration}', [AccountabilityController::class, 'decide'])->whereNumber('calibration')->middleware(['permission:'.Permissions::STRATEGY_ADMINISTER, 'reauth'])->name('calibrations.decide');

        Route::post('research-report', ResearchReportController::class)
            ->middleware(['permission:'.Permissions::STRATEGY_EXPORT, 'permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,strategy_research'])->name('research_report');
    },
];
