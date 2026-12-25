<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/** Which day it is in an office: that of its company, and in a group that of the company named first. */
final readonly class OfficeClock
{
    public function __construct(private EntityClock $clock, private LegalEntityContext $entities) {}

    public function today(WorkforceOffice $office): CarbonImmutable
    {
        $legalEntityId = $office->companyIds()[0];

        // Also in upkeep, where nobody's companies are in reach: all that is said of the company is the day.
        return $this->entities->runOnly($legalEntityId, fn (): CarbonImmutable => $this->clock->today(LegalEntity::query()->findOrFail($legalEntityId)));
    }
}
