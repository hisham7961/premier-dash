<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Office\Stands;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforcePerson;

/**
 * The one table from records to a state and a posture, for the office, the lists and the phone alike. Answered by
 * `office`; until then every state is unknown.
 */
interface StateMapping
{
    public function ofAnEmployee(WorkforceDeployment $deployment, User $reader): Stands;

    /** Only what they set themselves, or what they are doing on the board now. */
    public function ofAPerson(WorkforcePerson $person, User $reader): Stands;
}
