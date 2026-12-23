<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The password and a code from the authenticator, together, for one act.
 *
 * {@see Reauthentication} opens a quarter of an hour, asks for a second factor only of whoever has one,
 * takes a recovery code for it and can be turned off. Letting somebody else into an account asks more:
 * this is good for five minutes and for one act, no setting shortens the list of what it takes, and a
 * session without a token to write it on never has it.
 */
final class StrongReauthentication
{
    public const MINUTES = 5;

    /** Longer than a code is accepted for, on either side of its half minute. */
    private const A_CODE_LIVES_SECONDS = 120;

    public static function stamp(PersonalAccessToken $token): CarbonImmutable
    {
        $at = CarbonImmutable::now();

        // As in `Reauthentication`: the column is not in Sanctum's own list, and a guarded write would be dropped without a word.
        $token->forceFill(['second_factor_at' => $at])->save();

        return $at->addMinutes(self::MINUTES);
    }

    public static function isFresh(?PersonalAccessToken $token): bool
    {
        $at = $token?->getAttribute('second_factor_at');

        return $at !== null && CarbonImmutable::parse($at)->addMinutes(self::MINUTES)->isFuture();
    }

    /**
     * Use the confirmation up. Two requests that arrive together find one between them.
     */
    public static function spend(?PersonalAccessToken $token): bool
    {
        return $token !== null && PersonalAccessToken::query()
            ->whereKey($token->getKey())
            ->where('second_factor_at', '>', CarbonImmutable::now()->subMinutes(self::MINUTES))
            ->update(['second_factor_at' => null]) === 1;
    }

    /**
     * Whether this code is met here for the first time.
     *
     * A code is accepted for a minute and a half, which is long enough to be read over a shoulder and
     * typed a second time.
     */
    public static function isFirstUseOf(User $user, string $code): bool
    {
        $digits = (string) preg_replace('/\D+/', '', $code);

        return Cache::add('strong-code:'.$user->getKey().':'.hash('sha256', $digits), true, self::A_CODE_LIVES_SECONDS);
    }
}
