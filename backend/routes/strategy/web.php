<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Center\SavedViewController;
use App\Http\Controllers\Api\V1\Strategy\Center\ViewController;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        Route::get('companies', [ViewController::class, 'companies'])->name('companies.index');
        Route::get('settings', [ViewController::class, 'settings'])->middleware('permission:'.Permissions::STRATEGY_ADMINISTER)->name('settings.show');
    },
    'company' => static function (): void {
        Route::get('choices', [ViewController::class, 'choices'])->name('choices.show');
        Route::get('search', [ViewController::class, 'search'])->name('search');
        Route::get('views', [SavedViewController::class, 'index'])->name('views.index');
        Route::post('views', [SavedViewController::class, 'store'])->name('views.store');
        Route::delete('views/{view}', [SavedViewController::class, 'destroy'])->whereNumber('view')->name('views.destroy');
    },
];
