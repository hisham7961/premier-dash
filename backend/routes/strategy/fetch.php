<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Sources\ReadSitesController;
use App\Http\Controllers\Api\V1\Strategy\Sources\SourcesController;
use App\Models\ResearchAdapter;
use Illuminate\Support\Facades\Route;

/** How the public web is reached and read, for the whole installation. */
return [
    'center' => static function (): void {
        $manage = 'permission:'.Permissions::STRATEGY_MANAGE_RESEARCH;

        Route::get('sources', [SourcesController::class, 'show'])->middleware('permission:'.Permissions::STRATEGY_VIEW_SOURCES)->name('sources.show');

        Route::middleware($manage)->name('sources.')->group(static function (): void {
            // Without the password: whoever sees something go wrong has to be able to stop it at once.
            Route::put('sources/pause', [SourcesController::class, 'pause'])->name('pause');
            Route::put('sources/adapters/{adapter}', [SourcesController::class, 'changeAdapter'])
                ->whereIn('adapter', [ResearchAdapter::BROWSER, ResearchAdapter::LISTS, ResearchAdapter::NAMED, ResearchAdapter::SERVICE, ResearchAdapter::MODEL])
                ->middleware('reauth')->name('adapters.update');
            Route::post('sources/browser/look', [SourcesController::class, 'lookAtTheBrowser'])->name('browser.look');
            Route::post('sources/lists', [SourcesController::class, 'addList'])->name('lists.store');
            Route::put('sources/lists/{list}', [SourcesController::class, 'turnList'])->whereNumber('list')->name('lists.update');
            Route::delete('sources/lists/{list}', [SourcesController::class, 'removeList'])->whereNumber('list')->name('lists.destroy');

            Route::get('sources/sites', [ReadSitesController::class, 'index'])->name('sites.index');
            Route::post('sources/sites', [ReadSitesController::class, 'store'])->name('sites.store');
            Route::get('sources/sites/{host}', [ReadSitesController::class, 'show'])->whereNumber('host')->name('sites.show');
            Route::patch('sources/sites/{host}', [ReadSitesController::class, 'update'])->whereNumber('host')->name('sites.update');
            Route::put('sources/sites/{host}/standing', [ReadSitesController::class, 'stand'])->whereNumber('host')->name('sites.standing');
            Route::get('sources/pages/{page}', [ReadSitesController::class, 'page'])->whereNumber('page')->name('pages.show');
            Route::post('sources/pages/{page}/translation', [ReadSitesController::class, 'translate'])->whereNumber('page')
                ->middleware('permission:'.Permissions::STRATEGY_USE_AI)->name('pages.translate');
        });
    },
];
