<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Throwable;

/** Carries projects on when their work moved, takes up what was decided elsewhere, and asks on its day what became of them. */
final readonly class FollowsUp
{
    public function __construct(private CarriesOut $work, private LaysBefore $before, private ProjectDesk $desk, private Book $book, private ProjectNotices $notices, private OfficeContext $offices, private OfficeClock $clock, private WorkforceSwitch $switch) {}

    /** One project, after something happened to its work. */
    public function follow(int $project): void
    {
        $this->offices->upkeep(function () use ($project): void {
            $one = WorkforceProject::query()->find($project);
            // What a person has not said yes to yet, and what is over, has nothing to follow.
            $one === null || $this->book->turn($one, null, function (WorkforceOffice $office) use ($one): array {
                // Off, nobody could be asked in the name of whoever wanted it. It is looked at once the office is on.
                $this->switch->isOnFor($office) && $this->work->follow($one, $office);

                return [];
            });
        });
    }

    /** All that is under way or waits, one after the other, so that nothing stands still because a word got lost. @return int how many were looked at */
    public function look(): int
    {
        return $this->offices->upkeep(function (): int {
            $seen = 0;

            foreach (WorkforceProject::query()->whereIn('state', [...WorkforceProject::UNDER_WAY, WorkforceProject::TO_DECIDE])->orWhere(static fn ($due) => $due->where('state', WorkforceProject::COMPLETED)->whereNull('outcome')->whereNotNull('look_on'))->orderBy('id')->lazyById(100) as $one) {
                $seen++;

                try {
                    $this->lookAt($one);
                } catch (Throwable $broken) {
                    // One that breaks keeps none of the others waiting.
                    report($broken);
                }
            }

            return $seen;
        });
    }

    private function lookAt(WorkforceProject $one): void
    {
        $office = WorkforceOffice::query()->findOrFail($one->office_id);

        if (! $this->switch->isOnFor($office)) {
            return;
        }

        if (in_array($one->state, WorkforceProject::UNDER_WAY, true)) {
            $this->follow((int) $one->id);
        } elseif ($one->state === WorkforceProject::TO_DECIDE) {
            $said = $this->before->whatTheBoardSaid($one);
            $said === null ? $this->book->turn($one, null, function (WorkforceOffice $office) use ($one): array {
                $this->before->again($one, $office);
                $this->before->closedThere($one, $office);

                return [];
            }) : $this->desk->decidedElsewhere($one, (int) $one->result_id, $said, null, null);
        } elseif ($one->look_on->toDateString() <= $this->clock->today($office)->toDateString()) {
            $this->notices->look($one, $office);
        }
    }
}
