<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;

/**
 * Who does what with a project. Whoever asked for it or answers for it changes it and calls it off; a yes, a no and a
 * decision are for whoever may have plans begun. Whoever may do that does the rest as well.
 */
final class ProjectRights
{
    private const DECIDING = ['accept', 'refuse', 'decide'];

    /** Whether an act is theirs at all, however the project stands. */
    public static function isTheirs(WorkforceProject $project, User $reader, WorkforceOffice $office, string $act): bool
    {
        return self::whether($project, $reader, $act, array_flip(OfficesInReach::heldAt($reader, (int) $office->id)));
    }

    /** @return list<string> what this reader may do with it as it stands */
    public static function of(WorkforceProject $project, ?WorkforcePlan $last, User $reader, WorkforceOffice $office): array
    {
        $held = array_flip(OfficesInReach::heldAt($reader, (int) $office->id));
        $waits = $last?->state === WorkforcePlan::PROPOSED;
        $now = array_keys(array_filter([
            'change' => $project->isOpen(),
            'accept' => $waits,
            'ask_for_yes' => $waits && ! isset($held[Permissions::WORKFORCE_PLAN]),
            'refuse' => $waits,
            'without' => in_array($project->state, WorkforceProject::UNDER_WAY, true),
            'decide' => $project->state === WorkforceProject::TO_DECIDE && LaysBefore::liesWith($project) === null && LaysBefore::mayBeDecidedBy($project, $reader, $office),
            'outcome' => $project->state === WorkforceProject::COMPLETED,
            'cancel' => $project->isOpen(),
        ]));

        return array_values(array_filter($now, static fn (string $act): bool => self::whether($project, $reader, $act, $held)));
    }

    /** @param  array<string, int>  $held */
    private static function whether(WorkforceProject $project, User $reader, string $act, array $held): bool
    {
        $decides = isset($held[Permissions::WORKFORCE_PLAN]);

        return in_array($act, self::DECIDING, true) ? $decides
            : isset($held[Permissions::WORKFORCE_ASSIGN]) && ($decides || in_array((int) $reader->id, [$project->asked_by, $project->responsible_user_id], true));
    }
}
