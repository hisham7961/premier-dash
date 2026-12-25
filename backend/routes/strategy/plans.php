<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Http\Controllers\Api\V1\Strategy\Planning\AnalysisController;
use App\Http\Controllers\Api\V1\Strategy\Planning\PlanController;
use App\Http\Controllers\Api\V1\Strategy\Planning\PlanMaterialController;
use App\Http\Controllers\Api\V1\Strategy\Planning\PlanProgressController;
use App\Http\Controllers\Api\V1\Strategy\Planning\StrategicHealthController;
use Illuminate\Support\Facades\Route;

/* The plans of one company, the analyses they stand on and how far they have come. */
return [
    'company' => static function (): void {
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;
        $approve = 'permission:'.Permissions::STRATEGY_APPROVE;
        $yes = [$approve, 'permission:'.Permissions::STRATEGY_VIEW_FINANCE, 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::STRATEGY_PLAN_APPROVE];

        Route::name('plans.')->group(static function () use ($prepare, $approve, $yes): void {
            Route::get('plans', [PlanController::class, 'index'])->name('index');
            Route::post('plans', [PlanController::class, 'store'])->middleware([$prepare, 'offer.once'])->name('store');
            Route::post('plans/from-question', [PlanController::class, 'ask'])->middleware($prepare)->name('ask');
            Route::get('plan-material', [PlanMaterialController::class, 'show'])->name('material');
            Route::get('plan-evidence', [PlanMaterialController::class, 'evidence'])->name('evidence_at_hand');
            Route::get('plan-comparison', [PlanMaterialController::class, 'compare'])->name('compare');
            Route::get('objectives', [PlanProgressController::class, 'objectives'])->name('objectives');
            Route::get('initiatives', [PlanProgressController::class, 'initiatives'])->name('initiatives');
            Route::get('strategic-health', [StrategicHealthController::class, 'show'])->name('health');

            Route::prefix('plans/{plan}')->whereNumber(['plan', 'version', 'review', 'link'])->group(static function () use ($prepare, $approve, $yes): void {
                Route::get('/', [PlanController::class, 'show'])->name('show');
                Route::get('difference', [PlanController::class, 'difference'])->name('difference');
                Route::post('words', [PlanController::class, 'words'])->middleware('permission:'.Permissions::STRATEGY_USE_AI)->name('words');
                Route::post('end', [PlanController::class, 'end'])->middleware($approve)->name('end');
                Route::post('versions', [PlanController::class, 'draft'])->middleware($prepare)->name('versions.store');

                Route::prefix('versions/{version}')->name('versions.')->group(static function () use ($prepare, $approve, $yes): void {
                    Route::patch('/', [PlanController::class, 'save'])->middleware($prepare)->name('update');
                    Route::post('submit', [PlanController::class, 'submit'])->middleware($prepare)->name('submit');
                    Route::post('approve', [PlanController::class, 'approve'])->middleware($yes)->name('approve');
                    Route::post('refuse', [PlanController::class, 'refuse'])->middleware($approve)->name('refuse');
                    Route::post('withdraw', [PlanController::class, 'withdraw'])->middleware($prepare)->name('withdraw');
                    Route::post('leave', [PlanController::class, 'leave'])->middleware($prepare)->name('leave');
                });

                Route::get('scorecard', [PlanProgressController::class, 'scorecard'])->name('scorecard');
                Route::get('roadmap', [PlanProgressController::class, 'roadmap'])->name('roadmap');
                Route::get('evidence', [PlanProgressController::class, 'evidence'])->name('evidence');
                Route::post('steps', [PlanProgressController::class, 'step'])->middleware($prepare)->name('steps.store');
                Route::post('readings', [PlanProgressController::class, 'count'])->middleware($prepare)->name('readings.store');
                Route::get('reviews', [PlanProgressController::class, 'reviews'])->name('reviews.index');
                Route::post('reviews', [PlanProgressController::class, 'reviewNow'])->middleware($prepare)->name('reviews.store');
                Route::post('reviews/{review}/set-aside', [PlanProgressController::class, 'setAside'])->middleware($prepare)->name('reviews.set_aside');
                Route::get('tasks', [PlanProgressController::class, 'tasks'])->name('tasks.index');
                Route::post('tasks', [PlanProgressController::class, 'giveTask'])->middleware($prepare)->name('tasks.store');
                Route::get('links', [PlanMaterialController::class, 'links'])->name('links.index');
                Route::post('links', [PlanMaterialController::class, 'hang'])->middleware($prepare)->name('links.store');
                Route::delete('links/{link}', [PlanMaterialController::class, 'takeOff'])->middleware($prepare)->name('links.destroy');
            });

            Route::get('analyses', [AnalysisController::class, 'index'])->name('analyses.index');
            Route::post('analyses', [AnalysisController::class, 'store'])->middleware($prepare)->name('analyses.store');

            Route::prefix('analyses/{analysis}')->whereNumber(['analysis', 'item'])->name('analyses.')->group(static function () use ($prepare): void {
                Route::get('/', [AnalysisController::class, 'show'])->name('show');
                Route::patch('/', [AnalysisController::class, 'update'])->middleware($prepare)->name('update');
                Route::get('history', [AnalysisController::class, 'history'])->name('history');
                Route::post('look', [AnalysisController::class, 'look'])->middleware($prepare)->name('look');
                Route::post('items', [AnalysisController::class, 'add'])->middleware($prepare)->name('items.store');
                Route::post('items/{item}/decision', [AnalysisController::class, 'decide'])->middleware($prepare)->name('items.decide');
                Route::get('items/{item}/evidence', [AnalysisController::class, 'evidence'])->name('items.evidence');
            });
        });
    },
];
