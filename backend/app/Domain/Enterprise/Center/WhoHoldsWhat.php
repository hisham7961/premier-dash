<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\LegalEntity;
use App\Models\User;

/** Who may do what in the center of one company: only people who reach it, and each right as it would be asked of them now. */
final class WhoHoldsWhat
{
    /** @return array{owners: list<array{id: int, name: string}>, rights: list<array{key: string, name: string, name_ar: string, says: string, says_ar: string, is_sensitive: bool, people: list<array{id: int, name: string, is_from_outside: bool}>}>} */
    public static function in(LegalEntity $company): array
    {
        $people = User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides'])->orderBy('name')->orderBy('id')->get()
            ->filter(static fn (User $one): bool => in_array((int) $company->id, LegalEntityContext::grantedTo($one), true));
        [$owners, $others] = $people->partition(static fn (User $one): bool => $one->actsAsOwner());
        $told = static fn (User $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name, 'is_from_outside' => $one->isFromOutside()];
        $rights = [];

        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $isSensitive, $says, $saysAr]) {
            if ($group === 'enterprise') {
                $rights[] = [
                    'key' => $key, 'name' => $name, 'name_ar' => $nameAr, 'says' => $says, 'says_ar' => $saysAr, 'is_sensitive' => $isSensitive,
                    'people' => $others->filter(static fn (User $one): bool => $one->hasPermission(Permissions::ENTERPRISE_VIEW) && CompanyAuthority::holdsForEntity($one, $key, (int) $company->id))->map($told)->values()->all(),
                ];
            }
        }

        return ['owners' => $owners->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => (string) $one->name])->values()->all(), 'rights' => $rights];
    }
}
