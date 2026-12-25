<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\EntityClock;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/**
 * Which day it is in an office: that of its company, and in a group that of the company named first. It is asked by
 * jobs and sweeps as well, before any company is in scope, and tells nothing of the company but its day.
 */
final readonly class OfficeClock
{
    public function __construct(private EntityClock $clock) {}

    public function today(WorkforceOffice $office): CarbonImmutable
    {
        return ReadOnce::of('today in the office '.$office->id, fn (): CarbonImmutable => $this->clock->today($this->company($office)));
    }

    /** The moment a day begins there, as it is kept: in UTC. */
    public function dayStart(WorkforceOffice $office, string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, $this->zone($office))->startOfDay()->utc();
    }

    /** By which clock a moment falls on a day of the office: `BusinessTime::dayOf()` takes it for a whole list. */
    public function zone(WorkforceOffice $office): string
    {
        return ReadOnce::of('zone of the office '.$office->id, fn (): string => $this->clock->zoneOf($this->company($office))['zone']);
    }

    private function company(WorkforceOffice $office): LegalEntity
    {
        return LegalEntity::query()->withoutGlobalScopes()->findOrFail($office->companyIds()[0]);
    }
}
