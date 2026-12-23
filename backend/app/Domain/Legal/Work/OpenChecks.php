<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\User;

/**
 * Which checks of the books one person may read what they found.
 *
 * Asked here because the work a finding gives is on the board of this centre, and answered by
 * `App\Providers\Audit\ChecksOpenToAReader`, because the checks belong to a module this one may not import.
 */
interface OpenChecks
{
    /** @return list<string> their keys */
    public function openTo(User $reader): array;
}
