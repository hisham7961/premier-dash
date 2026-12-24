<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Office\BriefMaker;
use App\Domain\Strategy\Office\BriefWork;
use App\Domain\Strategy\Office\CenterInTheSearch;
use App\Domain\Strategy\Office\FiguresOfTheDays;
use App\Domain\Strategy\Office\OfficeHears;
use App\Domain\Strategy\Office\OfficeTold;
use App\Domain\Strategy\Office\TellsWhatIsGrave;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Office\WhatWaits;
use App\Domain\Strategy\Office\WritesTheBriefs;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyBrief;
use App\Providers\StrategyServiceProvider;
use Illuminate\Support\ServiceProvider;

/** The executive office. It gathers what every part tells and never asks for one of them by name. */
final class OfficeProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->when(BriefMaker::class)->needs('$parts')->giveTagged(SpeaksInABrief::class);
        $this->app->when(Tower::class)->needs('$parts')->giveTagged(TellsTheTower::class);
        $this->app->when(WhatWaits::class)->needs('$parts')->giveTagged(SaysWhatWaits::class);
        $this->app->when(CenterInTheSearch::class)->needs('$parts')->giveTagged(IsFoundBySearch::class);
        $this->app->when(CenterInTheSearch::class)->needs('$names')->give(StrategyServiceProvider::PARTS);

        $this->app->tag([WritesTheBriefs::class, TellsWhatIsGrave::class], TakesATurn::class);
        $this->app->tag(OfficeHears::class, HearsOfAChange::class);
        $this->app->tag(FiguresOfTheDays::class, SpeaksInABrief::class);
        $this->app->tag(OfficeTold::class, TellsTheTower::class);
        $this->app->tag(OfficeTold::class, IsFoundBySearch::class);

        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyBrief::class, BriefWork::KIND, 'Follow up on a brief', 'متابعة موجز', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE, severalAtOnce: true,
        )));
    }
}
