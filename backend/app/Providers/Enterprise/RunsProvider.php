<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Runs\Coverage;
use App\Domain\Connect\Runs\Ending;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Providers\Enterprise\Runs\StopsOfReading;
use App\Providers\Enterprise\Runs\TellsWhoMayRenew;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Reading as work: by rhythm, by hand, halted and gone on with, and how far it came. */
final class RunsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TellsHowFarASourceGoes::class, Coverage::class);
        $this->app->tag([TellsWhoMayRenew::class], HearsOfASource::TAG);
        $this->app->when(Ending::class)->needs('$hearers')->giveTagged(HearsOfASource::TAG);
        // Whoever stops all reading of a company stops its work here, beside the stop of the workforce.
        $this->app->extend(SaysWhatIsStopped::class, static fn (SaysWhatIsStopped $others, Application $app): SaysWhatIsStopped => new StopsOfReading($others, $app->make(Stops::class)));
    }
}
