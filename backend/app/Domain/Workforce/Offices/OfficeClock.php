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
        return $this->clock->today(LegalEntity::query()->findOrFail($office->companyIds()[0]));
    }
}
