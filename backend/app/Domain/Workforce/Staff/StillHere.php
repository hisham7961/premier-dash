<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;

/**
 * Whether somebody belongs to an office today: they reach it, and their last day as a colleague is not over. Whoever
 * was never taken in as a colleague has no last day, and neither has an owner. It is asked of everybody who manages,
 * reviews or answers, and of whoever is named for that.
 */
final readonly class StillHere
{
    public function __construct(private OfficeClock $clock) {}

    public function is(?User $person, WorkforceOffice $office): bool
    {
        return $person !== null && OfficesInReach::reaches($person, $office) && ! $this->hasLeft($person, $office);
    }

    /** Who was named by a number. One who is not here any more is as nobody. */
    public function named(mixed $number, WorkforceOffice $office): ?User
    {
        $person = OfficesInReach::person($number, (int) $office->id);

        return $person === null || $this->hasLeft($person, $office) ? null : $person;
    }

    private function hasLeft(User $person, WorkforceOffice $office): bool
    {
        return ! $person->is_owner && isset($this->left($office)[(int) $person->id]);
    }

    /** @return array<int, true> whose last day is over, by the number of their account */
    private function left(WorkforceOffice $office): array
    {
        return ReadOnce::of('whose last day is over in the office '.$office->id, fn (): array => array_fill_keys(
            WorkforcePerson::query()->withoutGlobalScopes()->where('office_id', $office->id)->where('until_on', '<', $this->clock->today($office)->toDateString())->pluck('user_id')->map(intval(...))->all(), true,
        ));
    }
}
