<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Contracts\TellsOfEmployees;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Workforce\Contracts\Recovery;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Contracts\Triggers as HearsAndWakes;
use App\Domain\Workforce\Recovery\AfterAFailure;
use App\Domain\Workforce\Rhythm\HearsForTheWorkforce;
use App\Domain\Workforce\Rhythm\ProposesASchedule;
use App\Domain\Workforce\Rhythm\RecordedAnew;
use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Tower\ProjectsInTheTower;
use App\Domain\Workforce\Tower\QualityInTheTower;
use App\Domain\Workforce\Tower\TellsTheTower;
use App\Domain\Workforce\Tower\Tower;
use App\Domain\Workforce\Tower\WorkForTheCenter;
use Illuminate\Support\ServiceProvider;

/** What comes again, what is heard, what is done when something fails, and what is seen of all of it. */
final class OpsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Schedules::class, ScheduleBook::class);
        $this->app->bind(HearsAndWakes::class, Triggers::class);
        $this->app->bind(Recovery::class, AfterAFailure::class);
        $this->app->tag([ProposesASchedule::class], AnswersASkill::class);
        $this->app->tag([HearsForTheWorkforce::class], HearsOfAChange::class);
        $this->app->tag([ProjectsInTheTower::class, QualityInTheTower::class], TellsTheTower::class);
        $this->app->tag(WorkForTheCenter::class, RaisesAlerts::TAG);
        $this->app->tag(WorkForTheCenter::class, TellsOfEmployees::class);
        $this->app->when(Tower::class)->needs('$others')->giveTagged(TellsTheTower::class);
    }

    public function boot(): void
    {
        RecordedAnew::watch();
    }
}
