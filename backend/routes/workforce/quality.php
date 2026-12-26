<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Quality\AdviceController;
use App\Http\Controllers\Api\V1\Workforce\Quality\MyReviewsController;
use App\Http\Controllers\Api\V1\Workforce\Quality\PerformanceController;
use App\Http\Controllers\Api\V1\Workforce\Quality\QualityController;
use App\Http\Controllers\Api\V1\Workforce\Quality\ReviewsController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $review = 'permission:'.Permissions::WORKFORCE_REVIEW;
        $govern = ['permission:'.Permissions::WORKFORCE_GOVERN, 'reauth'];
        // Opening the form an advice means takes what the form takes.
        $follow = 'permission:'.Permissions::WORKFORCE_STAFF.'|'.Permissions::WORKFORCE_APPOINT.'|'.Permissions::WORKFORCE_ASSIGN;

        Route::prefix('quality')->name('quality.')->group(static function () use ($view, $review, $govern, $follow): void {
            Route::get('/', [QualityController::class, 'show'])->middleware($view)->name('show');
            Route::get('rules', [QualityController::class, 'rules'])->middleware($view)->name('rules.show');
            Route::put('rules', [QualityController::class, 'change'])->middleware($govern)->name('rules.update');
            Route::get('reviews', [ReviewsController::class, 'index'])->middleware($view)->name('reviews.index');
            Route::get('reviews/{review}', [ReviewsController::class, 'show'])->whereNumber('review')->middleware($view)->name('reviews.show');
            Route::post('reviews/{review}/give', [ReviewsController::class, 'give'])->whereNumber('review')->middleware($review)->name('reviews.give');
            Route::post('reviews/{review}/set-aside', [ReviewsController::class, 'setAside'])->whereNumber('review')->middleware($govern)->name('reviews.set_aside');
            Route::post('results/{deliverable}/look', [ReviewsController::class, 'ask'])->whereNumber('deliverable')->middleware($review)->name('results.look');
            Route::get('advice', [AdviceController::class, 'index'])->middleware($view)->name('advice');
            Route::get('advice/carried-out', [AdviceController::class, 'carriedOut'])->middleware($view)->name('advice.carried_out');
            Route::post('advice/carried-out', [AdviceController::class, 'carryOut'])->middleware($follow)->name('advice.carry_out');
            Route::get('advice/{advice}', [AdviceController::class, 'show'])->where('advice', '[a-f0-9]{20}')->middleware($follow)->name('advice.show');
            Route::get('models', [PerformanceController::class, 'models'])->middleware($view)->name('models');
        });

        Route::get('orders/{order}/quality', [QualityController::class, 'order'])->whereNumber('order')->middleware($view)->name('orders.quality');
        // Whoever asked for the work or answers for it says this too. The desk asks.
        Route::post('orders/{order}/outcome', [QualityController::class, 'outcome'])->whereNumber('order')->middleware($view)->name('orders.outcome');
        Route::get('performance', [PerformanceController::class, 'index'])->middleware($view)->name('performance.index');
        Route::get('performance/{deployment}', [PerformanceController::class, 'show'])->whereNumber('deployment')->middleware($view)->name('performance.show');
    },
    'center' => static function (): void {
        Route::get('advice/sharing', [AdviceController::class, 'sharing'])->middleware('permission:'.Permissions::WORKFORCE_STAFF)->name('advice.sharing');
    },
    'mine' => static function (): void {
        Route::get('reviews', MyReviewsController::class)->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('reviews');
    },
];
