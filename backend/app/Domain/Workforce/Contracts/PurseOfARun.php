<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use Carbon\CarbonImmutable;

/** A purse that says why it did not allow the last thing it was asked for, and when to ask again. */
interface PurseOfARun extends Purse
{
    /** A key of `workforce_cost.why`, or null where the last thing was allowed. */
    public function why(): ?string;

    /** When the limit that refused begins anew, or null where only a person can change it. */
    public function again(): ?CarbonImmutable;
}
