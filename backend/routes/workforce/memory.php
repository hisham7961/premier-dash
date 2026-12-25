<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Memory\KnowledgeController;
use App\Http\Controllers\Api\V1\Workforce\Memory\PreferencesController;
use App\Http\Controllers\Api\V1\Workforce\Memory\PublicKnowledgeController;
use App\Http\Controllers\Api\V1\Workforce\Memory\RecallController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        Route::prefix('knowledge')->name('knowledge.')->group(static function (): void {
            $keeps = 'permission:'.Permissions::WORKFORCE_KNOWLEDGE;

            Route::get('', [KnowledgeController::class, 'index'])->name('index');
            // Whoever may enter may propose. It holds at once only where somebody who manages it says it.
            Route::post('', [KnowledgeController::class, 'store'])->name('store');
            Route::get('known', [RecallController::class, 'known'])->name('known');
            Route::get('preview', [RecallController::class, 'preview'])->middleware($keeps)->name('preview');
            Route::get('reads', [RecallController::class, 'reads'])->middleware('permission:'.Permissions::WORKFORCE_VIEW_AUDIT)->name('reads');
            Route::get('terms', [RecallController::class, 'terms'])->name('terms');
            Route::put('terms', [RecallController::class, 'agree'])->middleware(['permission:'.Permissions::WORKFORCE_GOVERN, 'reauth'])->name('terms.update');
            Route::prefix('{knowledge}')->whereNumber('knowledge')->group(static function () use ($keeps): void {
                Route::get('', [KnowledgeController::class, 'show'])->name('show');
                Route::post('corrections', [KnowledgeController::class, 'correct'])->name('correct');
                // Whoever proposed something may take it back, so the permission to agree is asked behind the door.
                Route::post('decision', [KnowledgeController::class, 'decide'])->name('decide');
                Route::post('end', [KnowledgeController::class, 'end'])->middleware($keeps)->name('end');
                Route::post('forget', [KnowledgeController::class, 'forget'])->middleware([$keeps, 'reauth'])->name('forget');
                Route::put('hold', [KnowledgeController::class, 'hold'])->middleware(['permission:'.Permissions::LEGAL_MANAGE_SETTINGS, 'reauth'])->name('hold');
            });
        });
    },
    'center' => static function (): void {
        Route::prefix('public-knowledge')->name('public_knowledge.')->group(static function (): void {
            $runs = ['permission:'.Permissions::WORKFORCE_ADMINISTER, 'reauth'];

            Route::get('', [PublicKnowledgeController::class, 'index'])->name('index');
            Route::post('', [PublicKnowledgeController::class, 'store'])->middleware('permission:'.Permissions::WORKFORCE_KNOWLEDGE)->name('store');
            Route::post('{public}/decision', [PublicKnowledgeController::class, 'decide'])->whereNumber('public')->middleware($runs)->name('decide');
            Route::post('{public}/withdraw', [PublicKnowledgeController::class, 'withdraw'])->whereNumber('public')->middleware($runs)->name('withdraw');
        });
    },
    'mine' => static function (): void {
        Route::prefix('preferences')->name('preferences.')->group(static function (): void {
            Route::get('', [PreferencesController::class, 'index'])->name('index');
            Route::post('', [PreferencesController::class, 'store'])->name('store');
            Route::put('{preference}', [PreferencesController::class, 'update'])->whereNumber('preference')->name('update');
            Route::delete('{preference}', [PreferencesController::class, 'destroy'])->whereNumber('preference')->name('destroy');
        });
    },
];
