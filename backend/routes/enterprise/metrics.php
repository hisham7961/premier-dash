<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Metrics\FigureController;
use Illuminate\Support\Facades\Route;

/*
| What the figures of the center mean, what one of them is and the facts it counts. Each figure stands behind its own
| permissions, which the dictionary knows: here stands only that of the center.
*/
return [
    'views' => static function (): void {
        Route::middleware('permission:'.Permissions::ENTERPRISE_VIEW)->group(static function (): void {
            Route::get('figures', [FigureController::class, 'index'])->name('metrics.figures');
            Route::get('figures/{figure}', [FigureController::class, 'show'])->where('figure', '[a-z_]+')->middleware('throttle:analytics')->name('metrics.figure');
            Route::get('facts', [FigureController::class, 'facts'])->middleware('throttle:analytics')->name('metrics.facts');
        });
    },
];
