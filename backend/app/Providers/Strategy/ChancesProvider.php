<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Chances\ChanceBook;
use App\Domain\Strategy\Chances\ChanceDesk;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\ChancesHear;
use App\Domain\Strategy\Chances\ChancesTold;
use App\Domain\Strategy\Chances\Finders\AmongTheParties;
use App\Domain\Strategy\Chances\Finders\Finder;
use App\Domain\Strategy\Chances\Finders\InOurFigures;
use App\Domain\Strategy\Chances\Finders\WhatThePartsFound;
use App\Domain\Strategy\Chances\Finders\WhereWePlanToBe;
use App\Domain\Strategy\Chances\FindsChances;
use App\Domain\Strategy\Chances\FollowsChances;
use App\Domain\Strategy\Chances\LawOfThePlace;
use App\Domain\Strategy\Chances\LookForChances;
use App\Domain\Strategy\Chances\OpportunitiesGoOver;
use App\Domain\Strategy\Chances\OpportunityOnAPlan;
use App\Domain\Strategy\Chances\StageApproval;
use App\Domain\Strategy\Chances\WeighsChancesAgain;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Jobs\Strategy\WorkOutChancesAgain;
use App\Models\StrategyOpportunity;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

/** The opportunities: who looks for them, what is asked about them and where they are told of. */
final class ChancesProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WhatThePartsFound::class, static fn (Application $app): WhatThePartsFound => new WhatThePartsFound($app->tagged(SpeaksInABrief::class)));
        $this->app->bind(LookForChances::class, static fn (Application $app): LookForChances => new LookForChances(
            [...array_map($app->make(...), [InOurFigures::class, WhereWePlanToBe::class, AmongTheParties::class, WhatThePartsFound::class]), ...$app->tagged(Finder::class)], $app->make(ChanceBook::class), $app->make(ChanceScore::class),
        ));
        $this->app->bind(ChanceScore::class, static fn (Application $app): ChanceScore => new ChanceScore(
            $app->make(ScoreDesk::class), $app->make(LawOfThePlace::class), $app->make(EvidenceDesk::class), static fn (int $company) => WorkOutChancesAgain::dispatch($company, Auth::id()),
        ));
        $this->app->bind(ChancesHear::class, static fn (): ChancesHear => new ChancesHear(static fn (int $company) => WorkOutChancesAgain::dispatch($company)));

        $this->app->tag([FindsChances::class, FollowsChances::class, WeighsChancesAgain::class], TakesATurn::class);
        $this->app->tag(ChancesHear::class, HearsOfAChange::class);
        $this->app->tag(OpportunitiesGoOver::class, KeepsRowsOfAParty::class);
        $this->app->tag(OpportunityOnAPlan::class, HangsOnAPlan::class);

        foreach ([SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag(ChancesTold::class, $surface);
        }

        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(ChanceScore::model()));
        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(ApprovalOperation::STRATEGY_OPPORTUNITY_ADVANCE, StageApproval::class));
        // What is done outside is finished with something that shows it.
        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyOpportunity::class, ChanceDesk::TASK, 'Step of an opportunity', 'خطوة في فرصة', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE, severalAtOnce: true, closesOnEvidence: true,
        )));
    }
}
