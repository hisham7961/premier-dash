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
use App\Domain\Strategy\Markets\EntryDesk;
use App\Domain\Strategy\Markets\HearsOfMarkets;
use App\Domain\Strategy\Markets\MarketComparison;
use App\Domain\Strategy\Markets\MarketsTold;
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Markets\PartnersGoOver;
use App\Domain\Strategy\Markets\ReadsOfficialNumbers;
use App\Domain\Strategy\Markets\ThinksOfMarketsDaily;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyMarketEntry;
use Illuminate\Support\ServiceProvider;

/** Markets: which there are, what is known of them, what is missing there, and what going in would take. */
final class MarketsProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([TellsTheTower::class, SaysWhatWaits::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag([MarketsTold::class], $surface);
        }

        $this->app->tag([ThinksOfMarketsDaily::class, ReadsOfficialNumbers::class], TakesATurn::class);
        $this->app->tag(MarketsTold::class, TellsWhatStands::class);
        $this->app->tag([HearsOfMarkets::class], HearsOfAChange::class);
        $this->app->tag([PartnersGoOver::class], KeepsRowsOfAParty::class);

        $this->app->afterResolving(ScoreModels::class, static function (ScoreModels $models): void {
            $models->register(new ScoreModel(MarketComparison::MODEL, MarketComparison::WEIGHTS, MarketComparison::LEAST_COVERAGE, 'strategy_markets.comparison.parts', 'strategy_markets.comparison.name'));
            $models->register(new ScoreModel(PartnerDesk::MODEL, PartnerDesk::WEIGHTS, PartnerDesk::LEAST_COVERAGE, 'strategy_markets.partner_fit.parts', 'strategy_markets.partner_fit.name'));
        });

        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyMarketEntry::class, EntryDesk::TASK, 'What a new market still asks for', 'ما يحتاجه دخول سوق جديد', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE, severalAtOnce: true,
        )));
    }
}
