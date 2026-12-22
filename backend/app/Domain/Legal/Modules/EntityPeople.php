<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Access\StandingGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who can be made responsible for something of one entity: people who may open its pages.
 *
 * Naming anybody else would give a duty to somebody who cannot read it, and tell them of an entity
 * nobody has let them see. The grant is the one the entity scope itself reads: the owner, a person
 * granted the entity, or a person granted a company verified as the entity's.
 */
final class EntityPeople
{
    /** @return Collection<int, User> */
    public static function of(int $entityId): Collection
    {
        return self::granted($entityId)->with(['role', 'permissionOverrides'])->orderBy('name')->get()
            ->filter(self::mayBeNamed(...))->values();
    }

    public static function includes(int $entityId, int $userId): bool
    {
        $user = self::granted($entityId)->whereKey($userId)->first();

        return $user !== null && self::mayBeNamed($user);
    }

    /** A duty of the business stays with its own people, so an adviser engaged for the entity is not one of them. */
    private static function mayBeNamed(User $user): bool
    {
        return ! $user->isFromOutside() && $user->hasPermission(Permissions::LEGAL_VIEW);
    }

    /** @return Builder<User> */
    private static function granted(int $entityId): Builder
    {
        return User::query()->where('is_active', true)->where(static fn (Builder $either): Builder => $either
            ->where('is_owner', true)
            ->orWhereIn('id', StandingGrant::only(DB::table(StandingGrant::TABLE)->where('legal_entity_id', $entityId))->select('user_id'))
            ->orWhereIn('id', DB::table('user_company_access as held')
                ->join('legal_entity_companies as link', 'link.company_id', '=', 'held.company_id')
                ->where('link.legal_entity_id', $entityId)->where('link.link_state', 'verified')
                ->select('held.user_id')));
    }
}
