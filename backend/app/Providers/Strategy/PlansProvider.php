<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Planning\HearsOfPlans;
use App\Domain\Strategy\Planning\PlanApproval;
use App\Domain\Strategy\Planning\PlanProgress;
use App\Domain\Strategy\Planning\PlansTold;
use App\Domain\Strategy\Planning\ReadsPlansDaily;
use App\Domain\Strategy\Planning\ReviewsPlansWeekly;
use App\Domain\Strategy\Planning\StrategicHealth;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\StrategyPlan;
use Illuminate\Support\ServiceProvider;

/** What the plans of a company give to the rest of the center. */
final class PlansProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([TellsTheTower::class, SaysWhatWaits::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag([PlansTold::class], $surface);
        }

        $this->app->tag([ReadsPlansDaily::class, ReviewsPlansWeekly::class], TakesATurn::class);
        $this->app->tag([HearsOfPlans::class], HearsOfAChange::class);
        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(ApprovalOperation::STRATEGY_PLAN_APPROVE, PlanApproval::class));
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(new ScoreModel(
            StrategicHealth::MODEL, StrategicHealth::WEIGHTS, StrategicHealth::LEAST_COVERAGE, 'strategy_plans.health.parts', 'strategy_plans.health.name',
        )));
        $this->app->afterResolving(KindsOfWork::class, static fn (KindsOfWork $kinds) => $kinds->register(new KindOfWork(
            StrategyPlan::class, PlanProgress::TASK, 'Work of a strategic plan', 'عمل من خطة استراتيجية', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE, severalAtOnce: true,
        )));
    }
}
