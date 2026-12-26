<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Hub\DoorsController;
use App\Http\Controllers\Api\V1\Enterprise\Hub\EventsController;
use App\Http\Controllers\Api\V1\Enterprise\Hub\FollowsController;
use App\Http\Controllers\Api\V1\Enterprise\Hub\MessagesController;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        Route::get('hub-health', [EventsController::class, 'everywhere'])->middleware('permission:'.Permissions::ENTERPRISE_ADMINISTER)->name('hub_health.show');
    },
    'company' => static function (): void {
        Route::get('events', [EventsController::class, 'index'])->name('events.index');
        Route::get('events/{event}', [EventsController::class, 'show'])->whereNumber('event')->name('events.show');
        Route::get('event-replays', [EventsController::class, 'replays'])->name('event_replays.index');
        Route::get('event-follows', [FollowsController::class, 'index'])->name('event_follows.index');
        Route::put('event-follows/{type}', [FollowsController::class, 'update'])->where('type', '[a-z]+\.[a-z_]+')->middleware('permission:'.Permissions::ENTERPRISE_ADMINISTER)->name('event_follows.update');
        Route::get('messages', [MessagesController::class, 'index'])->name('messages.index');
        Route::get('hooks', [DoorsController::class, 'index'])->name('hooks.index');

        // Heard again are events that were missed, and what already had its effect has none a second time.
        Route::middleware('permission:'.Permissions::ENTERPRISE_REPROCESS)->group(static function (): void {
            Route::post('events/foresee', [EventsController::class, 'foresee'])->name('events.foresee');
            Route::post('events/again', [EventsController::class, 'again'])->middleware(['reauth', 'throttle:sync'])->name('events.again');
            Route::post('messages/{message}/again', [MessagesController::class, 'again'])->whereNumber('message')->middleware('throttle:sync')->name('messages.again');
        });

        // The address and the secret stand in the answer once. A person enters them at the provider; from here nothing is registered there.
        Route::middleware('permission:'.Permissions::ENTERPRISE_CONNECT)->group(static function (): void {
            Route::post('sources/{source}/hook', [DoorsController::class, 'make'])->whereNumber('source')->middleware('reauth')->name('hooks.store');
            Route::put('hooks/{hook}/secret', [DoorsController::class, 'changeSecret'])->whereNumber('hook')->middleware('reauth')->name('hooks.secret');
            Route::put('hooks/{hook}/state', [DoorsController::class, 'move'])->whereNumber('hook')->name('hooks.state');
        });
    },
];
