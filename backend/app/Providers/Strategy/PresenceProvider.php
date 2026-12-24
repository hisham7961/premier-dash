<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TellsWhatStands;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Presence\Advice\AdviceDesk;
use App\Domain\Strategy\Presence\BrandScore;
use App\Domain\Strategy\Presence\HearsOfPresence;
use App\Domain\Strategy\Presence\PresenceGoesOver;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Domain\Strategy\Presence\Turns\KnocksAtOurSites;
use App\Domain\Strategy\Presence\Turns\LooksForMentionsWeekly;
use App\Domain\Strategy\Presence\Turns\ReadsPresenceDaily;
use App\Domain\Strategy\Presence\Turns\ThinksOfPresenceAgain;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyPresenceAdvice;
use Illuminate\Support\ServiceProvider;

/** The company as strangers meet it: its sites, its channels and what others write beside its name. */
final class PresenceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([TellsTheTower::class, SaysWhatWaits::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class, TellsWhatStands::class] as $surface) {
            $this->app->tag([PresenceTold::class], $surface);
        }

        $this->app->tag([KnocksAtOurSites::class, ReadsPresenceDaily::class, LooksForMentionsWeekly::class, ThinksOfPresenceAgain::class], TakesATurn::class);
        $this->app->tag([HearsOfPresence::class], HearsOfAChange::class);
        $this->app->tag([PresenceGoesOver::class], KeepsRowsOfAParty::class);
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(new ScoreModel(
            BrandScore::MODEL, BrandScore::WEIGHTS, BrandScore::LEAST_COVERAGE, 'strategy_presence.score.parts', 'strategy_presence.score.name',
        )));
        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyPresenceAdvice::class, AdviceDesk::TASK, 'Advice on the digital presence', 'نصيحة للحضور الرقمي', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE,
        )));
    }
}
