<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Workforce\Studio\ApproversController;
use App\Http\Controllers\Api\V1\Workforce\Studio\OfficeTemplatesController;
use App\Http\Controllers\Api\V1\Workforce\Studio\ProposalsController;
use App\Http\Controllers\Api\V1\Workforce\Studio\StudioController;
use App\Http\Controllers\Api\V1\Workforce\Studio\VersionPagesController;
use Illuminate\Support\Facades\Route;

return [
    'office' => static function (): void {
        $staff = 'permission:'.Permissions::WORKFORCE_STAFF;
        $govern = 'permission:'.Permissions::WORKFORCE_GOVERN;
        // Whoever writes and whoever approves.
        $both = 'permission:'.Permissions::WORKFORCE_STAFF.'|'.Permissions::WORKFORCE_APPOINT;

        Route::prefix('studio')->name('studio.')->whereNumber(['template', 'answer', 'approver'])->group(static function () use ($staff, $govern, $both): void {
            Route::middleware($both)->group(static function (): void {
                Route::get('/', [StudioController::class, 'show'])->name('show');
                Route::get('choices', [StudioController::class, 'choices'])->name('choices');
                Route::get('roles', [StudioController::class, 'roles'])->name('roles');
                Route::get('templates', [OfficeTemplatesController::class, 'index'])->name('templates.index');
                Route::get('templates/{template}', [OfficeTemplatesController::class, 'show'])->name('templates.show');
                Route::get('approvers', [ApproversController::class, 'index'])->name('approvers.index');
            });

            Route::middleware($staff)->group(static function (): void {
                Route::get('beginning', [StudioController::class, 'beginning'])->name('beginning');
                Route::post('templates', [OfficeTemplatesController::class, 'store'])->name('templates.store');
                Route::put('templates/{template}', [OfficeTemplatesController::class, 'update'])->name('templates.update');
                Route::post('templates/{template}/close', [OfficeTemplatesController::class, 'close'])->name('templates.close');
                Route::post('templates/{template}/reopen', [OfficeTemplatesController::class, 'reopen'])->name('templates.reopen');
                Route::get('proposals', [ProposalsController::class, 'index'])->name('proposals.index');
                Route::post('proposals/put-aside', [ProposalsController::class, 'putAside'])->name('proposals.put_aside');
                Route::post('proposals/answers/{answer}/take-back', [ProposalsController::class, 'takeBack'])->name('proposals.take_back');
            });

            Route::get('approvers/candidates', [ApproversController::class, 'candidates'])->middleware($govern)->name('approvers.candidates');

            Route::middleware([$govern, 'reauth'])->group(static function (): void {
                Route::post('approvers', [ApproversController::class, 'store'])->name('approvers.store');
                Route::post('approvers/{approver}/end', [ApproversController::class, 'end'])->name('approvers.end');
            });
        });

        Route::prefix('versions/{version}')->name('versions.')->whereNumber('version')->group(static function () use ($both): void {
            Route::get('builder', [VersionPagesController::class, 'builder'])->middleware($both)->name('builder');
            Route::get('preview', [VersionPagesController::class, 'preview'])->name('preview');
            Route::get('compare', [VersionPagesController::class, 'compare'])->name('compare');
        });
        Route::get('deployments/{deployment}/history', [VersionPagesController::class, 'history'])->whereNumber('deployment')->name('deployments.history');
    },
];
