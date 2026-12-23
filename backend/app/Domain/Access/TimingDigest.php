<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A real digest to hash against where there is nothing to compare, so that an answer takes as long
 * whether or not the account exists.
 *
 * It must cost what a stored password costs, or the dummy becomes its own signal: a constant pinned to
 * one cost reads as 250ms in production and 55 times a real check in the test suite, where the factor
 * is deliberately lowered. So it is derived from the configured factor and kept, keyed by that factor
 * so that changing it makes the digest again rather than silently keeping the old cost.
 *
 * The plaintext is 64 random characters that are discarded immediately. Nothing can sign in with this.
 */
final class TimingDigest
{
    public static function get(): string
    {
        $rounds = (int) config('hashing.bcrypt.rounds', 12);

        return Cache::rememberForever(
            "auth.timing_digest.{$rounds}",
            static fn (): string => Hash::make(Str::random(64)),
        );
    }

    /** The work of so many comparisons, for nothing. */
    public static function burn(string $candidate, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            Hash::check($candidate, self::get());
        }
    }
}
