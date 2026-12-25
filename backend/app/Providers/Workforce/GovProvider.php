<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Governance\GrantsInForce;
use App\Domain\Workforce\Governance\HoldsInForce;
use App\Domain\Workforce\Governance\Resolver;
use Illuminate\Support\ServiceProvider;

/** What an employee may do, what was stopped, what was lent, and who says yes. */
final class GovProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\Capabilities::class, Resolver::class);
        $this->app->bind(Contracts\Holds::class, HoldsInForce::class);
        $this->app->bind(Contracts\Grants::class, GrantsInForce::class);
    }
}
