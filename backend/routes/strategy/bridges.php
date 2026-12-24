<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Strategy\StrategyTaskController;
use Illuminate\Support\Facades\Route;

return [
    // Which permission a task takes is its kind's to say, and is asked where it is read.
    'company' => static function (): void {
        Route::prefix('tasks')->name('bridges.tasks.')->whereNumber('task')->group(static function (): void {
            Route::get('/', [StrategyTaskController::class, 'index'])->name('index');
            Route::patch('{task}', [StrategyTaskController::class, 'update'])->name('update');
            Route::get('{task}/people', [StrategyTaskController::class, 'people'])->name('people');
            Route::put('{task}/holder', [StrategyTaskController::class, 'assign'])->name('assign');
        });
    },
];
