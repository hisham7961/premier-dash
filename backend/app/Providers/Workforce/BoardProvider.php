<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Legal\Work\EmployeesOnTheBoard;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Orders\BoardOfEmployees;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Search\FindsOrders;
use App\Domain\Workforce\Search\FindsWhoWorksHere;
use App\Models\WorkforceOrder;
use Illuminate\Support\ServiceProvider;

/** Orders on the one board of tasks, and the search over an office. */
final class BoardProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmployeesOnTheBoard::class, BoardOfEmployees::class);
        $this->app->afterResolving(TaskSubjects::class, static fn (TaskSubjects $subjects) => $subjects->register(WorkforceOrder::class, OrderWork::class, OrderWork::kind()));
        // Any other piece tags its own.
        $this->app->tag([FindsWhoWorksHere::class, FindsOrders::class], Searched::class);
    }
}
