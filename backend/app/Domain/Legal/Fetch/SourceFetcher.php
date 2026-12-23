<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use App\Domain\Legal\PublicUrl;
use App\Domain\Support\Redactor;
use App\Models\LegalSource;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The one way anything in this codebase may read a legal source over the network.
 *
 * V4 §8 asks for "a separately authorized, allowlisted read-only fetch mechanism", and every word of
 * that is load-bearing:
 *
 * - **read-only.** This issues GET and nothing else. There is no method parameter and no body.
 * - **separately authorized.** Two permissions held by different people, and both are required.
 *   `fetch_allowed` on the source is a reviewer's decision that the publication is worth reading, and
 *   it costs `legal.manage_settings` plus the password again. `premier.legal.fetch.allowed_hosts` is
 *   the operator's decision that this installation may reach that host at all. A source's own URL is
 *   never an authorisation: it is somebody's claim about where a law lives.
 * - **allowlisted.** Matched against the stored `fetch_host`, not the URL as given. The URL can be
 *   edited after permission was granted; the host that was authorised is the one recorded at the time.
 *
 * ## What this does not do, and must never learn to
 *
 * It does not accept anything. A fetched text is evidence, and acceptance is `legal.approve_rules`
 * plus an approval plus re-authentication. It does not write a source version, a rule, or anything
 * else — it returns bytes and a reason, and the caller decides. It does not normalise or trim the
 * body: the digest of what was *served* is the thing a citation can be checked against years later,
 * and a fetcher that tidied the text first would be digesting its own edit.
 *
 * ## The redirect is the hole, so it is followed by hand
 *
 * An allowlist is worthless if the first hop can hand the fetcher anywhere, so redirects are not
 * delegated to the HTTP client. Each hop is a new request that re-runs every check: scheme, host,
 * allowlist, resolution and address range. A chain that leaves the allowlist is refused at the hop
 * that leaves it, not at the end.
 *
 * ## DNS rebinding, and the one gap that remains
 *
 * Judging a host's addresses and then handing the *name* to an HTTP client judges one answer and
 * fetches another: a record that changes between the two lookups passes the check and reaches the
 * address the check would have refused. So the request is pinned with `CURLOPT_RESOLVE` to the
 * address this class actually judged.
 *
 * That pinning is **not exercised by the tests**, and saying so is the point of this paragraph:
 * `Http::fake()` replaces the transport, so no curl option reaches curl. The checks above it are
 * driven and asserted; the pin is defence that is reasoned about rather than proven. On a transport
 * that ignores the option — and a faked one does — the name is sent and the gap is open again.
 */
class SourceFetcher
{
    /** Content types a legal text is actually published as. */
    private const DOCUMENT_TYPES = [
        'text/html',
        'text/plain',
        'text/xml',
        'application/xhtml+xml',
        'application/xml',
        'application/pdf',
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * Read a source, or report the reason nothing was read.
     *
     * Never throws for an expected refusal: the caller is a scheduled job whose purpose is to record
     * what happened, and an exception from inside one is a stack trace rather than a row a reviewer
     * can read.
     */
    public function fetch(LegalSource $source): FetchOutcome
    {
        if (! $source->fetch_allowed) {
            // Before anything else, and before any name is even resolved. Nobody decided this
            // publication may be read, and a scheduled job is not where that decision gets made.
            return FetchOutcome::refused('not_authorised');
        }

        if ($source->access() === LegalSource::WITH_CREDENTIALS) {
            return FetchOutcome::refused('needs_credentials');
        }

        $url = (string) $source->url;
        $hops = 0;
        $limit = max(0, (int) config('premier.legal.fetch.max_redirects'));

        while (true) {
            $refusal = $this->problemWith($url, (string) $source->fetch_host);

            if ($refusal !== null) {
                return FetchOutcome::refused($refusal, null, $url, $hops);
            }

            try {
                $response = Http::withOptions([
                    // Followed by hand below, so every hop is re-checked.
                    'allow_redirects' => false,
                    // Pinned to the address judged above. See the class docblock on what this does
                    // and does not prove.
                    'curl' => $this->pin($url),
                ])
                    ->withHeaders(['Accept' => implode(', ', self::DOCUMENT_TYPES)])
                    ->timeout(max(1, (int) config('premier.legal.fetch.timeout_seconds')))
                    ->get($url);
            } catch (Throwable $e) {
                // A timeout, a TLS failure, a reset. The reason is the closed-vocabulary word and
                // the message goes in the detail, with credentials stripped: a client message can
                // quote a proxy's authority or a bearer token, and this string is stored where
                // anybody with `legal.view` reads it. The URL itself is deliberately left in — it is
                // a column on this same source and keeping it is what makes a timeout diagnosable.
                return FetchOutcome::refused(
                    'did_not_complete',
                    null,
                    $url,
                    $hops,
                    Redactor::string($e->getMessage()),
                );
            }

            $status = $response->status();

            if ($status >= 300 && $status < 400) {
                if ($hops >= $limit) {
                    return FetchOutcome::refused('too_many_redirects', $status, $url, $hops);
                }

                $next = $this->redirectTarget($url, $response->header('Location'));

                if ($next === null) {
                    return FetchOutcome::refused('redirect_without_a_target', $status, $url, $hops);
                }

                $url = $next;
                $hops++;

                continue;
            }

            return $this->outcomeFor($response, $url, $hops);
        }
    }

    /**
     * Why this URL may not be fetched, or null.
     *
     * Re-run on every hop. The order is deliberate: the cheap string checks first, then the
     * allowlist, and only then a DNS lookup — a host nobody allowed should not cause a query.
     */
    private function problemWith(string $url, string $authorisedHost): ?string
    {
        $host = PublicUrl::hostOf($url);

        if ($host === null) {
            // Covers a scheme that is not http(s), credentials in the authority, a host with no dot,
            // and a bare IP address. See `PublicUrl` for why each.
            return 'host_not_allowed';
        }

        if (! str_starts_with(mb_strtolower(trim($url)), 'https://')) {
            // A law read over a connection anybody on the path can rewrite is a law somebody else
            // wrote. `PublicUrl` permits http because a registry records what is written down; a
            // fetch is not a record.
            return 'not_encrypted';
        }

        if ($host !== mb_strtolower($authorisedHost)) {
            // The URL was edited after the fetch was authorised, so the authorisation is for a
            // different place. On a redirect hop this is what refuses a chain that leaves the site.
            return 'host_moved';
        }

        if (! self::mayReach($host)) {
            return 'host_not_allowed';
        }

        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            return 'host_does_not_resolve';
        }

        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                // Every address, not the first: a host answering with one public and one loopback
                // address would otherwise be fetched, and which one the client picks is not this
                // platform's decision to leave to chance.
                return 'address_is_not_public';
            }
        }

        return null;
    }

    /**
     * Whether an address is one this platform will leave the building for.
     *
     * `FILTER_FLAG_NO_PRIV_RANGE` covers 10/8, 172.16/12, 192.168/16 and fc00::/7;
     * `FILTER_FLAG_NO_RES_RANGE` covers loopback, link-local — `169.254.169.254`, the cloud metadata
     * endpoint, is here — the broadcast address and the documentation ranges. Both, for v4 and v6.
     */
    private function isPublic(string $address): bool
    {
        return filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    /**
     * Whether whoever runs this installation lets it reach that host at all.
     *
     * Asked beforehand as well, so that a page can say what is missing before anybody waits for a
     * reading that was never going to happen.
     */
    public static function mayReach(?string $host): bool
    {
        $allowed = array_map(
            static fn (mixed $one): string => mb_strtolower(trim((string) $one)),
            (array) config('premier.legal.fetch.allowed_hosts', []),
        );

        return $host !== null && in_array(mb_strtolower($host), $allowed, true);
    }

    /**
     * Pin the host to the address that was judged, so the client does not resolve it again.
     *
     * @return array<int, string|list<string>>
     */
    private function pin(string $url): array
    {
        $host = PublicUrl::hostOf($url);

        if ($host === null) {
            return [];
        }

        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            return [];
        }

        $port = parse_url($url, PHP_URL_PORT);
        $port = is_int($port) ? $port : 443;

        return [CURLOPT_RESOLVE => [$host.':'.$port.':'.implode(',', $addresses)]];
    }

    /** The absolute URL a `Location` names, or null where it names nothing usable. */
    private function redirectTarget(string $from, ?string $location): ?string
    {
        $location = trim((string) $location);

        if ($location === '') {
            return null;
        }

        // A whole address is judged as it stands. One that may not be followed is not the name of a
        // page either, and reading it as one would ask the authority's site for what it never named.
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $location) === 1) {
            return $location;
        }

        if (str_starts_with($location, '//')) {
            return parse_url($from, PHP_URL_SCHEME).':'.$location;
        }

        // A relative target. Resolved against the current URL rather than refused, because a site
        // redirecting `/vat` to `/vat/2026` is ordinary; the resolved URL is then re-checked like
        // any other, so a relative hop cannot smuggle in a different host.
        $parts = parse_url($from);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $base = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '/')) {
            return $base.$location;
        }

        $path = (string) ($parts['path'] ?? '/');

        return $base.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }

    /** What a settled (non-redirect) response amounts to. */
    private function outcomeFor(mixed $response, string $url, int $hops): FetchOutcome
    {
        $status = $response->status();

        if ($status >= 400) {
            $reason = match (true) {
                in_array($status, [404, 410], true) => 'not_found',
                $status >= 500 => 'server_error',
                default => 'refused_by_the_server',
            };

            return FetchOutcome::refused($reason, $status, $url, $hops);
        }

        $ceiling = max(1, (int) config('premier.legal.fetch.max_bytes'));
        $declared = (int) ($response->header('Content-Length') ?: 0);

        if ($declared > $ceiling) {
            return FetchOutcome::refused('too_large', $status, $url, $hops);
        }

        $body = (string) $response->body();

        if (strlen($body) > $ceiling) {
            // Checked again on the bytes actually read: a server is free to understate, or omit,
            // the length it declared.
            return FetchOutcome::refused('too_large', $status, $url, $hops);
        }

        $contentType = $this->contentTypeOf($response);

        if ($contentType !== null && ! in_array($contentType, self::DOCUMENT_TYPES, true)) {
            // A legal text is not served as a ZIP, an image or a JSON API response. Refusing the
            // unexpected keeps the column holding text rather than whatever a misconfigured server
            // decided to hand over.
            return FetchOutcome::refused('not_a_document', $status, $url, $hops);
        }

        return FetchOutcome::fetched($status, $body, $contentType, $url, $hops);
    }

    /** The content type without its parameters, lowercased, or null where none was sent. */
    private function contentTypeOf(mixed $response): ?string
    {
        $header = trim((string) $response->header('Content-Type'));

        if ($header === '') {
            return null;
        }

        return mb_strtolower(trim(explode(';', $header)[0]));
    }
}
