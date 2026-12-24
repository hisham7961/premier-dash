<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;

/** Whom a list or something on it can be given to: whoever can open the center for the company. */
final class WhoCanOwn
{
    public static function isOne(User $person, Knowledge $who): bool
    {
        return $person->is_active && ! $person->isFromOutside() && $person->hasPermission(Permissions::STRATEGY_VIEW) && in_array((int) $who->company->id, LegalEntityContext::grantedTo($person), true);
    }

    /** @return list<array{id: int, name: string}> */
    public static function of(Knowledge $who): array
    {
        return User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides'])->orderBy('name')->get()->filter(static fn (User $one): bool => self::isOne($one, $who))
            ->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->values()->all();
    }
}
