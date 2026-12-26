<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\OfficeDoors;
use App\Models\User;

/** The rule of {@see OfficesInReach} for what is read outside the center. What an office did is told while it is off as well. */
final class DoorsOfOffices implements OfficeDoors
{
    public function openTo(User $reader): array
    {
        return array_values(array_map(static fn (array $one): int => (int) $one[0]->id, array_filter(
            OfficesInReach::known($reader), static fn (array $one): bool => in_array($one[1], [null, OfficesInReach::OFF], true),
        )));
    }

    public function wereEverOpen(): bool
    {
        return app(WorkforceSwitch::class)->center()['since'] !== null;
    }
}
