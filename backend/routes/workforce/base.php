<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Http\Controllers\Api\V1\Workforce\Base\ChoicesController;
use App\Http\Controllers\Api\V1\Workforce\Base\DepartmentsController;
use App\Http\Controllers\Api\V1\Workforce\Base\DeploymentsController;
use App\Http\Controllers\Api\V1\Workforce\Base\EmployeesController;
use App\Http\Controllers\Api\V1\Workforce\Base\OfficesController;
use App\Http\Controllers\Api\V1\Workforce\Base\PeopleController;
use App\Http\Controllers\Api\V1\Workforce\Base\TemplatesController;
use App\Http\Controllers\Api\V1\Workforce\Base\VersionsController;
use App\Http\Middleware\EnterWorkforceOffice;
use Illuminate\Support\Facades\Route;

return [
    'center' => static function (): void {
        $administer = ['permission:'.Permissions::WORKFORCE_ADMINISTER, 'reauth'];

        Route::get('offices', [OfficesController::class, 'index'])->name('offices.index');
        Route::post('offices', [OfficesController::class, 'store'])->middleware($administer)->name('offices.store');
        Route::put('switch', [OfficesController::class, 'turnCenter'])->middleware($administer)->name('switch.update');
        Route::get('templates', [TemplatesController::class, 'index'])->name('templates.index');
        Route::get('templates/{template}', [TemplatesController::class, 'show'])->where('template', '[a-z_]+')->name('templates.show');
    },
    'office' => static function (): void {
        Route::put('state', [OfficesController::class, 'put'])->withoutMiddleware('workforce.office')
            ->middleware(['workforce.office:'.EnterWorkforceOffice::WHILE_OFF, 'permission:'.Permissions::WORKFORCE_ADMINISTER.'|'.Permissions::WORKFORCE_STOP.'|'.Permissions::WORKFORCE_GOVERN, 'reauth'])->name('state.update');

        $staff = 'permission:'.Permissions::WORKFORCE_STAFF;
        $appoint = 'permission:'.Permissions::WORKFORCE_APPOINT;

        Route::get('choices', [ChoicesController::class, 'index'])->name('choices.index');

        Route::prefix('departments')->name('departments.')->whereNumber('department')->group(static function () use ($staff): void {
            Route::get('/', [DepartmentsController::class, 'index'])->name('index');
            Route::post('/', [DepartmentsController::class, 'store'])->middleware($staff)->name('store');
            Route::put('{department}', [DepartmentsController::class, 'update'])->middleware($staff)->name('update');
            Route::post('{department}/close', [DepartmentsController::class, 'close'])->middleware($staff)->name('close');
            Route::post('{department}/reopen', [DepartmentsController::class, 'reopen'])->middleware($staff)->name('reopen');
        });

        Route::get('employees', [EmployeesController::class, 'index'])->name('employees.index');
        Route::post('employees', [EmployeesController::class, 'store'])->middleware($staff)->name('employees.store');
        Route::get('employees/pool', [EmployeesController::class, 'pool'])->middleware($staff)->name('employees.pool');

        // Which permission an act takes depends on where the employee stands, and `StaffDesk` asks for it.
        Route::prefix('deployments/{deployment}')->name('deployments.')->whereNumber('deployment')->group(static function () use ($staff): void {
            Route::get('/', [DeploymentsController::class, 'show'])->name('show');
            Route::put('/', [DeploymentsController::class, 'rename'])->name('update');
            Route::put('place', [DeploymentsController::class, 'place'])->name('place');
            Route::get('foreseen', [DeploymentsController::class, 'foreseen'])->name('foreseen');
            Route::post('moves', [DeploymentsController::class, 'move'])->name('move');
            Route::get('versions', [VersionsController::class, 'index'])->name('versions.index');
            Route::post('versions', [VersionsController::class, 'store'])->middleware($staff)->name('versions.store');
        });

        Route::prefix('versions/{version}')->name('versions.')->whereNumber('version')->group(static function () use ($staff, $appoint): void {
            Route::get('/', [VersionsController::class, 'show'])->name('show');
            Route::put('/', [VersionsController::class, 'update'])->middleware($staff)->name('update');
            Route::delete('/', [VersionsController::class, 'destroy'])->middleware($staff)->name('destroy');
            Route::post('moves', [VersionsController::class, 'move'])->name('move');
            Route::post('approve', [VersionsController::class, 'approve'])->middleware([$appoint, 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::WORKFORCE_VERSION_APPROVE])->name('approve');
        });

        Route::prefix('people')->name('people.')->whereNumber('person')->group(static function () use ($staff, $appoint): void {
            Route::get('/', [PeopleController::class, 'index'])->name('index');
            Route::post('/', [PeopleController::class, 'store'])->middleware($staff)->name('store');
            Route::get('candidates', [PeopleController::class, 'candidates'])->middleware($staff)->name('candidates');
            Route::get('{person}', [PeopleController::class, 'show'])->name('show');
            Route::put('{person}', [PeopleController::class, 'update'])->middleware($staff)->name('update');
            Route::put('{person}/standing', [PeopleController::class, 'stand'])->name('stand');
            Route::post('{person}/leave', [PeopleController::class, 'leave'])->middleware($appoint)->name('leave');
        });
    },
];
