<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * The host a URL names, or nothing where the string is not a URL this platform would ever follow.
 *
 * Deliberately strict, and shared rather than written twice: a source's publication URL and an
 * authority's website are the same kind of claim — "this is where to look" — and the two must not
 * disagree about what counts as a URL, or the stricter one becomes decorative.
 *
 * What is refused, and why each:
 *
 * - **Any scheme but http and https.** `file:///etc/passwd` and `gopher://` are not places a legal
 *   source is published, and §8 asks for SSRF and redirect controls on whatever eventually fetches.
 * - **Credentials in the authority.** `https://real.host:pass@evil.host/` is read differently by
 *   different parsers, and a value one parser reads as `real.host` while the fetcher reads
 *   `evil.host` is the beginning of a request nobody authorised.
 * - **A port that is not the scheme's own.** `https://real.host:8443/` is a different service on the
 *   machine that was allowed.
 * - **A host with no dot.** `localhost`, `metadata`, a container name on an internal network.
 * - **A bare IP address.** `169.254.169.254` is the cloud metadata endpoint; more generally, an
 *   official source is published at a name, not at an address somebody typed.
 *
 * M2's fetcher will have more checks than this — DNS resolution, address ranges, redirect limits,
 * size bounds — and none of them is a reason for a registry to accept a string nobody could follow.
 * This is a check on what is *written down*, not an egress control, and it must not be mistaken for
 * one.
 */
final class PublicUrl
{
    /** The host, lowercased, or null where the string is not a URL this platform would follow. */
    public static function hostOf(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (! in_array(mb_strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        // A law is published on the web's own ports. Anything else on the same machine is another
        // service, and permission to read the publication is not permission to talk to that.
        $usual = mb_strtolower($parts['scheme']) === 'https' ? 443 : 80;

        if (isset($parts['port']) && $parts['port'] !== $usual) {
            return null;
        }

        $host = mb_strtolower($parts['host']);

        if (! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        return $host;
    }

    /** Whether this string is a URL this platform would be willing to write down. */
    public static function isFollowable(string $url): bool
    {
        return self::hostOf($url) !== null;
    }
}
