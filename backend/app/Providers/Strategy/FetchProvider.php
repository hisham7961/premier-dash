<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\Observations;
use App\Domain\Research\PageReader;
use App\Domain\Research\Reading\KeptObservations;
use App\Domain\Research\Reading\PageKeeper;
use App\Domain\Research\Reading\WebPageReader;
use App\Domain\Research\RendersPages;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Rules\OwnSystems;
use App\Domain\Research\Rules\Pace;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Way\Door;
use App\Providers\Research\DoorsOfThisBusiness;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** What reading the public web is made of, and what it asks of the rest of the platform. */
final class FetchProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OwnSystems::class, DoorsOfThisBusiness::class);
        $this->app->bind(Observations::class, KeptObservations::class);
        $this->app->bind(PageReader::class, static fn (Application $app): PageReader => new WebPageReader(
            $app->make(KillSwitch::class), $app->make(HostRules::class), $app->make(RobotsDesk::class), $app->make(Pace::class),
            $app->make(Door::class), $app->make(Extractor::class), $app->make(PageKeeper::class),
            // A page that needs a script is told as such where no browser is bound.
            $app->bound(RendersPages::class) ? $app->make(RendersPages::class) : null,
        ));
    }
}
