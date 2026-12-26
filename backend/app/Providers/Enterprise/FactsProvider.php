<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Domain\Fabric\Intake\Intake;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Fabric\Keep\Forget;
use App\Domain\Fabric\Keep\Retention;
use App\Domain\Fabric\Missing\NobodyHears;
use App\Providers\Enterprise\Facts\ClosedPeriodsHold;
use Illuminate\Support\ServiceProvider;

/** What the sources said: taking it in, keeping it, forgetting it. */
final class FactsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TakesFactsIn::class, Intake::class);
        $this->app->scoped(Persons::class);
        // The pieces that hear of a change and of a contradiction bind their own, before this or after it.
        $this->app->bindIf(TellsWhatHappened::class, NobodyHears::class);
        $this->app->bindIf(NotesAConflict::class, NobodyHears::class);
        $this->app->tag([ClosedPeriodsHold::class], 'fabric.holds');
        $this->app->when(Retention::class)->needs('$others')->giveTagged('fabric.keeps');
        $this->app->when(Retention::class)->needs('$holders')->giveTagged('fabric.holds');
        $this->app->when(Forget::class)->needs('$others')->giveTagged('fabric.forgets');
    }
}
