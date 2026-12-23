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
 * authority of their own account. The owner is outside this, because the owner's authority
 * is the thing everything else is measured against; `is_owner` short-circuits every
 * permission check in the codebase, and this is no different.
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

        $held = $actor->grantedPermissionKeys();

        foreach ($wanted as $key) {
            if (! in_array($key, $held, true)) {
                return $key;
            }
        }

        return null;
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
        foreach ($companyIds as $companyId) {
            if (! CompanyAuthority::holds($actor, $permission, $companyId)) {
                return $companyId;
            }
        }

        return null;
    }

    /**
     * The first permission of somebody's account that `$actor` does not hold as far as they do, or
     * null. Whoever takes an account over has everything it may do, for one company as well.
     */
    public static function beyondAccount(User $actor, User $subject): ?string
    {
        // An adviser's account opens each of their engagements, and not only what all of them have in common.
        $opens = $subject->isFromOutside()
            ? app(EngagementInForce::class)->everythingOf($subject)['keys']
            : $subject->grantedPermissionKeys();

        if (($refused = self::beyond($actor, $opens)) !== null) {
            return $refused;
        }

        foreach ($subject->companyPermissions() as $permission => $companyIds) {
            if (self::beyondFor($actor, $permission, $companyIds) !== null) {
                return $permission;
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
