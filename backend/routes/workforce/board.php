<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Board\MyOrdersController;
use App\Http\Controllers\Api\V1\Workforce\Board\OfficeSearchController;
use App\Http\Controllers\Api\V1\Workforce\Board\OfficeTasksController;
use App\Http\Controllers\Api\V1\Workforce\Board\OrdersController;
use App\Http\Controllers\Api\V1\Workforce\Board\SavedViewsController;
use App\Http\Controllers\Api\V1\Workforce\Board\WhomController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $assign = 'permission:'.Permissions::WORKFORCE_ASSIGN;

        Route::prefix('orders')->name('orders.')->whereNumber('order')->controller(OrdersController::class)->group(static function () use ($view, $assign): void {
            Route::get('/', 'index')->middleware($view)->name('index');
            Route::post('/', 'store')->middleware($assign)->name('store');
            Route::get('{order}', 'show')->middleware($view)->name('show');
            Route::post('{order}/reassign', 'reassign')->middleware($assign)->name('reassign');
            Route::post('{order}/needs', 'needs')->middleware($assign)->name('needs');

            // Whoever has the work or answers for it does these too, without giving work to others. `OrderRights` asks.
            Route::middleware($view)->group(static function (): void {
                Route::post('{order}/answer', 'answer')->name('answer');
                Route::post('{order}/redirect', 'redirect')->name('redirect');
                Route::post('{order}/pause', 'pause')->name('pause');
                Route::post('{order}/go-on', 'goOn')->name('go_on');
                Route::post('{order}/start', 'start')->name('start');
                Route::post('{order}/finish', 'finish')->name('finish');
                Route::post('{order}/cancel', 'cancel')->name('cancel');
                Route::post('{order}/reopen', 'reopen')->name('reopen');
                Route::post('{order}/close', 'close')->name('close');
            });
        });

        Route::get('tasks', [OfficeTasksController::class, 'index'])->middleware($view)->name('orders.tasks');
        Route::get('tasks/board', [OfficeTasksController::class, 'board'])->middleware($view)->name('orders.board');
        Route::get('whom', WhomController::class)->middleware($assign)->name('orders.whom');
        Route::get('search', OfficeSearchController::class)->middleware($view)->name('search');
        Route::get('views', [SavedViewsController::class, 'index'])->middleware($view)->name('views.index');
        Route::post('views', [SavedViewsController::class, 'store'])->middleware($view)->name('views.store');
        Route::delete('views/{view}', [SavedViewsController::class, 'destroy'])->whereNumber('view')->middleware($view)->name('views.destroy');
    },
    'mine' => static function (): void {
        Route::get('orders', MyOrdersController::class)->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('orders');
    },
];
