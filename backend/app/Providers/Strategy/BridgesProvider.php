<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Work\KindsOfWork;
use Illuminate\Support\ServiceProvider;

/** Joins the center to the law, the books and the task board, none of which it knows. */
final class BridgesProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(KindsOfWork::class);
        $this->app->bind(BooksOfACompany::class, BooksBehindACompany::class);
        $this->app->bind(StateOfTheBooks::class, BooksAsTheyStand::class);
        $this->app->bind(OwnBooksFigures::class, FiguresOfOwnBooks::class);
        // One for the request: a page that names four countries asks what taxes are owed once.
        $this->app->scoped(ReadsTheLaw::class, LawForTheCenter::class);
        $this->app->bind(StrategyTasks::class, WorkOfTheCenter::class);
        $this->app->tag([WorkOfTheCenter::class], SaysWhatWaits::class);

        // Not before the board is asked for anything: by then every piece has said which work it has.
        $this->app->afterResolving(TaskSubjects::class, function (TaskSubjects $board): void {
            WorkOfTheCenter::tellTheBoard($board, $this->app->make(KindsOfWork::class));
        });
    }
}
