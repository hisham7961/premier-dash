<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\WorksToday;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;
use Throwable;

/**
 * An employee whose last day is over, for whom nobody answers any more, or whose one person is gone, does nothing from that moment on. Here
 * its state comes to say so as well, with the reason, and whoever appoints decides what becomes of it.
 */
final class SuspendWhoMayNotWork extends Command
{
    protected $signature = 'premier:workforce-staff';

    protected $description = 'Suspend every employee whose last day is over or for whom nobody answers any more';

    public function handle(OfficeContext $offices, WorkforceSwitch $switch, StaffDesk $desk, WorksToday $today, TrialDesk $trials): int
    {
        $suspended = 0;
        // A trial whose worker died is told as not run, so that nobody waits for it.
        $switch->isOn() && $trials->letGo();

        foreach (! $switch->isOn() ? [] : $offices->upkeep(static fn () => WorkforceOffice::query()->with('members')->orderBy('id')->get()) as $office) {
            // What is wrong with one office keeps no other from its turn. One that rests keeps its staff as it is.
            try {
                $suspended += ! $switch->worksFor($office) ? 0 : $offices->upkeep(static function () use ($office, $desk, $today): int {
                    $done = 0;

                    foreach (WorkforceDeployment::query()->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->with(['responsible', 'employee.assistantOf'])->lazyById(100) as $one) {
                        $why = array_values(array_intersect($today->whyNot($one, $office), WorksToday::OVER))[0] ?? null;
                        $done += $why !== null && $desk->move($one, WorkforceDeployment::SUSPENDED, null, $why) === [] ? 1 : 0;
                    }

                    return $done;
                }, $office);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($suspended.' employees suspended.');

        return self::SUCCESS;
    }
}
