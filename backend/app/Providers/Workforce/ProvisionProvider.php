<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Office\Seats;
use Illuminate\Support\ServiceProvider;

/** Everybody in an office has a desk, in a house that follows who works there. */
final class ProvisionProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\Seats::class, Seats::class);
    }
}
