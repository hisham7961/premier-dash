<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Models\Approval;
use App\Models\User;

/**
 * A rule whose requests can be about something that is not open to everybody who may read requests of its kind.
 * To the others such a request says only that it waits, and none of them answers it.
 */
interface ToldOnlyToSome
{
    public function isKeptFrom(Approval $request, User $reader): bool;
}
