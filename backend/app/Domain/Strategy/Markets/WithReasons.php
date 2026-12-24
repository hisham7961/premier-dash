<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Said;
use App\Models\User;

/**
 * Reasons that were found in different places. One that comes out of the books carries what its reader has to hold,
 * so that the rest stays readable without it.
 */
final class WithReasons
{
    /**
     * @param  list<string>  $needs
     * @return array<string, mixed>
     */
    public static function kept(Said $said, array $needs = []): array
    {
        return [...$said->toKept(), ...($needs === [] ? [] : ['needs' => $needs])];
    }

    /**
     * @param  list<array<string, mixed>>  $kept
     * @return list<Said>
     */
    public static function for(array $kept, User $reader, int $companyId): array
    {
        return Said::allFromKept(array_values(array_filter($kept, static fn (array $one): bool => array_all(
            $one['needs'] ?? [], static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, $companyId),
        ))));
    }

    /**
     * @param  list<array<string, mixed>>  $kept
     * @param  list<string>  $keys  the names of their sentences
     * @return list<array<string, mixed>>
     */
    public static function only(array $kept, array $keys): array
    {
        return array_values(array_filter($kept, static fn (array $one): bool => in_array($one['key'], $keys, true)));
    }

    /**
     * What a record with these reasons takes: nothing, as soon as one of them can be read without it.
     *
     * @param  list<array<string, mixed>>  ...$lists
     * @return list<string>
     */
    public static function needs(array ...$lists): array
    {
        $all = array_map(static fn (array $one): array => $one['needs'] ?? [], array_merge(...$lists));

        return $all === [] || in_array([], $all, true) ? [] : $all[0];
    }

    /**
     * @param  list<array<string, mixed>>  $known
     * @param  list<array<string, mixed>>  $new
     * @return list<array<string, mixed>> the newest word on each reason
     */
    public static function together(array $known, array $new): array
    {
        $by = [];

        foreach ([...$known, ...$new] as $one) {
            $by[$one['key']] = $one;
        }

        return array_values($by);
    }
}
