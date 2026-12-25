<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Workforce\Knowledge\SourceAsk;

/** For which companies of the office the strategic center is open to whoever asks: whole, turned on, and permitted. */
final class OpenStrategy
{
    /** @return list<int> */
    public static function for(SourceAsk $ask): array
    {
        $reader = $ask->acting->user;
        $companies = array_map(static fn ($one): int => (int) $one->id, $ask->companies);

        return array_values(array_filter($companies, static fn (int $company): bool => CompaniesInReach::whyNot($reader, $company) === null && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, $company)));
    }
}
