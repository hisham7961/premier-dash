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

    /**
     * The clock for who has to tell time by it: its zone, and for a phone, which knows no zones, how many minutes it is
     * ahead of UTC and since when, from two years back to a year ahead.
     *
     * @return array{zone: string, ahead: list<array{from: string, minutes: int}>}
     */
    public function told(WorkforceOffice $office): array
    {
        $zone = $this->zone($office);
        $changes = (new \DateTimeZone($zone))->getTransitions(now()->subYears(2)->getTimestamp(), now()->addYear()->getTimestamp()) ?: [];

        return ['zone' => $zone, 'ahead' => array_map(static fn (array $one): array => [
            'from' => CarbonImmutable::createFromTimestampUTC($one['ts'])->toIso8601String(), 'minutes' => intdiv($one['offset'], 60),
        ], array_values($changes))];
    }

    private function company(WorkforceOffice $office): LegalEntity
    {
        return LegalEntity::query()->withoutGlobalScopes()->findOrFail($office->companyIds()[0]);
    }
}
