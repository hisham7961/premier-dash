<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Discovery\GoesOnLooking;
use App\Domain\Strategy\Discovery\LooksByItself;
use App\Domain\Strategy\Discovery\MatchesFindsAgain;
use App\Domain\Strategy\Discovery\Relevance;
use App\Domain\Strategy\Parties\FollowsWhoWasLeft;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Ports\KnowsWhoIsNamed;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Watching\FollowsAParty;
use App\Domain\Strategy\Watching\HearsForTheResearch;
use App\Domain\Strategy\Watching\LookInTheCenter;
use App\Domain\Strategy\Watching\WatchesByItself;
use App\Jobs\Strategy\MatchFindsAgain;
use Illuminate\Support\ServiceProvider;

/** What a company goes looking for outside, what it found, and what it follows from then on. */
final class LookProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(Relevance::model()));
        $this->app->bind(KnowsWhoIsNamed::class, NamesOnRecord::class);
        $this->app->bind(HearsForTheResearch::class, static fn (): HearsForTheResearch => new HearsForTheResearch(
            static fn (int $company) => MatchFindsAgain::dispatch($company),
        ));
        $this->app->tag([GoesOnLooking::class, LooksByItself::class, WatchesByItself::class, FollowsWhoWasLeft::class, MatchesFindsAgain::class], TakesATurn::class);
        $this->app->tag([HearsForTheResearch::class], HearsOfAChange::class);
        $this->app->tag([FollowsAParty::class], KeepsRowsOfAParty::class);
        $this->app->tag([LookInTheCenter::class], [TellsTheTower::class, SaysWhatWaits::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class]);
    }
}
