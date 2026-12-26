<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Support\ReadOnce;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/**
 * The calendar of an office: that of its company, or of the business where it is the office of a group. A window of a
 * budget begins at midnight there, which is another moment in the ledger.
 */
final readonly class OfficeDay
{
    public function __construct(private EntityClock $clock) {}

    public function zone(WorkforceOffice $office): string
    {
        return ReadOnce::of('zone of the office '.$office->id, function () use ($office): string {
            $company = $office->legalEntity()->withoutGlobalScopes()->first();

            return $company === null ? BusinessTime::zone() : $this->clock->zoneOf($company)['zone'];
        });
    }

    public function now(WorkforceOffice $office): CarbonImmutable
    {
        return CarbonImmutable::now($this->zone($office));
    }
}
