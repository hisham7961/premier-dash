<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Workforce\Office\PictureController;
use Illuminate\Support\Facades\Route;

/* The office as it is seen. Reading alone, behind the door of the office; every act has its own address elsewhere. */
return [
    'office' => static function (): void {
        Route::get('now', [PictureController::class, 'now'])->name('now');
        Route::get('events', [PictureController::class, 'after'])->name('events');
        Route::get('figures/{who}', [PictureController::class, 'figure'])->where('who', '[du][1-9][0-9]{0,14}')->name('figures.show');
    },
    'mine' => static function (): void {
        Route::get('houses', [PictureController::class, 'houses'])->name('houses');
    },
];
