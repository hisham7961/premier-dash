<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * How recently the caller proved they still hold the credentials behind their token.
 *
 * An API token is good for a week because reading the dashboard every morning should not
 * cost a password. Installing an Odoo key, changing someone's permissions or deleting a
 * user are a different class of act, and for those the window is
 * `premier.admin_reauth_window_minutes` — a setting the original build declared and then
 * never read, so the promise in `config/premier.php` was the only protection there was
 * (SEC-03).
 *
 * The stamp lives on the token row rather than on the user, so confirming on a laptop does
 * not quietly unlock the phone's token as well. Sanctum's own model does not know the
 * column, so it is read and written here rather than through a cast.
 */
final class Reauthentication
{
    /**
     * Minutes a confirmation stays good for. Zero or less turns the requirement off, which is
     * how a single-operator deployment opts out without the middleware vanishing from the
     * routes and having to be remembered back onto them later.
     */
    public static function windowMinutes(): int
    {
        return (int) config('premier.admin_reauth_window_minutes', 15);
    }

    public static function required(): bool
    {
        return self::windowMinutes() > 0;
    }

    /**
     * The token the request arrived on, when it is one with a row to stamp.
     *
     * Null covers the two cases with no long-lived bearer credential behind them: a session
     * guard, and Sanctum's `TransientToken`. Neither can be stolen and replayed for a week,
     * which is the thing this window exists to limit, and neither has anywhere to record a
     * confirmation. In this deployment every authenticated request carries a real token;
     * `tests/Feature/Access/ReauthenticationTest` pins both halves of that down.
     */
    public static function tokenOf(?User $user): ?PersonalAccessToken
    {
        $token = $user?->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token : null;
    }

    public static function confirmedAt(?PersonalAccessToken $token): ?CarbonImmutable
    {
        $stamp = $token?->getAttribute('reauth_confirmed_at');

        return match (true) {
            $stamp instanceof CarbonImmutable => $stamp,
            $stamp instanceof DateTimeInterface => CarbonImmutable::instance($stamp),
            is_string($stamp) && $stamp !== '' => CarbonImmutable::parse($stamp),
            default => null,
        };
    }

    /**
     * When the current confirmation runs out, or null when there is nothing to run out.
     */
    public static function confirmedUntil(?PersonalAccessToken $token): ?CarbonImmutable
    {
        return self::confirmedAt($token)?->addMinutes(self::windowMinutes());
    }

    public static function isFresh(?PersonalAccessToken $token): bool
    {
        if (! self::required() || $token === null) {
            return true;
        }

        return self::confirmedUntil($token)?->isFuture() === true;
    }

    /**
     * Record that the holder of this token has just proved who they are.
     *
     * `forceFill`, because the column is not in Sanctum's `$fillable` and a mass-assignment
     * guard quietly dropping this write would hand out a fresh window for free.
     */
    public static function stamp(PersonalAccessToken $token, ?CarbonImmutable $at = null): CarbonImmutable
    {
        $at ??= CarbonImmutable::now();

        $token->forceFill(['reauth_confirmed_at' => $at])->save();

        return $at;
    }
}
