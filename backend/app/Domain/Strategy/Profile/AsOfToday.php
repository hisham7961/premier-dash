<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Strategy\Standing;
use App\Models\StrategyBrandRole;

/**
 * What a version says on a later day than the one it was made on.
 *
 * Nobody has to decide that a day has passed. A role that ended is left out, and a paper that lapsed proves
 * nothing. What a person changed since is for the next version.
 */
final readonly class AsOfToday
{
    /**
     * @param  array<string, list<Statement>>  $sections
     * @return array<string, list<Statement>>
     */
    public static function of(array $sections, string $today): array
    {
        return isset($sections[Section::BRANDS])
            ? [...$sections, Section::BRANDS => array_map(static fn (Statement $one): Statement => self::brand($one, $today), $sections[Section::BRANDS])]
            : $sections;
    }

    /**
     * The roles, and the one the company is called by: the nearest to the brand.
     *
     * @param  list<array<string, mixed>>  $roles
     * @return array{role: string|null, roles: list<array<string, mixed>>}
     */
    public static function roles(array $roles): array
    {
        return ['role' => array_values(array_intersect(StrategyBrandRole::ROLES, array_column($roles, 'role')))[0] ?? null, 'roles' => array_values($roles)];
    }

    private static function brand(Statement $one, string $today): Statement
    {
        $said = is_array($one->value) ? $one->value['roles'] ?? [] : [];
        $roles = [];
        $hasLapsed = false;

        foreach ($said as $role) {
            if (($role['to'] ?? null) !== null && $role['to'] < $today) {
                continue;
            }

            if (($role['is_proven'] ?? false) && ($role['proven_until'] ?? null) !== null && $role['proven_until'] < $today) {
                $role = [...$role, 'is_proven' => false, 'has_lapsed' => true];
                $hasLapsed = true;
            }

            $roles[] = $role;
        }

        return $roles === $said ? $one : Statement::fromKept([
            ...$one->toKept(), 'value' => [...$one->value, ...self::roles($roles)], 'standing' => $hasLapsed && $one->standing === Standing::VERIFIED_INTERNAL ? Standing::OWNER_STATED : $one->standing,
        ]);
    }
}
