<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Views\Files\ViewFile;
use App\Http\Controllers\Api\V1\Enterprise\Views\ViewController;
use Illuminate\Support\Facades\Route;

/*
| The pages the server tells. Every right of a page is asked by `Views`, which knows it: here stand only those that
| belong to the address. A key is `<area>.<name>`.
*/
return [
    'views' => static function (): void {
        Route::get('/', [ViewController::class, 'index'])->name('ground.index');
        Route::get('{view}', [ViewController::class, 'show'])->where('view', '[a-z_]+\.[a-z0-9_]+')->middleware('throttle:analytics')->name('ground.show');
        Route::post('{view}/file', [ViewController::class, 'file'])->where('view', '[a-z_]+\.[a-z0-9_]+')
            ->middleware(['permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,'.ViewFile::VIEW])->name('ground.file');
    },
];
