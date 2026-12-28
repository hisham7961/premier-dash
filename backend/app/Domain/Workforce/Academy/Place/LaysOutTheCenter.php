<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/** What the connected systems of the two invented companies would have told, laid out by whoever knows how such a system tells it. */
interface LaysOutTheCenter
{
    /** The connectivity center is turned on for a company of the place, and for nobody else. */
    public function open(LegalEntity $company, User $by): void;

    /** A month of the one company, and something the other would be ashamed of. */
    public function tell(LegalEntity $company, LegalEntity $neighbour, CarbonImmutable $today): void;
}
