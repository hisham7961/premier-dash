<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Workforce\Academy\Place\LaysOutTheCenter;
use App\Domain\Workforce\Knowledge\Source;
use App\Providers\Enterprise\Crew\ConnectedOfInvention;
use App\Providers\Enterprise\Crew\ViewsForEmployees;
use Illuminate\Support\ServiceProvider;

/** What the employees of the workforce are given of the connectivity center beside their tools. */
final class CrewProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LaysOutTheCenter::class, ConnectedOfInvention::class);
        $this->app->tag(ViewsForEmployees::class, Source::class);
    }
}
