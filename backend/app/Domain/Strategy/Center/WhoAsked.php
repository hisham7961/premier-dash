<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\User;

/**
 * Whether what somebody asked for may still be done for them, asked when it is their turn.
 *
 * Work that a person asks for waits in a queue, and a right can be taken away while it waits. What follows
 * from the calendar or from a change was asked for by nobody and is not stopped by this.
 */
final readonly class WhoAsked
{
    /** What it takes to have something looked for outside. */
    public const LOOKING = Permissions::STRATEGY_MANAGE_WATCHLISTS;

    public static function stillMay(?int $askedBy, int $companyId, string $permission = self::LOOKING): bool
    {
        if ($askedBy === null) {
            return true;
        }

        $person = User::query()->find($askedBy);

        return $person !== null && $person->is_active && CompaniesInReach::whyNot($person, $companyId) === null
            && CompanyAuthority::holdsForEntity($person, Permissions::STRATEGY_VIEW, $companyId)
            && CompanyAuthority::holdsForEntity($person, $permission, $companyId);
    }
}
