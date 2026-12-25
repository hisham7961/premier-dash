<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Ai\Tools\Definitions\StrategyChangesTool;
use App\Domain\Ai\Tools\Definitions\StrategyFindTool;
use App\Domain\Ai\Tools\Definitions\StrategyOverviewTool;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Officer\MandateDesk;
use App\Domain\Strategy\Officer\OfficerTells;
use App\Domain\Strategy\Officer\RemindsOfWhatWaits;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\StrategyTasks;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The strategy officer: its mandate, its day and what it says of itself. */
final class CsoProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(RemindsOfWhatWaits::class, TakesATurn::class);

        foreach ([SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class] as $surface) {
            $this->app->tag(OfficerTells::class, $surface);
        }

        $this->app->extend(StrategyTasks::class, static fn (StrategyTasks $tasks, Application $app): TasksWithinTheMandate => $app->make(TasksWithinTheMandate::class, ['tasks' => $tasks]));

        $this->app->bind(PutsIntoWords::class, WordsFromAModel::class);

        // The assistant reads what every piece already tells the center, so a piece that comes later is read as well.
        foreach ([StrategyOverviewTool::class => TellsTheTower::class, StrategyChangesTool::class => SpeaksInABrief::class, StrategyFindTool::class => IsFoundBySearch::class] as $tool => $surface) {
            $this->app->when($tool)->needs('$parts')->give(static fn (Application $app): iterable => $app->tagged($surface));
        }

        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(ApprovalOperation::STRATEGY_OFFICER_MANDATE, MandateDesk::class));
    }
}
