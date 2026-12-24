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
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Rivals\HearsOfRivals;
use App\Domain\Strategy\Rivals\PeerFit;
use App\Domain\Strategy\Rivals\ReadsRivalsDaily;
use App\Domain\Strategy\Rivals\ResponseDesk;
use App\Domain\Strategy\Rivals\RivalsGoOver;
use App\Domain\Strategy\Rivals\RivalsTold;
use App\Domain\Strategy\Rivals\ThinksOfRivalsDaily;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalResponse;
use Illuminate\Support\ServiceProvider;

/** Competitors: what they offer and ask, beside ours, and what may follow. */
final class RivalsProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([TellsTheTower::class, SaysWhatWaits::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag([RivalsTold::class], $surface);
        }

        $this->app->tag([ReadsRivalsDaily::class, ThinksOfRivalsDaily::class], TakesATurn::class);
        $this->app->tag([HearsOfRivals::class], HearsOfAChange::class);
        $this->app->tag([RivalsGoOver::class], KeepsRowsOfAParty::class);

        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(new ScoreModel(
            PeerFit::MODEL, ['catalogue' => '35', 'market' => '25', 'customers' => '15', 'channels' => '10', 'price' => '15'], '40', 'strategy_rivals.fit.parts', 'strategy_rivals.fit.name',
        )));

        $this->app->afterResolving(KindsOfWork::class, static function (KindsOfWork $kinds): void {
            $kinds->register(new KindOfWork(StrategyRivalResponse::class, ResponseDesk::TASK, 'Answer to a competitor', 'رد على منافس', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE));
            $kinds->register(new KindOfWork(StrategyRivalOutlook::class, ResponseDesk::WATCH, 'Something to watch', 'أمر للمراقبة', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE));
        });
    }
}
