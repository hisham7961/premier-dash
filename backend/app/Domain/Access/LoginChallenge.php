<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The short-lived handle issued between a correct password and a correct 2FA code.
 *
 * It is deliberately not an API token: it authenticates nothing and grants no access. It
 * only says "this browser proved a password for user N, less than five minutes ago". It
 * lives in the cache so it expires on its own and can be invalidated server-side.
 */
class LoginChallenge
{
    private const TTL_SECONDS = 300;

    /** Each wrong code starts the five minutes again, so this is also how many times it can last them. */
    private const MOST_TRIES = 5;

    private const PREFIX = 'login-challenge:';

    private const ENDED = 'login-challenges-ended:';

    /**
     * @return array{token: string, expires_in: int}
     */
    public function issue(User $user, string $deviceName, ?string $ip): array
    {
        $token = Str::random(64);

        Cache::put(self::PREFIX.hash('sha256', $token), [
            'user_id' => $user->id,
            'device_name' => $deviceName,
            'ip' => $ip,
            'attempts' => 0,
            'issued_at' => microtime(true),
        ], self::TTL_SECONDS);

        return ['token' => $token, 'expires_in' => self::TTL_SECONDS];
    }

    /**
     * @return array{user_id: int, device_name: string, ip: ?string, attempts: int, issued_at?: float}|null
     */
    public function peek(string $token): ?array
    {
        $data = Cache::get(self::PREFIX.hash('sha256', $token));

        if (! is_array($data)) {
            return null;
        }

        $ended = Cache::get(self::ENDED.$data['user_id']);

        return $ended !== null && (float) ($data['issued_at'] ?? 0) <= (float) $ended ? null : $data;
    }

    /**
     * End every sign-in to this account that got as far as asking for the code.
     *
     * They are kept under what only the browser knows, so they cannot be looked up by person. What is
     * kept instead is the moment before which none of them counts.
     */
    public function forgetAllOf(User $user): void
    {
        Cache::put(self::ENDED.$user->id, microtime(true), self::TTL_SECONDS * self::MOST_TRIES);
    }

    /**
     * Count a wrong code against the challenge. Five wrong codes burn the challenge, so
     * brute-forcing a six-digit code means logging in again each time.
     */
    public function registerFailure(string $token): int
    {
        $key = self::PREFIX.hash('sha256', $token);
        $data = Cache::get($key);

        if (! is_array($data)) {
            return 0;
        }

        $data['attempts'] = (int) $data['attempts'] + 1;

        if ($data['attempts'] >= self::MOST_TRIES) {
            Cache::forget($key);

            return $data['attempts'];
        }

        Cache::put($key, $data, self::TTL_SECONDS);

        return $data['attempts'];
    }

    public function consume(string $token): void
    {
        Cache::forget(self::PREFIX.hash('sha256', $token));
    }
}
