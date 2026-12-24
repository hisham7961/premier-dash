<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Profile\Books\LooksInTheBooks;
use App\Domain\Strategy\Profile\Registers\LooksAtTheAssets;
use App\Domain\Strategy\Profile\Surfaces\FindsTheRegisters;
use App\Domain\Strategy\Profile\Surfaces\ProfileOnTheSurfaces;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyProfileFact;
use Illuminate\Support\ServiceProvider;

/** Who a company is: what the rest of the center is told of it, and what it is worked out from. */
final class KnowProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(KnowsTheRegister::class, RegisterForTheProfile::class);
        $this->app->tag([ProfileOnTheSurfaces::class], [TellsTheTower::class, SaysWhatWaits::class, SpeaksInABrief::class, StandsInThePortfolio::class]);
        $this->app->tag([FindsTheRegisters::class], IsFoundBySearch::class);
        $this->app->tag([LooksInTheBooks::class, LooksAtTheAssets::class], TakesATurn::class);

        $this->app->afterResolving(KindsOfWork::class, static function (KindsOfWork $kinds): void {
            $kinds->register(new KindOfWork(
                StrategyProfileFact::class, 'strategy.know.correct', (string) __('strategy_know.work.correct', [], 'en'), (string) __('strategy_know.work.correct', [], 'ar'),
                Permissions::STRATEGY_MANAGE_PROFILE, Permissions::STRATEGY_MANAGE_PROFILE,
            ));
        });
    }
}
