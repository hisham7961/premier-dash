<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Academy\AcademyController;
use App\Http\Controllers\Api\V1\Workforce\Academy\CurriculaController;
use App\Http\Controllers\Api\V1\Workforce\Academy\ExercisesController;
use App\Http\Controllers\Api\V1\Workforce\Academy\FeedbackController;
use App\Http\Controllers\Api\V1\Workforce\Academy\LessonsController;
use App\Http\Controllers\Api\V1\Workforce\Academy\MaterialsController;
use App\Http\Controllers\Api\V1\Workforce\Academy\TrialsController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $teach = 'permission:'.Permissions::WORKFORCE_TRAIN;
        $keep = 'permission:'.Permissions::WORKFORCE_KNOWLEDGE;

        // Whoever may see a piece of work may say what they think of its result.
        Route::post('orders/{order}/feedback', [FeedbackController::class, 'store'])->whereNumber('order')->middleware($view)->name('orders.feedback');

        Route::prefix('academy')->name('academy.')->middleware($view)->group(static function () use ($teach, $keep): void {
            Route::get('/', [AcademyController::class, 'index'])->name('index');
            Route::get('choices', [AcademyController::class, 'choices'])->name('choices');
            Route::get('practice', [AcademyController::class, 'practice'])->name('practice');
            Route::get('roles/{role}', [AcademyController::class, 'role'])->where('role', '[a-z_]{2,64}')->name('role');
            Route::get('employees/{deployment}', [AcademyController::class, 'employee'])->whereNumber('deployment')->name('employee');
            Route::post('employees/{deployment}/trials', [TrialsController::class, 'store'])->whereNumber('deployment')->middleware($teach)->name('trials.store');
            Route::get('trials', [TrialsController::class, 'index'])->name('trials.index');
            Route::get('trials/{trial}', [TrialsController::class, 'show'])->whereNumber('trial')->name('trials.show');

            foreach (['materials' => ['material', MaterialsController::class], 'exercises' => ['exercise', ExercisesController::class], 'curricula' => ['curriculum', CurriculaController::class]] as $at => [$one, $controller]) {
                Route::get($at, [$controller, 'index'])->name("{$at}.index");
                Route::post($at, [$controller, 'store'])->middleware($teach)->name("{$at}.store");
                Route::get("{$at}/{{$one}}", [$controller, 'show'])->whereNumber($one)->name("{$at}.show");
                Route::post("{$at}/{{$one}}/act", [$controller, 'act'])->whereNumber($one)->middleware($teach)->name("{$at}.act");
                $at === 'materials' || Route::put("{$at}/{{$one}}", [$controller, 'update'])->whereNumber($one)->middleware($teach)->name("{$at}.update");
            }

            Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
            Route::get('feedback/{feedback}', [FeedbackController::class, 'show'])->whereNumber('feedback')->name('feedback.show');
            Route::post('feedback/{feedback}/review', [FeedbackController::class, 'review'])->whereNumber('feedback')->middleware($teach)->name('feedback.review');

            Route::get('lessons', [LessonsController::class, 'index'])->name('lessons.index');
            Route::post('lessons', [LessonsController::class, 'store'])->middleware($keep)->name('lessons.store');
            Route::get('lessons/{lesson}', [LessonsController::class, 'show'])->whereNumber('lesson')->name('lessons.show');
            Route::put('lessons/{lesson}', [LessonsController::class, 'update'])->whereNumber('lesson')->middleware($keep)->name('lessons.update');
            Route::post('lessons/{lesson}/act', [LessonsController::class, 'act'])->whereNumber('lesson')->middleware($keep)->name('lessons.act');
        });
    },
];
