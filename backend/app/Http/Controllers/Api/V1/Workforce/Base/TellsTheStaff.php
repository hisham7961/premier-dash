<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforcePerson;
use Illuminate\Http\JsonResponse;

/** How the desks of the staff are refused: not permitted is 403, somebody was quicker is 409, everything else 422. */
trait TellsTheStaff
{
    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, StaffAnswer::WORDS, match (true) {
            in_array('not_permitted', $problems, true) => 403,
            in_array('changed_meanwhile', $problems, true) => 409,
            default => 422,
        });
    }

    /**
     * The record as its reader saw it. What was changed since is refused by the desk.
     *
     * @template T of WorkforceDeployment|WorkforceDepartment|WorkforcePerson
     *
     * @param  T  $record
     * @return T
     */
    private function asSeen(WorkforceDeployment|WorkforceDepartment|WorkforcePerson $record, int $lockVersion): WorkforceDeployment|WorkforceDepartment|WorkforcePerson
    {
        return $record->setAttribute('lock_version', $lockVersion);
    }
}
