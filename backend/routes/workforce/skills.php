<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Skills\SkillsController;
use App\Http\Controllers\Api\V1\Workforce\Skills\SkillsInAnOfficeController;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        Route::get('skills', [SkillsController::class, 'index'])->name('skills.index');
        Route::get('skills/reviews', [SkillsController::class, 'waiting'])->middleware('permission:'.Permissions::WORKFORCE_GOVERN)->name('skills.waiting');
        Route::get('skills/{skill}', [SkillsController::class, 'show'])->where('skill', '[a-z_]+')->name('skills.show');

        Route::middleware(['permission:'.Permissions::WORKFORCE_GOVERN, 'reauth'])->group(static function (): void {
            Route::post('skills/reviews', [SkillsController::class, 'review'])->name('skills.review');
            Route::post('skills/{skill}/off', [SkillsController::class, 'turnOff'])->where('skill', '[a-z_]+')->name('skills.off');
        });
    },

    'office' => static function (): void {
        Route::get('skills', [SkillsInAnOfficeController::class, 'index'])->name('skills.index');
        Route::get('skills/{skill}', [SkillsInAnOfficeController::class, 'show'])->where('skill', '[a-z_]+')->name('skills.show');
    },
];
