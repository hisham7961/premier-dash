<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Officer\MandateDesk;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\OfficerTells;
use App\Domain\Strategy\Officer\RemindsOfWhatWaits;
use App\Domain\Strategy\Ports\StrategyTasks;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The strategy officer: its mandate, its day and what it says of itself. */
final class CsoProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RemindsOfWhatWaits::class, static fn (Application $app): RemindsOfWhatWaits => new RemindsOfWhatWaits(
            $app->tagged(SaysWhatWaits::class), $app->make(Mandates::class), $app->make(EntityClock::class), $app->make(InTurn::class), $app->make(NotificationDispatcher::class),
        ));
        $this->app->tag(RemindsOfWhatWaits::class, TakesATurn::class);

        foreach ([SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class] as $surface) {
            $this->app->tag(OfficerTells::class, $surface);
        }

        $this->app->extend(StrategyTasks::class, static fn (StrategyTasks $tasks, Application $app): TasksWithinTheMandate => $app->make(TasksWithinTheMandate::class, ['tasks' => $tasks]));
        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(ApprovalOperation::STRATEGY_OFFICER_MANDATE, MandateDesk::class));
    }
}
