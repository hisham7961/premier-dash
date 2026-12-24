<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Office\BriefController;
use App\Http\Controllers\Api\V1\Strategy\Office\GroupTowerController;
use App\Http\Controllers\Api\V1\Strategy\Office\MeetingController;
use App\Http\Controllers\Api\V1\Strategy\Office\OfficeController;
use App\Http\Controllers\Api\V1\Strategy\Office\PressingController;
use Illuminate\Support\Facades\Route;

/** The control tower, the briefs and the executive office. */
return [
    'company' => static function (): void {
        Route::prefix('office')->name('office.')->group(static function (): void {
            $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

            Route::get('tower', [OfficeController::class, 'tower'])->middleware('throttle:analytics')->name('tower');
            Route::get('today', [OfficeController::class, 'today'])->name('today');
            Route::get('settings', [OfficeController::class, 'settings'])->name('settings.show');
            Route::put('settings', [OfficeController::class, 'update'])->name('settings.update');
            Route::get('people', [OfficeController::class, 'people'])->name('people');
            Route::get('sent', [OfficeController::class, 'sent'])->name('sent');

            Route::get('briefs', [BriefController::class, 'index'])->name('briefs.index');
            Route::post('briefs', [BriefController::class, 'store'])->middleware([$prepare, 'throttle:20,1'])->name('briefs.store');
            Route::get('briefs/{brief}', [BriefController::class, 'show'])->whereNumber('brief')->name('briefs.show');
            Route::post('briefs/{brief}/acknowledge', [BriefController::class, 'acknowledge'])->whereNumber('brief')->name('briefs.acknowledge');
            Route::post('briefs/{brief}/tasks', [BriefController::class, 'task'])->whereNumber('brief')->middleware($prepare)->name('briefs.tasks.store');
            Route::post('briefs/{brief}/decisions', [BriefController::class, 'decision'])->whereNumber('brief')->middleware($prepare)->name('briefs.decisions.store');
            Route::post('briefs/{brief}/words', [BriefController::class, 'words'])->whereNumber('brief')->middleware(['permission:'.Permissions::STRATEGY_USE_AI, 'throttle:ai'])->name('briefs.words');
            Route::post('briefs/{brief}/report', [BriefController::class, 'report'])->whereNumber('brief')
                ->middleware(['permission:'.Permissions::STRATEGY_EXPORT, 'permission:'.Permissions::REPORTS_EXPORT, 'throttle:exports', 'guardrail:export.produce,strategy_brief'])->name('briefs.report');

            Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
            Route::post('meetings', [MeetingController::class, 'open'])->name('meetings.open');
            Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->whereNumber('meeting')->name('meetings.show');
            Route::put('meetings/{meeting}/conversation', [MeetingController::class, 'conversation'])->whereNumber('meeting')->middleware('permission:'.Permissions::STRATEGY_USE_AI)->name('meetings.conversation');
            Route::post('meetings/{meeting}/reports', [MeetingController::class, 'report'])->whereNumber('meeting')->name('meetings.reports.store');
            Route::post('meetings/{meeting}/end', [MeetingController::class, 'end'])->whereNumber('meeting')->name('meetings.end');
        });
    },
    'center' => static function (): void {
        Route::get('pressing', PressingController::class)->middleware('throttle:analytics')->name('office.pressing');
    },
    'group' => static function (): void {
        Route::get('office/tower', GroupTowerController::class)->middleware('throttle:analytics')->name('office.tower');
    },
];
