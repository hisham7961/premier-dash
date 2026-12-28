<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\Process\DaysOff;
use App\Domain\Legal\Calendar\WorkingDay;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** The days off where a company is, from the weekend and the holidays on record. One day nobody can place, and nothing is said by working days. */
final readonly class WhenPeopleWork
{
    public function __construct(private EntityClock $clock, private WorkingDays $days) {}

    public function zone(LegalEntity $company): string
    {
        return $this->clock->zoneOf($company)['zone'];
    }

    public function off(LegalEntity $company, string $from, string $until): DaysOff
    {
        $zone = $this->zone($company);
        $place = $company->jurisdiction_id === null ? null : Jurisdiction::query()->find($company->jurisdiction_id);

        if ($place === null) {
            return DaysOff::notKnown($zone);
        }

        $off = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() < $until; $day = $day->addDay()) {
            $state = $this->days->dayIn($place, $day->toDateString())->state;

            if ($state === WorkingDay::UNKNOWN) {
                return DaysOff::notKnown($zone);
            }

            $state === WorkingDay::WORKING || $off[] = $day->toDateString();
        }

        return new DaysOff($zone, $off);
    }
}
