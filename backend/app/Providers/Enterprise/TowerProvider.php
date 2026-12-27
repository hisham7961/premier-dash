<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Alerts;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\FoundCases;
use App\Domain\Enterprise\Tower\FoundImprovements;
use App\Domain\Enterprise\Tower\HealthKeptDaily;
use App\Domain\Enterprise\Tower\Priority;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Enterprise\Tower\Raised\OfTheLaw;
use App\Domain\Enterprise\Tower\Raised\OfTheMoney;
use App\Domain\Enterprise\Tower\Raised\OfTheNotices;
use App\Domain\Enterprise\Tower\Raised\OfTheSources;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Enterprise\Tower\TheTowerTold;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Tower\Views\AlertsView;
use App\Domain\Enterprise\Tower\Views\AreasView;
use App\Domain\Enterprise\Tower\Views\ChancesView;
use App\Domain\Enterprise\Tower\Views\CompaniesView;
use App\Domain\Enterprise\Tower\Views\DecisionsView;
use App\Domain\Enterprise\Tower\Views\HealthView;
use App\Domain\Enterprise\Tower\Views\ReportView;
use App\Domain\Enterprise\Tower\Views\RisksView;
use App\Domain\Enterprise\Tower\Views\TargetsView;
use App\Domain\Enterprise\Tower\Views\TodayView;
use App\Domain\Enterprise\Tower\Waits;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\AddsToABrief;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Scoring\ScoreModels;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The first page of the center and what stands behind it. It asks every other piece and is asked by the pages that were there before. */
final class TowerProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TodayView::class, AreasView::class, AlertsView::class, HealthView::class, TargetsView::class, RisksView::class, ChancesView::class, DecisionsView::class, CompaniesView::class, ReportView::class], Areas::VIEWS);
        // Whoever finds something tells it here by this tag: a new engine needs no word in the tower itself but its name.
        $this->app->tag([OfTheGuardians::class, OfTheLaw::class, OfTheMoney::class, OfTheSources::class, OfTheNotices::class], RaisesAlerts::TAG);
        $this->app->when(Alerts::class)->needs('$engines')->giveTagged(RaisesAlerts::TAG);
        $this->app->tag(TowerMoved::class, SaysWhatMoved::TAG);
        $this->app->tag([FoundImprovements::class, FoundCases::class], CanBeFound::TAG);
        $this->app->tag(HealthKeptDaily::class, TakesATurn::class);
        $this->app->tag(RequestsOfTheCenter::class, SaysWhatWaits::class);
        // The queue of decisions is the inbox with those parts alone that ask for one: requests and the board. What else
        // may be looked at there is no decision, and is read there.
        $this->app->when(Waits::class)->needs(Inbox::class)->give(static fn (Application $app): Inbox => $app->makeWith(Inbox::class, [
            'parts' => [$app->make(RequestsWaiting::class), $app->make(BoardTold::class), $app->make(RequestsOfTheCenter::class)],
        ]));

        foreach ([TellsTheTower::class, IsFoundBySearch::class, AddsToABrief::class] as $surface) {
            $this->app->tag(TheTowerTold::class, $surface);
        }

        $this->app->afterResolving(ScoreModels::class, static function (ScoreModels $models): void {
            $models->register(Priority::model());
            EnterpriseHealth::declare($models);
        });
    }
}
