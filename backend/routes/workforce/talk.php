<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Talk\EmployeeTalkController;
use App\Http\Controllers\Api\V1\Workforce\Talk\MeetingsController;
use App\Http\Controllers\Api\V1\Workforce\Talk\MessagesController;
use App\Http\Controllers\Api\V1\Workforce\Talk\MyAssistantController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $talk = 'permission:'.Permissions::WORKFORCE_USE_AI;
        $assign = 'permission:'.Permissions::WORKFORCE_ASSIGN;

        Route::prefix('messages')->name('messages.')->whereNumber('message')->middleware($view)->controller(MessagesController::class)->group(static function (): void {
            Route::get('/', 'index')->name('index');
            // A request is asked of `OrderRights` and the board as work besides.
            Route::post('/', 'store')->name('store');
            Route::get('{message}', 'show')->name('show');
            Route::post('{message}/read', 'read')->name('read');
        });

        Route::prefix('meetings')->name('meetings.')->whereNumber(['meeting', 'item'])->controller(MeetingsController::class)->group(static function () use ($view, $assign): void {
            Route::post('/', 'store')->middleware($assign)->name('store');

            // Who may do what in one is asked by `MeetingRights`.
            Route::middleware($view)->group(static function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('now', 'now')->name('now');
                Route::get('{meeting}', 'show')->name('show');
                Route::post('{meeting}/items', 'put')->name('items.store');
                Route::post('{meeting}/items/{item}/{act}', 'item')->whereIn('act', ['decide', 'give', 'take-back'])->name('items.act');
                Route::post('{meeting}/{act}', 'act')->whereIn('act', ['agree', 'decline', 'open', 'move', 'join', 'leave', 'invite', 'end', 'call-off', 'confirm'])->name('act');
            });
        });

        Route::get('employees/{deployment}/talk', [EmployeeTalkController::class, 'show'])->whereNumber('deployment')->middleware($talk)->name('talk.show');
        // Their own assistant is given work without giving work to others, so the right to give is asked inside.
        Route::post('employees/{deployment}/work', [EmployeeTalkController::class, 'give'])->whereNumber('deployment')->middleware($talk)->name('talk.work');

        Route::controller(MyAssistantController::class)->middleware($talk)->name('assistant.')->group(static function (): void {
            Route::get('assistant', 'show')->name('show');
            Route::post('assistant', 'store')->name('store');
            Route::put('assistant', 'allow')->name('allow');
        });
    },
];
