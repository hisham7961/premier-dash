<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Carbon\CarbonImmutable;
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
}
