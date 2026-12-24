<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use App\Domain\Legal\Discovery\LawAllowances;
use App\Domain\Legal\Discovery\OfficialHosts;
use App\Domain\Legal\PublicUrl;
use App\Domain\Research\PageRead;
use App\Domain\Research\Reading\WholeFiles;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Why;
use App\Models\LegalSource;

/**
 * Reads a legal source somebody accepted and allowed, over the one way out all research has.
 *
 * What this class adds to that way is the law's own two locks and nothing about the network:
 *
 * - `fetch_allowed` on the source is a reviewer's decision that the publication is worth reading, and it costs
 *   `legal.manage_settings` plus the password again. A source's own URL is no authorisation: it is somebody's
 *   claim about where a law lives. It holds for the stored `fetch_host`, because the URL can be edited later.
 * - `premier.legal.fetch.allowed_hosts` is the operator's narrowing. Where it names hosts nothing else is
 *   reached for the law; where it is empty the rules for sites in the research decide, as for everybody.
 *
 * The name looked up once and pinned, the judged address at every hop, the robots file, the pace, the kill
 * switch, the ceiling and the limits of the day are those of {@see WholeFiles}.
 *
 * It does not accept anything. A fetched text is evidence, and acceptance is `legal.approve_rules` plus an
 * approval plus re-authentication. It returns bytes and a reason, and the caller decides. The body is never
 * normalised or trimmed: the digest of what was *served* is the thing a citation can be checked against years
 * later, and a fetcher that tidied the text first would be digesting its own edit.
 *
 * A site may send the reader on within itself or to another official site of the same place. A hop that leaves both is refused
 * where it leaves, not at the end.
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

    public function __construct(
        private readonly WholeFiles $files,
        private readonly OfficialHosts $hosts,
        private readonly LawAllowances $allowances,
    ) {}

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
            return FetchOutcome::refused('not_authorised');
        }

        // A government's data service answers whoever holds its credentials, and this platform holds none.
        if ($source->access() === LegalSource::WITH_CREDENTIALS) {
            return FetchOutcome::refused('needs_credentials');
        }

        $url = trim((string) $source->url);
        $no = $this->whyNot($url, mb_strtolower((string) $source->fetch_host));
        $address = $no === null ? Address::of($url) : null;

        if ($no !== null || $address === null) {
            return FetchOutcome::refused($no ?? 'host_not_allowed', null, $url);
        }

        // Where a hop that was refused would have led, for whoever reads the check.
        $ledTo = null;
        $arrival = $this->files->at(
            $address,
            max(1, (int) config('premier.legal.fetch.max_bytes')),
            $this->allowances->ofNobody(),
            function (Address $next) use ($source, $address, &$ledTo): ?array {
                $isKnown = self::sameSite($next->host, $address->host) || $this->publishesFor($next->host, $source);
                $ledTo = $isKnown ? null : $next;

                return $isKnown && self::mayReach($next->host) ? null : [PageRead::REFUSED, $isKnown ? Why::EXCLUDED : Why::LED_ELSEWHERE];
            },
        );

        if ($arrival->no !== null) {
            // A hop that was refused is counted, so that a check tells a page that sends on from one that says no.
            $wasSentOn = $ledTo !== null || ($arrival->status >= 300 && $arrival->status < 400 && $arrival->no[1] === Why::NOT_AN_ADDRESS);

            return FetchOutcome::ofTheReader($arrival->no[0], $arrival->no[1], $arrival->status, $ledTo->url ?? $arrival->address->url, $arrival->hops + (int) $wasSentOn);
        }

        $type = mb_strtolower(trim(explode(';', $arrival->header('content-type'))[0]));

        return $type !== '' && ! in_array($type, self::DOCUMENT_TYPES, true)
            ? FetchOutcome::refused('not_a_document', $arrival->status, $arrival->address->url, $arrival->hops)
            : FetchOutcome::fetched($arrival->status, $arrival->body, $type === '' ? null : $type, $arrival->address->url, $arrival->hops);
    }

    /** What speaks against the address as it is written down, before anything is asked. */
    private function whyNot(string $url, string $authorisedHost): ?string
    {
        $host = PublicUrl::hostOf($url);

        return match (true) {
            $host === null => 'host_not_allowed',
            // A law read over a connection anybody can rewrite is a law somebody else wrote.
            ! str_starts_with(mb_strtolower($url), 'https://') => 'not_encrypted',
            $host !== $authorisedHost => 'host_moved',
            ! self::mayReach($host) => 'host_not_allowed',
            default => null,
        };
    }

    /** Whether the operator lets the law be read there. Where no host is named nothing is narrowed. */
    public static function mayReach(?string $host): bool
    {
        $allowed = array_filter(array_map(
            static fn (mixed $one): string => mb_strtolower(trim((string) $one)),
            (array) config('premier.legal.fetch.allowed_hosts', []),
        ));

        return $host !== null && ($allowed === [] || in_array(mb_strtolower($host), $allowed, true));
    }

    /** A public body of the place of the source, or of one it lies in. That of another place publishes another law. */
    private function publishesFor(string $host, LegalSource $source): bool
    {
        return $source->jurisdiction !== null && $this->hosts->publishesFor($host, $source->jurisdiction);
    }

    private static function sameSite(string $one, string $other): bool
    {
        return preg_replace('/^www\./', '', $one) === preg_replace('/^www\./', '', $other);
    }
}
