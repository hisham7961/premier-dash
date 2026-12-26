<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Hooks\NewsOfASource;
use App\Domain\Connect\Hooks\SinceWhen;
use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Domain\Fabric\Contracts\SaysWhetherToWake;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Domain\Fabric\Events\FromFacts;
use App\Domain\Fabric\Events\Hearers;
use App\Domain\Fabric\Events\Hears;
use App\Domain\Fabric\Events\Thread;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Providers\Enterprise\Hub\StandsInTheBrief;
use App\Providers\Enterprise\Hub\TellsTheGuardians;
use App\Providers\Enterprise\Hub\WakesEmployees;
use App\Providers\Enterprise\Hub\WakesWhatMay;
use Illuminate\Support\ServiceProvider;

/** What happened, told once to each who hears, and the door for messages of providers. */
final class HubProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TellsWhatHappened::class, FromFacts::class);
        $this->app->bind(SaysWhetherToWake::class, WakesWhatMay::class);
        $this->app->bind(SaysSinceWhenItIsRead::class, SinceWhen::class);
        $this->app->scoped(Thread::class);
        $this->app->tag([NewsOfASource::class], HearsOfASource::TAG);
        $this->app->tag([TellsTheGuardians::class, WakesEmployees::class], Hears::TAG);
        $this->app->when(Hearers::class)->needs('$tagged')->giveTagged(Hears::TAG);
        $this->app->tag([StandsInTheBrief::class], SpeaksInABrief::class);
    }
}
