<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Chances\ChanceDesk;
use App\Http\Controllers\Api\V1\Strategy\Chances\OpportunityController;
use App\Http\Controllers\Api\V1\Strategy\Chances\PaperController;
use App\Http\Guardrails\GuardedExport;
use Illuminate\Support\Facades\Route;

/** What a company could do next, the papers on it, and what came of it. */
return [
    'company' => static function (): void {
        Route::prefix('opportunities')->name('opportunities.')->group(static function (): void {
            $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;
            $money = 'permission:'.Permissions::STRATEGY_VIEW_FINANCE;
            $approve = 'permission:'.Permissions::STRATEGY_APPROVE;

            Route::get('/', [OpportunityController::class, 'index'])->name('index');
            Route::post('/', [OpportunityController::class, 'store'])->middleware([$prepare, 'offer.once'])->name('store');
            Route::get('board', [OpportunityController::class, 'board'])->name('board');
            Route::get('choices', [OpportunityController::class, 'choices'])->middleware($prepare)->name('choices');
            Route::get('evidence', [OpportunityController::class, 'atHand'])->middleware($prepare)->name('evidence.at_hand');
            Route::get('lessons', [OpportunityController::class, 'lessons'])->name('lessons');
            Route::get('looks', [OpportunityController::class, 'looks'])->name('looks.index');
            Route::post('looks', [OpportunityController::class, 'lookNow'])->middleware([$prepare, 'throttle:10,1'])->name('looks.store');

            Route::prefix('papers')->name('papers.')->middleware($money)->group(static function () use ($prepare): void {
                Route::get('/', [PaperController::class, 'index'])->name('index');
                Route::get('choices', [PaperController::class, 'choices'])->middleware($prepare)->name('choices');
                Route::prefix('{paper}')->whereNumber(['paper', 'version'])->group(static function () use ($prepare): void {
                    Route::get('/', [PaperController::class, 'show'])->name('show');
                    Route::put('/', [PaperController::class, 'update'])->middleware($prepare)->name('update');
                    Route::get('versions/{version}', [PaperController::class, 'version'])->name('versions.show');
                    Route::post('versions/{version}/export', [PaperController::class, 'export'])
                        ->middleware(['permission:'.Permissions::REPORTS_EXPORT, 'permission:'.Permissions::STRATEGY_EXPORT, 'throttle:exports', 'guardrail:export.produce,'.GuardedExport::FEASIBILITY_PAPER])->name('versions.export');
                });
            });

            Route::prefix('{opportunity}')->whereNumber(['opportunity', 'move'])->group(static function () use ($prepare, $money, $approve): void {
                Route::get('/', [OpportunityController::class, 'show'])->name('show');
                Route::patch('/', [OpportunityController::class, 'update'])->middleware($prepare)->name('update');
                Route::put('says/{field}', [OpportunityController::class, 'say'])->whereIn('field', ChanceDesk::FIELDS)->middleware($prepare)->name('says.update');
                Route::post('evidence', [OpportunityController::class, 'evidence'])->middleware($prepare)->name('evidence.store');
                Route::post('join', [OpportunityController::class, 'join'])->middleware($prepare)->name('join');
                Route::post('tasks', [OpportunityController::class, 'task'])->middleware($prepare)->name('tasks.store');
                Route::get('follow-up', [OpportunityController::class, 'followUp'])->name('follow-up');
                Route::post('readings', [OpportunityController::class, 'counted'])->middleware([$prepare, $money])->name('readings.store');
                Route::post('reviews', [OpportunityController::class, 'review'])->middleware($prepare)->name('reviews.store');
                Route::post('papers', [PaperController::class, 'store'])->middleware([$prepare, $money])->name('papers.store');
                Route::post('papers/try', [PaperController::class, 'try'])->middleware([$prepare, $money, 'throttle:analytics'])->name('papers.try');

                Route::post('moves', [OpportunityController::class, 'move'])->middleware($prepare)->name('moves.store');
                Route::post('moves/{move}/approve', [OpportunityController::class, 'approve'])
                    ->middleware([$approve, $money, 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE])->name('moves.approve');
                Route::post('moves/{move}/refuse', [OpportunityController::class, 'refuse'])->middleware([$approve, $money])->name('moves.refuse');
                Route::post('moves/{move}/withdraw', [OpportunityController::class, 'withdraw'])->middleware($prepare)->name('moves.withdraw');
            });
        });
    },
];
