<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Company;
use App\Models\User;

/**
 * Who holds each of the permissions that only an owner gives, as it stands today.
 *
 * Each is the yes an act of two people waits for, and somebody may have one with their role, by name,
 * for some companies only or through an engagement. Read here in one place, so that an owner does not
 * have to open everybody in turn. What is on record and opens nothing is left out.
 */
final class WhoDecides
{
    /**
     * By permission. There is nobody under one that only an owner holds.
     *
     * @return array<string, list<array{id: int, name: string, source: string, companies: list<array{id: int, name: string|null}>, other_companies: int}>>
     */
    public static function today(User $reader): array
    {
        $holders = array_fill_keys(Permissions::givenByAnOwnerOnly(), []);
        $names = Company::query()->get(['id', 'name', 'display_name_override'])->keyBy('id');

        $people = User::query()
            ->where('is_active', true)
            ->where('is_owner', false)
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        foreach ($people as $person) {
            $everywhere = self::everywhere($person);

            foreach (array_keys($holders) as $permission) {
                $source = $everywhere[$permission] ?? null;
                $companies = $source === null ? ($person->companyPermissions()[$permission] ?? []) : [];

                if ($source !== null || $companies !== []) {
                    $shown = CompanyContext::heldBy($reader, $companies);
                    $holders[$permission][] = [
                        'id' => (int) $person->id,
                        'name' => (string) $person->name,
                        'source' => $source ?? EffectivePermissions::FOR_COMPANIES,
                        'companies' => array_map(static fn (int $id): array => ['id' => $id, 'name' => $names[$id]?->displayName()], $shown),
                        'other_companies' => count($companies) - count($shown),
                    ];
                }
            }
        }

        return $holders;
    }

    /** @return array<string, string> what counts wherever they reach, and where it comes from */
    private static function everywhere(User $person): array
    {
        if ($person->isFromOutside()) {
            return array_fill_keys(app(AuthorityCeiling::class)->cut(app(EngagementInForce::class)->everythingOf($person)['keys']), EffectivePermissions::FROM_ENGAGEMENT);
        }

        $held = $person->grantedPermissionKeys();
        $byName = $person->permissionOverrides->filter(static fn ($one): bool => (bool) $one->pivot->granted)->pluck('key')->all();

        return [
            ...array_fill_keys($held, EffectivePermissions::FROM_ROLE),
            ...array_fill_keys(array_intersect($held, $byName), EffectivePermissions::FROM_OVERRIDE),
        ];
    }
}
