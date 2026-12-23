<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Whether a host is one that only a private network can reach, told from its name alone.
 *
 * A single label is accepted: a container or a service has a name without a dot, and there is no public
 * address behind one. So are the private ranges and the suffixes nobody can register publicly.
 *
 * What this does not do is resolve the name. A name is resolved again when the connection is made, so
 * checking where it points now proves nothing about where it will point then.
 */
final class PrivateHost
{
    /**
     * `.local` is mDNS, `.internal` and `.home.arpa` are reserved for private use, and `.lan`,
     * `.intranet` and `.localdomain` are conventional. None resolves on the public internet.
     */
    private const SUFFIXES = ['.local', '.internal', '.localdomain', '.home.arpa', '.lan', '.intranet'];

    public static function is(string $host): bool
    {
        $host = mb_strtolower(trim($host));

        if ($host === '') {
            return false;
        }

        if (self::isLoopback($host)) {
            return true;
        }

        $bare = trim($host, '[]');

        if (filter_var($bare, FILTER_VALIDATE_IP) !== false) {
            // A literal address: the private ranges and nothing else. Link-local
            // (169.254.0.0/16) is deliberately not among them. PHP files it as reserved
            // rather than private, and 169.254.169.254 is where cloud instance metadata
            // lives, the first address anyone probing a server-side fetcher reaches for.
            return filter_var($bare, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
        }

        return ! str_contains($host, '.')
            || array_any(self::SUFFIXES, static fn (string $suffix): bool => str_ends_with($host, $suffix));
    }

    public static function isLoopback(string $host): bool
    {
        $bare = trim(mb_strtolower($host), '[]');

        return $bare === '::1' || str_starts_with($bare, '127.');
    }
}
