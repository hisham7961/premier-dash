<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use App\Domain\Research\PageRead;
use App\Domain\Research\Why;
use App\Models\ResearchPageVersion;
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
 * - `robots_file_forbids_it`, `blocked_by_the_site`, `site_reserves_its_text` — the site wants no reader of this
 *   kind there, stands behind a sign-in, a riddle or a payment, or reserves what it shows. None is got round.
 * - `needs_a_browser` — the page is written by a script and no browser could show it.
 * - `a_picture_of_a_text` — the paper holds pictures of its pages, and a person has to read it.
 * - `put_off` — nobody was asked: research stands still, or its limit of the day is used up. It says nothing
 *   about the site and is never written down as a look at it.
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
        'robots_file_forbids_it',
        'blocked_by_the_site',
        'site_reserves_its_text',
        'needs_a_browser',
        'a_picture_of_a_text',
    ];

    /** Beside the list and not in it, because it is never written down. */
    public const PUT_OFF = 'put_off';

    /** What the shared reader says, in the words of this list. What is not here did not complete. */
    private const OF_THE_READER = [
        Why::NOT_AN_ADDRESS => 'host_not_allowed',
        Why::OWN_SYSTEM => 'host_not_allowed',
        Why::EXCLUDED => 'host_not_allowed',
        Why::PATH_CLOSED => 'host_not_allowed',
        Why::ENDLESS => 'host_not_allowed',
        Why::NOT_ENCRYPTED => 'not_encrypted',
        Why::LEADS_INSIDE => 'address_is_not_public',
        Why::NAME_UNKNOWN => 'host_does_not_resolve',
        Why::LED_ELSEWHERE => 'host_moved',
        Why::TOO_MANY_REDIRECTS => 'too_many_redirects',
        Why::REDIRECT_NOWHERE => 'redirect_without_a_target',
        Why::NOT_FOUND => 'not_found',
        Why::TAKEN_DOWN => 'not_found',
        Why::FORBIDDEN => 'refused_by_the_server',
        Why::TOO_OFTEN => 'refused_by_the_server',
        Why::SERVER_ERROR => 'server_error',
        Why::TOO_LARGE => 'too_large',
        Why::KIND_NOT_READ => 'not_a_document',
        Why::NOT_WHAT_IT_SAYS => 'not_a_document',
        Why::A_DOWNLOAD => 'not_a_document',
        Why::PICTURES_OF_TEXT => 'a_picture_of_a_text',
        Why::ROBOTS => 'robots_file_forbids_it',
        Why::ROBOTS_UNREADABLE => 'robots_file_forbids_it',
        Why::RESERVED => 'site_reserves_its_text',
        Why::LOGIN => 'blocked_by_the_site',
        Why::CAPTCHA => 'blocked_by_the_site',
        Why::PAY_WALL => 'blocked_by_the_site',
        Why::GUARDED => 'blocked_by_the_site',
        Why::A_SCRIPT => 'needs_a_browser',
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
        public ?int $pageVersionId = null,
        public ?string $digest = null,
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
     * What stands on a page the shared reader keeps. The words are there for as long as that copy keeps them;
     * its digest says what they were also when they are gone, or were never to be kept.
     */
    public static function shown(ResearchPageVersion $version, string $address): self
    {
        $words = $version->wording;

        return new self(true, null, null, 200, $words, $words === null ? null : 'text/plain', self::named($address), 0, (int) $version->bytes, (int) $version->id, (string) $version->wording_digest);
    }

    /** What the shared reader answered where it brought nothing. */
    public static function ofTheReader(string $state, ?string $why, ?int $status, string $address, int $hops): self
    {
        $reason = in_array($state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true)
            ? self::PUT_OFF
            : ($status === 503 ? 'server_error' : self::OF_THE_READER[$why] ?? 'did_not_complete');

        return self::refused($reason, $status === 0 ? null : $status, $address, $hops, in_array($reason, ['did_not_complete', self::PUT_OFF], true) ? $why : null);
    }

    public function wasPutOff(): bool
    {
        return $this->reason === self::PUT_OFF;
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
        if ($reason !== self::PUT_OFF && ! in_array($reason, self::REASONS, true)) {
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
