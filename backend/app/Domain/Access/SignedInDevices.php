<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ends sessions, and with each the notices of the phone that was signed in with it.
 *
 * A phone gives an address for its notices while it is signed in, and a notice goes to that address
 * without asking the phone anything. A phone somebody signed out, because it was lost or handed on,
 * would go on showing what happens in the business. So whoever ends a session ends that as well.
 *
 * A session that only ran out of time takes nothing along: its owner is still told, and signs in to
 * read. Nor does a right that was taken away, which is asked about again for each notice.
 */
final class SignedInDevices
{
    /**
     * @param  int|null  $only  this session and no other
     * @param  int|null  $but  every session except this one
     * @return int how many sessions were ended
     */
    public static function end(User $user, ?int $only = null, ?int $but = null): int
    {
        return DB::transaction(static function () use ($user, $only, $but): int {
            $sessions = $user->tokens()
                ->when($only !== null, static fn ($q) => $q->whereKey($only))
                ->when($but !== null, static fn ($q) => $q->whereKeyNot($but))
                ->pluck('id')->all();

            $user->deviceTokens()->whereNull('revoked_at')
                ->where(static fn ($q) => $q->whereIn('access_token_id', $sessions)
                    // Which session a phone was signed in with is not known once that one ran out.
                    // Whoever ends more than one means such a phone too.
                    ->when($only === null, static fn ($q) => $q->orWhereNull('access_token_id')))
                ->update(['revoked_at' => now()]);

            return $user->tokens()->whereKey($sessions)->delete();
        });
    }
}
