<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Office\Projection;
use App\Domain\Workforce\Office\StateMapping;
use Illuminate\Support\ServiceProvider;

/** How everybody in an office stands, out of the records, and the office as somebody may see it. */
final class OfficeProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\StateMapping::class, StateMapping::class);
        $this->app->bind(Contracts\Projection::class, Projection::class);
    }
}
