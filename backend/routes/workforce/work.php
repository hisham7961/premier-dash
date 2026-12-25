<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Work\MethodsController;
use App\Http\Controllers\Api\V1\Workforce\Work\ResultsController;
use App\Http\Controllers\Api\V1\Workforce\Work\RunsController;
use App\Http\Guardrails\GuardedExport;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;

        Route::get('orders/{order}/runs', [RunsController::class, 'index'])->whereNumber('order')->middleware($view)->name('runs.index');
        Route::get('orders/{order}/runs/{run}', [RunsController::class, 'show'])->whereNumber(['order', 'run'])->middleware($view)->name('runs.show');
        // Whoever may answer for the work may answer here. `OrderRights` asks.
        Route::post('orders/{order}/details', [RunsController::class, 'details'])->whereNumber('order')->middleware($view)->name('runs.details');
        Route::get('methods', MethodsController::class)->middleware($view)->name('methods');
        Route::get('results', [ResultsController::class, 'index'])->middleware($view)->name('results.index');
        Route::get('results/{result}', [ResultsController::class, 'show'])->whereNumber('result')->middleware($view)->name('results.show');
        Route::post('results/{result}/files', [ResultsController::class, 'file'])->whereNumber('result')
            ->middleware([$view, 'permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,'.GuardedExport::WORKFORCE_RESULT])->name('results.files');
    },
];
