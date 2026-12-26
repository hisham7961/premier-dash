<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Files\FileController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        Route::prefix('files')->name('files.')->middleware('permission:'.Permissions::ENTERPRISE_CONNECT)->whereNumber(['file', 'shape'])->group(static function (): void {
            Route::get('/', [FileController::class, 'index'])->name('index');
            Route::post('/', [FileController::class, 'store'])->name('store');
            Route::post('sources', [FileController::class, 'openSource'])->name('sources.store');
            Route::get('shapes', [FileController::class, 'shapes'])->name('shapes.index');
            Route::delete('shapes/{shape}', [FileController::class, 'endShape'])->name('shapes.destroy');
            Route::get('kinds/{kind}', [FileController::class, 'kind'])->name('kinds.show');
            Route::get('kinds/{kind}/template', [FileController::class, 'template'])->name('kinds.template');
            Route::get('{file}', [FileController::class, 'show'])->name('show');
            Route::put('{file}', [FileController::class, 'lookAgain'])->name('update');
            Route::put('{file}/shape', [FileController::class, 'shape'])->name('shape.update');
            Route::post('{file}/take', [FileController::class, 'take'])->name('take');
            Route::post('{file}/undo', [FileController::class, 'undo'])->name('undo');
            Route::delete('{file}', [FileController::class, 'destroy'])->name('destroy');
        });
    },
];
