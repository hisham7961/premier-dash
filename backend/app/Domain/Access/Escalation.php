<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Role;
use App\Models\User;

/**
 * Nobody hands out an authority they were not given.
 *
 * `admin.manage_roles` and `admin.manage_users` are the two permissions that can create
 * permissions. Without this rule, an office manager who may add a colleague can add the
 * colleague "profit and margins", or tick it on their own role, and read the figures the
 * owner withheld — no attack required, just the screens working as written.
 *
 * So: a permission may only be granted by somebody who holds it, and nobody edits the
 * authority of their own account. The permissions that decide are granted by an owner alone,
 * whether whoever asks holds them or not ({@see Permissions::givenByAnOwnerOnly()}), so that the
 * two people an act waits for are never both of one person's choosing. The owner is outside
 * this, because the owner's authority is the thing everything else is measured against;
 * `is_owner` short-circuits every permission check in the codebase, and this is no different.
 */
final class Escalation
{
    /**
     * The first permission in `$wanted` that `$actor` may not grant, or null if all are fine.
     *
     * @param  list<string>  $wanted
     */
    public static function beyond(User $actor, array $wanted): ?string
    {
        if ($actor->is_owner) {
            return null;
        }

        $gives = self::mayGive($actor);

        foreach ($wanted as $key) {
            if (! in_array($key, $gives, true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Every permission this person may hand to somebody else, for a page that offers them.
     *
     * @return list<string>
     */
    public static function mayGive(User $actor): array
    {
        return $actor->is_owner
            ? array_keys(Permissions::catalogue())
            : array_values(array_diff($actor->grantedPermissionKeys(), Permissions::givenByAnOwnerOnly()));
    }

    /**
     * The first of these companies for which `$actor` may not hand this permission on, or null.
     *
     * Given for one company, a permission is handed on for that company at most. {@see self::beyond()}
     * asks what is held for all of them, which nothing given for one ever is.
     *
     * @param  list<int>  $companyIds
     */
    public static function beyondFor(User $actor, string $permission, array $companyIds): ?int
    {
        $forAnOwner = ! $actor->is_owner && in_array($permission, Permissions::givenByAnOwnerOnly(), true);

        foreach ($companyIds as $companyId) {
            if ($forAnOwner || ! CompanyAuthority::holds($actor, $permission, $companyId)) {
                return $companyId;
            }
        }

        return null;
    }

    /**
     * The first permission on somebody's account that keeps it out of `$actor`'s hands, or null: one
     * that only an owner gives, or one they do not hold as far as the account does. Whoever takes an
     * account over has everything written on it, for one company as well.
     */
    public static function beyondAccount(User $actor, User $subject): ?string
    {
        if ($actor->is_owner) {
            return null;
        }

        return array_values(array_intersect(WrittenAuthority::keysOf($subject), Permissions::givenByAnOwnerOnly()))[0]
            ?? self::lackedOf($actor, $subject);
    }

    /**
     * The first permission on somebody's account that `$actor` does not hold themselves, for every
     * company it was given for, or null.
     */
    public static function lackedOf(User $actor, User $subject): ?string
    {
        if ($actor->is_owner) {
            return null;
        }

        $lacked = array_diff(WrittenAuthority::everywhereOf($subject), $actor->grantedPermissionKeys());

        if ($lacked !== []) {
            return array_values($lacked)[0];
        }

        foreach (WrittenAuthority::byCompanyOf($subject) as $permission => $companyIds) {
            foreach ($companyIds as $companyId) {
                if (! CompanyAuthority::holds($actor, $permission, $companyId)) {
                    return $permission;
                }
            }
        }

        foreach (WrittenAuthority::byEntityOf($subject) as $permission => $entityIds) {
            foreach ($entityIds as $entityId) {
                if (! CompanyAuthority::holdsForEntity($actor, $permission, $entityId)) {
                    return $permission;
                }
            }
        }

        return null;
    }

    /**
     * The first permission in a role that `$actor` may not hand to somebody, or null.
     */
    public static function beyondRole(User $actor, Role $role): ?string
    {
        if ($actor->is_owner) {
            return null;
        }

        if ($role->key === 'owner') {
            return 'owner';
        }

        return self::beyond($actor, $role->permissions()->pluck('key')->all());
    }

    /**
     * Is this the actor's own authority — their account, or the role they hold?
     */
    public static function isOwnAuthority(User $actor, ?User $subject = null, ?Role $role = null): bool
    {
        if ($actor->is_owner) {
            return false;
        }

        if ($subject !== null && $subject->id === $actor->id) {
            return true;
        }

        return $role !== null && $role->id === $actor->role_id;
    }
}
