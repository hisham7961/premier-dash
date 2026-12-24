<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Know\AssetController;
use App\Http\Controllers\Api\V1\Strategy\Know\BrandController;
use App\Http\Controllers\Api\V1\Strategy\Know\EvidenceImportController;
use App\Http\Controllers\Api\V1\Strategy\Know\FactController;
use App\Http\Controllers\Api\V1\Strategy\Know\OfferController;
use App\Http\Controllers\Api\V1\Strategy\Know\PaperController;
use App\Http\Controllers\Api\V1\Strategy\Know\ProfileController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        $profile = 'permission:'.Permissions::STRATEGY_MANAGE_PROFILE;
        $assets = 'permission:'.Permissions::STRATEGY_MANAGE_ASSETS;

        Route::prefix('profile')->name('know.profile.')->group(static function () use ($profile): void {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::get('draft', [ProfileController::class, 'draft'])->name('draft');
            Route::get('choices', [ProfileController::class, 'choices'])->name('choices');
            Route::get('questions', [ProfileController::class, 'questions'])->name('questions');
            Route::get('evidence', [ProfileController::class, 'evidence'])->name('evidence');
            Route::get('versions', [ProfileController::class, 'index'])->name('versions.index');
            Route::get('versions/{version}', [ProfileController::class, 'version'])->whereNumber('version')->name('versions.show');
            Route::post('versions', [ProfileController::class, 'store'])->middleware($profile)->name('versions.store');
            Route::post('look', [ProfileController::class, 'look'])->middleware([$profile, 'throttle:6,1'])->name('look');
        });

        Route::prefix('facts')->name('know.facts.')->whereNumber('fact')->group(static function () use ($profile): void {
            Route::get('/', [FactController::class, 'index'])->name('index');
            Route::get('{fact}', [FactController::class, 'show'])->name('show');
            Route::middleware($profile)->group(static function (): void {
                Route::post('/', [FactController::class, 'store'])->name('store');
                Route::post('decisions', [FactController::class, 'decide'])->name('decide');
                Route::post('{fact}/withdraw', [FactController::class, 'withdraw'])->name('withdraw');
                Route::put('{fact}/public', [FactController::class, 'outside'])->name('public');
                Route::post('{fact}/ask', [FactController::class, 'ask'])->name('ask');
            });
        });

        Route::prefix('brands')->name('know.brands.')->whereNumber(['brand', 'role'])->group(static function () use ($profile): void {
            Route::get('/', [BrandController::class, 'index'])->name('index');
            Route::get('proofs', [BrandController::class, 'proofs'])->middleware($profile)->name('proofs');
            Route::get('{brand}', [BrandController::class, 'show'])->name('show');
            Route::middleware($profile)->group(static function (): void {
                Route::post('/', [BrandController::class, 'store'])->name('store');
                Route::post('decisions', [BrandController::class, 'decide'])->name('decide');
                Route::patch('{brand}', [BrandController::class, 'update'])->name('update');
                Route::post('{brand}/roles', [BrandController::class, 'giveRole'])->name('roles.store');
                Route::patch('{brand}/roles/{role}', [BrandController::class, 'mendRole'])->name('roles.update');
                Route::post('{brand}/roles/{role}/withdraw', [BrandController::class, 'takeRoleBack'])->name('roles.withdraw');
            });
        });

        Route::prefix('offers')->name('know.offers.')->whereNumber('offer')->group(static function () use ($profile): void {
            Route::get('/', [OfferController::class, 'index'])->name('index');
            Route::get('{offer}', [OfferController::class, 'show'])->name('show');
            Route::middleware($profile)->group(static function (): void {
                Route::post('/', [OfferController::class, 'store'])->name('store');
                Route::post('decisions', [OfferController::class, 'decide'])->name('decide');
                Route::patch('{offer}', [OfferController::class, 'update'])->name('update');
                Route::post('{offer}/prices', [OfferController::class, 'price'])->name('prices.store');
            });
        });

        Route::prefix('assets')->name('know.assets.')->whereNumber('asset')->group(static function () use ($assets): void {
            Route::get('/', [AssetController::class, 'index'])->name('index');
            Route::get('{asset}', [AssetController::class, 'show'])->name('show');
            Route::middleware($assets)->group(static function (): void {
                Route::post('/', [AssetController::class, 'store'])->name('store');
                Route::post('decisions', [AssetController::class, 'decide'])->name('decide');
                Route::patch('{asset}', [AssetController::class, 'update'])->name('update');
                Route::post('{asset}/look', [AssetController::class, 'look'])->middleware('throttle:20,1')->name('look');
            });
        });

        Route::prefix('evidence-imports')->name('know.imports.')->middleware($profile)->whereNumber('import')->group(static function (): void {
            Route::get('/', [EvidenceImportController::class, 'index'])->name('index');
            Route::post('/', [EvidenceImportController::class, 'store'])->middleware('throttle:20,1')->name('store');
            Route::get('{import}', [EvidenceImportController::class, 'show'])->name('show');
            Route::put('{import}/mapping', [EvidenceImportController::class, 'map'])->name('map');
            Route::post('{import}/take', [EvidenceImportController::class, 'take'])->name('take');
            Route::post('{import}/drop', [EvidenceImportController::class, 'drop'])->name('drop');
        });

        // A yes to a partner asks for a paper, so whoever judges one can bring it and see what is there. What stands in it is for the profile.
        Route::prefix('papers')->name('know.papers.')->whereNumber('paper')->group(static function () use ($profile): void {
            $either = $profile.'|'.Permissions::STRATEGY_EVALUATE_SOURCES;

            Route::get('/', [PaperController::class, 'index'])->middleware($either)->name('index');
            Route::post('/', [PaperController::class, 'store'])->middleware([$either, 'throttle:20,1'])->name('store');
            Route::get('{paper}', [PaperController::class, 'show'])->middleware($profile)->name('show');
        });
    },
];
