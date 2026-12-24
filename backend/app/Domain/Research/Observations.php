<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\ResearchPageVersion;

interface Observations
{
    /**
     * @return list<Observation>
     */
    public function of(ResearchPageVersion $version): array;
}
