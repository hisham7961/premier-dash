<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Http\Controllers\Api\V1\Strategy\Presence\AdviceController;
use App\Http\Controllers\Api\V1\Strategy\Presence\ChannelController;
use App\Http\Controllers\Api\V1\Strategy\Presence\FindingController;
use App\Http\Controllers\Api\V1\Strategy\Presence\MentionController;
use App\Http\Controllers\Api\V1\Strategy\Presence\PresenceController;
use Illuminate\Support\Facades\Route;

return [
    'company' => static function (): void {
        $look = 'permission:'.Permissions::STRATEGY_MANAGE_WATCHLISTS;
        $judge = 'permission:'.Permissions::STRATEGY_EVALUATE_SOURCES;
        $prepare = 'permission:'.Permissions::STRATEGY_PREPARE;

        Route::prefix('presence')->name('presence.')->whereNumber(['place', 'finding', 'mention', 'advice'])->group(static function () use ($look, $judge, $prepare): void {
            Route::get('/', [PresenceController::class, 'index'])->name('index');
            Route::get('sites/{place}', [PresenceController::class, 'show'])->name('sites.show');
            Route::get('sites/{place}/pages', [PresenceController::class, 'pages'])->name('sites.pages');
            Route::post('places/{place}/look', [PresenceController::class, 'look'])->middleware($look)->name('places.look');
            Route::get('score', [PresenceController::class, 'score'])->name('score.show');
            Route::get('evidence', [PresenceController::class, 'evidence'])->name('evidence');

            Route::get('findings', [FindingController::class, 'index'])->name('findings.index');
            Route::get('findings/{finding}', [FindingController::class, 'show'])->name('findings.show');
            Route::post('findings/{finding}/decision', [FindingController::class, 'decide'])->middleware($judge)->name('findings.decide');
            Route::put('findings/{finding}/law-link', [FindingController::class, 'linkTheLaw'])->middleware($judge)->name('findings.law_link');

            Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
            Route::get('channels/{place}', [ChannelController::class, 'show'])->name('channels.show');
            Route::get('channels/{place}/posts', [ChannelController::class, 'posts'])->name('channels.posts');
            Route::get('channels/{place}/exports', [ChannelController::class, 'exports'])->name('channels.exports.index');
            Route::post('channels/{place}/exports', [ChannelController::class, 'bring'])->middleware($prepare)->name('channels.exports.store');

            Route::get('mentions', [MentionController::class, 'index'])->name('mentions.index');
            Route::post('mentions', [MentionController::class, 'store'])->middleware($look)->name('mentions.store');
            Route::get('mentions/{mention}', [MentionController::class, 'show'])->name('mentions.show');
            Route::post('mentions/{mention}/decision', [MentionController::class, 'decide'])->middleware($judge)->name('mentions.decide');
            Route::put('mentions/{mention}/law-link', [MentionController::class, 'linkTheLaw'])->middleware($judge)->name('mentions.law_link');
            Route::post('mentions/{mention}/party', [MentionController::class, 'party'])->middleware($judge)->name('mentions.party');

            Route::get('advice', [AdviceController::class, 'index'])->name('advice.index');
            Route::get('advice/{advice}', [AdviceController::class, 'show'])->name('advice.show');
            Route::middleware($prepare)->group(static function (): void {
                Route::get('advice/{advice}/people', [AdviceController::class, 'people'])->name('advice.people');
                Route::post('advice/{advice}/state', [AdviceController::class, 'move'])->name('advice.move');
                Route::put('advice/{advice}/draft', [AdviceController::class, 'write'])->name('advice.write');
                Route::post('advice/{advice}/task', [AdviceController::class, 'give'])->name('advice.give');
                Route::put('advice/{advice}/law-link', [AdviceController::class, 'linkTheLaw'])->name('advice.law_link');
                Route::post('advice/{advice}/draft/wording', [AdviceController::class, 'haveItWorded'])->middleware('permission:'.Permissions::STRATEGY_USE_AI)->name('advice.word');
            });
        });
    },
];
