<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Terms\TermsController;
use Illuminate\Support\Facades\Route;

/*
 * What contracts promise in numbers. Whoever may open the contract and sees supply or selling reads it, and whoever keeps the
 * terms writes the drafts. That one is verified is answered by a second person on the page of approvals.
 */
return [
    'company' => static function (): void {
        Route::prefix('terms')->name('terms.')->middleware('permission:'.implode('|', [Permissions::ENTERPRISE_VIEW_SUPPLY, Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::ENTERPRISE_KEEP_TERMS]))->group(static function (): void {
            Route::get('/', [TermsController::class, 'index'])->name('index');
            Route::get('{term}', [TermsController::class, 'show'])->whereNumber('term')->name('show');

            Route::middleware('permission:'.Permissions::ENTERPRISE_KEEP_TERMS)->group(static function (): void {
                Route::get('choices', [TermsController::class, 'choices'])->name('choices');
                Route::get('partners', [TermsController::class, 'partners'])->name('partners');
                Route::get('articles', [TermsController::class, 'articles'])->name('articles');
                Route::get('papers/{paper}', [TermsController::class, 'paper'])->whereNumber('paper')->name('paper');
                Route::post('papers/{paper}/read', [TermsController::class, 'read'])->whereNumber('paper')->name('read');
                Route::post('papers/{paper}/write', [TermsController::class, 'write'])->whereNumber('paper')->name('write');
                Route::whereNumber(['term', 'credit'])->group(static function (): void {
                    Route::put('{term}', [TermsController::class, 'change'])->name('change');
                    Route::post('{term}/drop', [TermsController::class, 'drop'])->name('drop');
                    Route::post('{term}/take-up', [TermsController::class, 'takeUp'])->name('take_up');
                    Route::post('{term}/ask', [TermsController::class, 'ask'])->name('ask');
                    Route::post('{term}/end', [TermsController::class, 'end'])->name('end');
                    Route::post('{term}/credits', [TermsController::class, 'credit'])->name('credit');
                    Route::post('{term}/credits/{credit}/take-back', [TermsController::class, 'takeBack'])->name('take_back');
                });
            });
        });
    },
];
