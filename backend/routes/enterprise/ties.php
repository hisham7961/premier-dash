<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Enterprise\Ties\CasesController;
use App\Http\Controllers\Api\V1\Enterprise\Ties\MoneyController;
use App\Http\Controllers\Api\V1\Enterprise\Ties\TolerancesController;
use Illuminate\Support\Facades\Route;

/** What belongs together and where it does not agree. Reading asks for what each side takes, deciding for `enterprise.reconcile`. */
return [
    'company' => static function (): void {
        $decide = 'permission:'.Permissions::ENTERPRISE_RECONCILE;

        Route::prefix('cases')->name('cases.')->whereNumber(['case', 'approval'])->group(static function () use ($decide): void {
            Route::get('/', [CasesController::class, 'index'])->name('index');
            Route::post('look', [CasesController::class, 'look'])->middleware([$decide, 'throttle:sync'])->name('look');
            Route::get('tolerances', [TolerancesController::class, 'index'])->middleware($decide)->name('tolerances');
            Route::post('tolerances', [TolerancesController::class, 'propose'])->middleware($decide)->name('tolerances.propose');
            // What each request takes is asked by the gate, which knows it for every kind of them.
            Route::post('requests/{approval}/approve', [TolerancesController::class, 'approve'])->middleware(['reauth', 'guardrail:approval.grant'])->name('requests.approve');
            Route::post('requests/{approval}/refuse', [TolerancesController::class, 'refuse'])->middleware('reauth')->name('requests.refuse');
            Route::get('{case}', [CasesController::class, 'show'])->name('show');
            Route::post('{case}/accept', [CasesController::class, 'accept'])->middleware($decide)->name('accept');
        });

        Route::prefix('money')->name('money.')->whereNumber('tie')->group(static function () use ($decide): void {
            Route::get('find', [MoneyController::class, 'find'])->middleware('throttle:analytics')->name('find');
            Route::get('agreed', [MoneyController::class, 'agreed'])->middleware('throttle:analytics')->name('agreed');
            Route::get('way/{kind}/{origin}/{key}', [MoneyController::class, 'way'])->where(['kind' => '[a-z]+', 'origin' => '(source|odoo):[0-9]{1,18}', 'key' => '.{1,200}'])->name('way');
            Route::post('ties', [MoneyController::class, 'tie'])->middleware($decide)->name('ties.make');
            Route::post('ties/{tie}/confirm', [MoneyController::class, 'confirm'])->middleware($decide)->name('ties.confirm');
            Route::post('ties/{tie}/undo', [MoneyController::class, 'undo'])->middleware($decide)->name('ties.undo');
        });
    },
];
