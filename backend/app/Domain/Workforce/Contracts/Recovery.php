<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Rhythm\Remedy;
use App\Models\WorkforceOrder;

/**
 * What is done about work that failed or was left lying, within its attempts. Answered by `ops`; until then nothing
 * is tried again by itself.
 */
interface Recovery
{
    /** Null where there is nothing to be done by itself. */
    public function for(WorkforceOrder $order, string $why): ?Remedy;
}
