<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Models\SanctionsPotentialMatch;

/**
 * What follows inside this business the moment somebody confirms that a party is on a sanctions list.
 *
 * It is answered outside this code, which reaches nobody by itself. Nobody outside the business hears
 * of it either way, and nothing is stopped.
 */
interface SanctionsNews
{
    public function confirmed(SanctionsPotentialMatch $match): void;
}
