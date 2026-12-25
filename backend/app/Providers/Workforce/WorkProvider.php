<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Work\OrderRunner;
use App\Domain\Workforce\Work\Repeats;
use App\Domain\Workforce\Work\Results;
use Illuminate\Support\ServiceProvider;

/** How a piece of work is carried out, and what comes out of it. */
final class WorkProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Runner::class, OrderRunner::class);
        $this->app->bind(Deliverables::class, Results::class);
        // The piece that keeps the rhythm of an office comes after this one and puts its own in this place.
        $this->app->bind(Recovery::class, Repeats::class);
    }
}
