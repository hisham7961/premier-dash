<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Assure\ImprovementsController;
use App\Http\Controllers\Api\V1\Enterprise\Assure\LeaksController;
use App\Http\Controllers\Api\V1\Enterprise\Assure\ResultsController;
use Illuminate\Support\Facades\Route;

/** What is improved and what it is worth, and money that seems to be missing. What was found and what it comes to is told by the views. */
return [
    'company' => static function (): void {
        Route::prefix('improvements')->name('improvements.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW_OPERATIONS)->whereNumber('improvement')->group(static function (): void {
            Route::get('{improvement}', [ImprovementsController::class, 'show'])->name('show');

            Route::middleware('permission:'.Permissions::ENTERPRISE_IMPROVE)->group(static function (): void {
                Route::get('choices', [ImprovementsController::class, 'choices'])->name('choices');
                Route::post('/', [ImprovementsController::class, 'store'])->name('store');
                Route::post('{improvement}/look', [ImprovementsController::class, 'lookInto'])->name('look');
                Route::post('{improvement}/found', [ImprovementsController::class, 'find'])->name('found');
                Route::post('{improvement}/links', [ImprovementsController::class, 'link'])->name('links');
                Route::post('{improvement}/recommend', [ImprovementsController::class, 'recommend'])->name('recommend');
                Route::post('{improvement}/ask', [ImprovementsController::class, 'ask'])->name('ask');
                Route::post('{improvement}/ask-no-more', [ImprovementsController::class, 'askNoMore'])->name('ask_no_more');
                Route::post('{improvement}/hand', [ImprovementsController::class, 'hand'])->name('hand');
                Route::post('{improvement}/carried-out', [ImprovementsController::class, 'carriedOut'])->name('carried_out');
                Route::post('{improvement}/overlap', [ImprovementsController::class, 'overlap'])->name('overlap');
                Route::post('{improvement}/drop', [ImprovementsController::class, 'drop'])->name('drop');
                Route::post('{improvement}/judged-by', [ResultsController::class, 'judgedBy'])->name('judged_by');
                Route::post('{improvement}/measure', [ResultsController::class, 'measure'])->name('measure');
                Route::post('{improvement}/lesson', [ResultsController::class, 'lesson'])->name('lesson');
                Route::post('{improvement}/lesson/read', [ResultsController::class, 'readLesson'])->name('lesson.read');
            });

            Route::post('{improvement}/verify', [ResultsController::class, 'verify'])->middleware(['permission:'.Permissions::ENTERPRISE_VERIFY_VALUE, 'reauth'])->name('verify');
        });

        // Each kind asks for the rights to both of its sides, which its record is judged by.
        Route::prefix('leaks')->name('leaks.')->middleware('permission:'.Permissions::ENTERPRISE_VIEW)->whereNumber('leak')->group(static function (): void {
            Route::get('{leak}', [LeaksController::class, 'show'])->name('show');
            Route::post('look', [LeaksController::class, 'look'])->middleware('permission:'.Permissions::ENTERPRISE_RECONCILE)->name('look');
            Route::post('follow', [LeaksController::class, 'follow'])->middleware('permission:'.Permissions::ENTERPRISE_IMPROVE)->name('follow');
            Route::post('{leak}/accept', [LeaksController::class, 'accept'])->middleware('permission:'.Permissions::ENTERPRISE_RECONCILE)->name('accept');
        });
    },
];
