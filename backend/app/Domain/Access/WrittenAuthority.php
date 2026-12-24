<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use App\Models\UserCompanyPermission;
use App\Models\UserEntityPermission;

/**
 * What is written on an account, which is more than what it opens today.
 *
 * A right that waits for another one to be given is still a right of whoever has the account in hand.
 * So is one that begins next month, one for a single company, and what any one engagement of an adviser
 * opens. Asked where somebody would take an account over. What it may do now is asked of the person.
 */
final class WrittenAuthority
{
    /** @return list<string> every permission on it, for every company or for one, and for the books of one legal entity */
    public static function keysOf(User $user): array
    {
        return array_values(array_unique([...self::everywhereOf($user), ...array_keys(self::byCompanyOf($user)), ...array_keys(self::byEntityOf($user))]));
    }

    /** @return list<string> what counts wherever they reach */
    public static function everywhereOf(User $user): array
    {
        return $user->isFromOutside()
            ? app(EngagementInForce::class)->everythingOf($user)['keys']
            : $user->permissionKeys();
    }

    /** @return array<string, list<int>> company ids by permission: what was given for named companies and has not ended, begun or not */
    public static function byCompanyOf(User $user): array
    {
        $given = [];

        foreach (UserCompanyPermission::query()->with('permission')->where('user_id', $user->id)->orderBy('id')->get() as $grant) {
            if ($grant->isOpen() && $grant->permission !== null) {
                $given[(string) $grant->permission->key][] = (int) $grant->company_id;
            }
        }

        return array_map(static fn (array $companies): array => array_values(array_unique($companies)), $given);
    }

    /** @return array<string, list<int>> legal entity ids by permission, on the same terms */
    public static function byEntityOf(User $user): array
    {
        $given = [];

        foreach (UserEntityPermission::query()->with('permission')->where('user_id', $user->id)->orderBy('id')->get() as $grant) {
            if ($grant->revoked_at === null && ($grant->expires_at === null || $grant->expires_at->isFuture()) && $grant->permission !== null) {
                $given[(string) $grant->permission->key][] = (int) $grant->legal_entity_id;
            }
        }

        return array_map(static fn (array $entities): array => array_values(array_unique($entities)), $given);
    }
}
