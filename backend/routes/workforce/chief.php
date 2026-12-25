<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Chief\AskController;
use App\Http\Controllers\Api\V1\Workforce\Chief\ProjectsController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $asks = [$view, 'permission:'.Permissions::WORKFORCE_ASSIGN];
        $decides = [$view, 'permission:'.Permissions::WORKFORCE_PLAN];

        Route::get('playbooks', [AskController::class, 'playbooks'])->middleware($view)->name('playbooks');
        Route::post('ask', [AskController::class, 'plan'])->middleware($asks)->name('ask');

        Route::get('projects', [ProjectsController::class, 'index'])->middleware($view)->name('projects.index');
        Route::post('projects', [ProjectsController::class, 'store'])->middleware($asks)->name('projects.store');
        Route::get('projects/{project}', [ProjectsController::class, 'show'])->whereNumber('project')->middleware($view)->name('projects.show');
        Route::get('projects/{project}/plans/{number}', [ProjectsController::class, 'plan'])->whereNumber(['project', 'number'])->middleware($view)->name('projects.plans.show');
        // Whoever asked for it or answers for it, and whoever may have plans begun. The desk of the page asks.
        Route::post('projects/{project}/plans', [ProjectsController::class, 'change'])->whereNumber('project')->middleware($asks)->name('projects.change');
        Route::post('projects/{project}/ask_for_yes', [ProjectsController::class, 'askForYes'])->whereNumber('project')->middleware($asks)->name('projects.ask_for_yes');
        Route::post('projects/{project}/without', [ProjectsController::class, 'without'])->whereNumber('project')->middleware($asks)->name('projects.without');
        Route::post('projects/{project}/cancel', [ProjectsController::class, 'cancel'])->whereNumber('project')->middleware($asks)->name('projects.cancel');
        Route::post('projects/{project}/outcome', [ProjectsController::class, 'outcome'])->whereNumber('project')->middleware($asks)->name('projects.outcome');
        Route::post('projects/{project}/accept', [ProjectsController::class, 'accept'])->whereNumber('project')->middleware($decides)->name('projects.accept');
        Route::post('projects/{project}/refuse', [ProjectsController::class, 'refuse'])->whereNumber('project')->middleware($decides)->name('projects.refuse');
        Route::post('projects/{project}/decide', [ProjectsController::class, 'decide'])->whereNumber('project')->middleware($decides)->name('projects.decide');
    },
];
