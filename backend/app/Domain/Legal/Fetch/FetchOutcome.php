<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use InvalidArgumentException;

/**
 * What came back from an attempt to read a legal source, or the reason nothing did.
 *
 * Every refusal is a named reason rather than an exception, because the caller is a scheduled job
 * whose whole purpose is to record what happened. An exception from inside one is a stack trace in a
 * log; a reason is a row a reviewer can read, and §8 asks for the second.
 *
 * The reasons, and what each actually means:
 *
 * - `not_authorised` — the source's `fetch_allowed` is false. Nobody decided this publication may be
 *   read, and a scheduled job is not where that decision gets made.
 * - `needs_credentials` — a government's data service, which answers whoever holds its credentials.
 *   This platform holds none, and asking without them would only record the service saying no.
 * - `host_not_allowed` — the host is not on this installation's allowlist. The operator's half.
 * - `host_moved` — the URL's host no longer matches the `fetch_host` that was authorised. The URL was
 *   edited after permission was granted, so the permission is for a different place.
 * - `not_encrypted` — the URL is not https. A law read over a connection anybody can rewrite is a law
 *   somebody else wrote.
 * - `host_does_not_resolve` — no address at all.
 * - `address_is_not_public` — it resolves, and to somewhere inside. The cloud metadata endpoint, a
 *   container on the internal network, a loopback address. This is the one SSRF is actually about.
 * - `too_many_redirects` — the chain did not settle inside the configured hops.
 * - `redirect_without_a_target` — a 3xx with no usable `Location`.
 * - `not_found`, `refused_by_the_server`, `server_error` — the site answered, and said no.
 * - `too_large` — the declared length or the bytes read exceeded the ceiling.
 * - `not_a_document` — the content type is not one a legal text is published as.
 * - `did_not_complete` — the request threw: a timeout, a TLS failure, a reset.
 *
 * `body` is the bytes as they arrived and is never decoded, re-encoded or trimmed here. Normalisation
 * is `SourceDigest`'s job and the distinction matters: the digest of what was served is the thing a
 * citation can be checked against later, and a fetcher that tidied the text first would be digesting
 * its own edit.
 */
final readonly class FetchOutcome
{
    /**
     * Every reason a fetch can be refused for, and no other.
     *
     * A closed list rather than free text, because the reason is stored on every recorded check and
     * a reviewer reads it by grouping: "this host has refused us eleven times" is a sentence only if
     * the eleven rows say the same word. The database holds the same list in a CHECK constraint, so
     * a reason invented in a later session is rejected at the write rather than quietly becoming a
     * twelfth category nobody is counting.
     *
     * The detail that varies — a timeout's message, a TLS error — goes in {@see self::$detail},
     * which is free text and is redacted before it gets there.
     *
     * @var list<string>
     */
    public const REASONS = [
        'not_authorised',
        'needs_credentials',
        'host_not_allowed',
        'host_moved',
        'not_encrypted',
        'host_does_not_resolve',
        'address_is_not_public',
        'too_many_redirects',
        'redirect_without_a_target',
        'not_found',
        'refused_by_the_server',
        'server_error',
        'too_large',
        'not_a_document',
        'did_not_complete',
    ];

    private function __construct(
        public bool $ok,
        public ?string $reason,
        public ?string $detail,
        public ?int $status,
        public ?string $body,
        public ?string $contentType,
        public ?string $finalUrl,
        public int $hops,
        public int $bytes,
    ) {}

    public static function fetched(
        int $status,
        string $body,
        ?string $contentType,
        string $finalUrl,
        int $hops,
    ): self {
        return new self(true, null, null, $status, $body, $contentType, self::named($finalUrl), $hops, strlen($body));
    }

    /**
     * A refusal. `status` is set only where the server answered and the answer is the reason.
     *
     * @param  string  $reason  One of {@see self::REASONS}; anything else is a programming error
     *                          here rather than a condition to report, so it throws.
     * @param  string|null  $detail  Free text that varies per occurrence. Redact it before passing
     *                               it: an exception message can carry the URL, and this string is
     *                               stored where anybody with `legal.view` reads it.
     */
    public static function refused(
        string $reason,
        ?int $status = null,
        ?string $finalUrl = null,
        int $hops = 0,
        ?string $detail = null,
    ): self {
        if (! in_array($reason, self::REASONS, true)) {
            throw new InvalidArgumentException('Unknown fetch refusal reason: '.$reason);
        }

        return new self(false, $reason, $detail, $status, null, null, self::named($finalUrl), $hops, 0);
    }

    /** The address a check ended at, which everybody reads, without a password a redirect put in it. */
    private static function named(?string $url): ?string
    {
        return $url === null ? null : preg_replace('~^([a-z][a-z0-9+.-]*://)[^/?#]*@~i', '$1', $url);
    }

    /** Whether the refusal was this platform's own, before anything left the building. */
    public function wasRefusedBeforeLeaving(): bool
    {
        return in_array($this->reason, [
            'not_authorised',
            'needs_credentials',
            'host_not_allowed',
            'host_moved',
            'not_encrypted',
            'host_does_not_resolve',
            'address_is_not_public',
        ], true);
    }
}
