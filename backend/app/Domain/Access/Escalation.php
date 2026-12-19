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
