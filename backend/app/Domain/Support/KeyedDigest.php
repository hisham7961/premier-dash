<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * A digest only this installation can make, so that what it was made of cannot be found by guessing.
 *
 * One made before `APP_KEY` was replaced goes on being recognised while the old key is held, to
 * decrypt with or only to check marks with. Otherwise replacing the key would read as somebody
 * having changed everything it was ever taken of.
 */
final class KeyedDigest
{
    public static function of(string $text): string
    {
        return hash_hmac('sha256', $text, (string) config('app.key'));
    }

    /** One made with a key of its own, for what has to be recognised however often `APP_KEY` is replaced. The key is sealed where it is kept. */
    public static function under(string $key, string $text): string
    {
        return hash_hmac('sha256', $text, $key);
    }

    /** `$before` where it is a digest of this text, whichever of the keys it was made with, and otherwise a new one. */
    public static function again(string $text, mixed $before): string
    {
        $keys = [config('app.key'), ...(array) config('app.previous_keys'), ...(array) config('premier.audit.previous_seal_keys')];

        foreach ($keys as $key) {
            if (is_string($before) && hash_equals(hash_hmac('sha256', $text, (string) $key), $before)) {
                return $before;
            }
        }

        return self::of($text);
    }
}
