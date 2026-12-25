<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\People\ColleaguesController;
use App\Http\Controllers\Api\V1\Workforce\People\EmployeePartsController;
use App\Http\Controllers\Api\V1\Workforce\People\OrganisationController;
use App\Http\Controllers\Api\V1\Workforce\People\WhoWorksOnController;
use App\Http\Controllers\Api\V1\Workforce\People\WorkInHandController;
use Illuminate\Support\Facades\Route;

/*
| The organisation of an office, one colleague, the parts of the page of an employee, and what a colleague says of the
| work they were given.
*/
return [
    'office' => static function (): void {
        $view = 'permission:'.Permissions::WORKFORCE_VIEW;
        $staff = 'permission:'.Permissions::WORKFORCE_STAFF.'|'.Permissions::WORKFORCE_APPOINT;
        $assign = 'permission:'.Permissions::WORKFORCE_ASSIGN;

        Route::get('organisation', OrganisationController::class)->middleware($view)->name('organisation');
        Route::get('colleagues/{user}', ColleaguesController::class)->whereNumber('user')->middleware($view)->name('colleagues.show');
        Route::post('people/{person}/hand-over', [EmployeePartsController::class, 'handOverOfPerson'])->whereNumber('person')->middleware($assign)->name('people.hand_over');

        Route::prefix('deployments/{deployment}')->name('deployments.')->whereNumber('deployment')->controller(EmployeePartsController::class)->group(static function () use ($view, $staff, $assign): void {
            Route::get('history', 'history')->middleware($view)->name('history');
            Route::get('officer', 'officer')->middleware($view)->name('officer');
            Route::post('promotion', 'promote')->middleware($staff)->name('promote');
            Route::post('hand-over', 'handOver')->middleware($assign)->name('hand_over');
        });

        // Whose work it is decides, and `OrderRights` is asked for it.
        Route::prefix('orders/{order}')->name('orders.')->whereNumber('order')->controller(WorkInHandController::class)->middleware($view)->group(static function (): void {
            Route::post('accept', 'accept')->name('accept');
            Route::post('decline', 'decline')->name('decline');
            Route::post('ask-back', 'askBack')->name('ask_back');
            Route::post('evidence', 'attach')->name('attach');
            Route::post('done-outside', 'doneOutside')->name('done_outside');
        });
    },
    'mine' => static function (): void {
        Route::get('who-works-on', WhoWorksOnController::class)->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('who_works_on');
        Route::get('work-behind', [WhoWorksOnController::class, 'behind'])->middleware('permission:'.Permissions::WORKFORCE_VIEW)->name('work_behind');
    },
];
