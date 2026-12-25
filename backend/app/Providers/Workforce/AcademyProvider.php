<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Contracts\Trials;
use Illuminate\Support\ServiceProvider;

/** How an employee is taught, tried and told, and what is learned from what came of its work. */
final class AcademyProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Trials::class, TrialDesk::class);
    }
}
