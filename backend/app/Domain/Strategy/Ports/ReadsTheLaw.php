<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\LegalEntity;

/** What the compliance center holds. The center of strategy has no rule and no rate of its own. */
interface ReadsTheLaw
{
    /** @param  string  $country  two letters */
    public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding;

    /** On dealings of two companies that belong together: agreements, limits, and what waits for somebody. */
    public function between(LegalEntity $one, LegalEntity $other): LegalStanding;
}
