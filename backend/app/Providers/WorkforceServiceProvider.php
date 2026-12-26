<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\OfficeDoors;
use App\Domain\Legal\Work\EmployeesOnTheBoard;
use App\Domain\Legal\Work\NoEmployees;
use App\Domain\Notifications\CentersThatAreOff;
use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Missing;
use App\Domain\Workforce\Offices\DoorsOfOffices;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use Illuminate\Support\ServiceProvider;

/**
 * The workforce center, put together from its parts.
 *
 * Each part has a provider `App\Providers\Workforce\<Part>Provider`, which binds what the part answers for real.
 * What nobody answers has an honest empty answer here.
 */
final class WorkforceServiceProvider extends ServiceProvider
{
    /** Every part, in the order they are asked in. One that is not there yet is passed over. */
    public const PARTS = [
        'Base', 'Board', 'Gov', 'Cost', 'Skills', 'Studio', 'Work', 'Chief', 'Memory', 'Academy', 'Quality', 'Perf', 'Talk', 'Ops', 'People', 'Provision', 'Arrange', 'Office', 'Tower',
    ];

    /** What answers a contract that no part answers. */
    public const UNTIL_THEN = [
        Contracts\SkillCatalogue::class => Missing\NoSkills::class,
        Contracts\SkillDesk::class => Missing\NoSkills::class,
        Contracts\Pulse::class => Missing\NoPulse::class,
        Contracts\Capabilities::class => Missing\NobodyDecides::class,
        Contracts\Holds::class => Missing\NobodyDecides::class,
        Contracts\Grants::class => Missing\NobodyDecides::class,
        Contracts\Purses::class => Missing\NoMoney::class,
        Contracts\Purse::class => Missing\EmptyPurse::class,
        Contracts\PursesOfRuns::class => Missing\NoMoney::class,
        Contracts\PurseOfARun::class => Missing\EmptyPurse::class,
        Contracts\SaysWhatIsLeft::class => Missing\NoMoney::class,
        Contracts\Ledger::class => Missing\NoMoney::class,
        Contracts\Runner::class => Missing\NoWork::class,
        Contracts\Planner::class => Missing\NoWork::class,
        Contracts\Playbooks::class => Missing\NoWork::class,
        Contracts\Projects::class => Missing\NoProjects::class,
        Contracts\Deliverables::class => Missing\NoWork::class,
        Contracts\Gates::class => Missing\NoGates::class,
        Contracts\ReviewDesk::class => Missing\NoGates::class,
        Contracts\Trials::class => Missing\NoAcademy::class,
        Contracts\Feedback::class => Missing\NoAcademy::class,
        Contracts\Recall::class => Missing\NoMemory::class,
        Contracts\Keeper::class => Missing\NoMemory::class,
        Contracts\Schedules::class => Missing\NoRhythm::class,
        Contracts\Triggers::class => Missing\NoRhythm::class,
        Contracts\Recovery::class => Missing\NoRhythm::class,
        Contracts\Projection::class => Missing\NothingDrawn::class,
        Contracts\StateMapping::class => Missing\NothingDrawn::class,
        Contracts\Seats::class => Missing\NothingDrawn::class,
    ];

    public function register(): void
    {
        $this->app->scoped(OfficeContext::class);
        $this->app->bind(OfficeDoors::class, DoorsOfOffices::class);
        $this->app->bind(CentersThatAreOff::class, WorkforceSwitch::class);

        foreach (self::PARTS as $part) {
            $provider = __NAMESPACE__.'\\Workforce\\'.$part.'Provider';

            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }

        // The board of tasks belongs to an older center and asks for employees by a contract of its own.
        $this->app->bindIf(EmployeesOnTheBoard::class, NoEmployees::class);

        foreach (self::UNTIL_THEN as $contract => $answer) {
            $this->app->bindIf($contract, $answer);
        }
    }
}
