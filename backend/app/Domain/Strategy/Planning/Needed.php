<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Models\User;

/** Points kept in a list, some of which take a permission of their own. */
final class Needed
{
    /** @param  list<string>  $needs */
    public static function holds(?User $reader, array $needs, int $companyId): bool
    {
        return array_all($needs, static fn (string $one): bool => $reader === null
            ? app(AuthorityCeiling::class)->allows($one)
            : CompanyAuthority::holdsForEntity($reader, $one, $companyId));
    }

    /**
     * @param  list<array<string, mixed>>  $points
     * @return list<array<string, mixed>> the ones this reader may see
     */
    public static function for(array $points, ?User $reader, int $companyId): array
    {
        return array_values(array_filter($points, static fn (array $one): bool => self::holds($reader, $one['needs'] ?? [], $companyId)));
    }
}
