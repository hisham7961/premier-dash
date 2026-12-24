<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use Illuminate\Http\JsonResponse;

/**
 * Why somebody may not hand on a permission or a role, or have another person's account in hand.
 *
 * The pages of the people and of the roles both ask, and answer in the same words. A permission that
 * only an owner gives is called one, because "only what you hold yourself" is no answer to somebody who
 * holds it.
 */
final class AuthorityRefusal
{
    /** A permission, given to somebody by name or written into a role. */
    public static function toGive(string $permission): JsonResponse
    {
        return self::because('give', self::isAnOwnersToGive($permission) ? 'only_an_owner_gives_this' : 'permission_not_held', $permission, 422);
    }

    /** A role, for what it holds. */
    public static function toGiveTheRole(string $permission): JsonResponse
    {
        return self::because('role', self::isAnOwnersToGive($permission) ? 'only_an_owner_gives_this' : 'role_beyond_your_own', $permission, 422);
    }

    /**
     * A company. One that is not theirs and one that nobody has are answered alike, so that the numbers
     * of the others are not found by trying.
     */
    public static function toOpenACompany(): JsonResponse
    {
        return self::because('company', 'company_not_held', null, 422);
    }

    /**
     * An account, whose password they would set (`password`) or which they would bring back (`restore`).
     *
     * @param  string  $problem  a key of the words for that act
     */
    public static function toHaveTheAccount(string $act, string $problem, ?string $permission = null): JsonResponse
    {
        return self::because($act, $permission !== null && self::isAnOwnersToGive($permission) ? 'only_an_owner_gives_this' : $problem, $permission, 403);
    }

    private static function isAnOwnersToGive(string $permission): bool
    {
        return in_array($permission, Permissions::givenByAnOwnerOnly(), true);
    }

    private static function because(string $act, string $problem, ?string $permission, int $status): JsonResponse
    {
        [, $english, $arabic] = Permissions::catalogue()[$permission] ?? [null, (string) $permission, (string) $permission];
        $sentence = "company_authority.people.{$act}.{$problem}";

        return response()->json([
            'error' => $problem,
            'message' => __($sentence, ['name' => $english], 'en'),
            'message_ar' => __($sentence, ['name' => $arabic], 'ar'),
        ] + ($permission === null ? [] : ['permission' => $permission]), $status);
    }
}
