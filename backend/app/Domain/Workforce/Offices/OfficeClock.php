<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/** Which day it is in an office: that of its company, and in a group that of the company named first. */
final readonly class OfficeClock
{
    public function __construct(private EntityClock $clock) {}

    public function today(WorkforceOffice $office): CarbonImmutable
    {
        // Also in upkeep, where nobody's companies are in reach: all that is said of the company is the day.
        return $this->clock->today(LegalEntity::query()->withoutLegalEntityScope()->findOrFail($office->companyIds()[0]));
    }
}
