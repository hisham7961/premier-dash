<?php

declare(strict_types=1);

namespace App\Domain\Research\Way;

use App\Domain\Support\PrivateHost;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriNormalizer;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;

/**
 * A public address in its one spelling, or none.
 *
 * What two programs could read differently is not an address here: a sign-in before the host, a port of
 * its own, a backslash, a number in place of a name. `http` is read as `https`, because nothing is
 * fetched over a connection somebody on the way could rewrite. What only counts visits is taken off, so
 * that one page is one page.
 */
final readonly class Address
{
    private const LONGEST = 2_048;

    private const COUNTS_VISITS = '/^(?:utm_.+|gclid|gbraid|wbraid|fbclid|msclkid|dclid|yclid|ttclid|twclid|igshid|mc_cid|mc_eid|_ga|_gl|_hsenc|_hsmi|phpsessid|jsessionid|aspsessionid.*)$/i';

    /** More parts than a page has, or one that comes round again and again. */
    private const MOST_PARTS = 20;

    private const MOST_ALIKE = 3;

    private function __construct(
        public string $url,
        public string $host,
        /** The path with what follows the question mark, as a robots file speaks of it. */
        public string $path,
    ) {}

    public static function of(string $written): ?self
    {
        $written = trim($written);

        if ($written === '' || strlen($written) > self::LONGEST || preg_match('/[\s\\\\\x00-\x1F\x7F]/', $written) === 1) {
            return null;
        }

        if (preg_match('~^https?://([^/?#@:\[\]]+)(?::(\d{1,5}))?(?=[/?#]|$)~iD', $written, $found) !== 1) {
            return null;
        }

        $isPlain = strtolower(substr($written, 0, 5)) === 'http:';

        if (isset($found[2]) && (int) $found[2] !== ($isPlain ? 80 : 443)) {
            return null;
        }

        $host = self::host($found[1]);

        if ($host === null) {
            return null;
        }

        try {
            $uri = new Uri('https://'.$host.substr($written, strlen($found[0])));
            $uri = UriNormalizer::normalize($uri->withFragment('')->withPath((string) preg_replace('/;jsessionid=[^\/]*/i', '', $uri->getPath())));
        } catch (MalformedUriException|InvalidArgumentException) {
            return null;
        }

        ['path' => $path, 'query' => $query] = parse_url((string) $uri) + ['path' => '/', 'query' => ''];
        $asked = array_filter(
            explode('&', $query),
            static fn (string $one): bool => $one !== '' && preg_match(self::COUNTS_VISITS, explode('=', $one)[0]) !== 1,
        );
        $uri = $uri->withQuery(implode('&', $asked));
        $url = (string) $uri;
        $path .= $asked === [] ? '' : '?'.parse_url($url, PHP_URL_QUERY);

        return strlen($url) > self::LONGEST ? null : new self($url, $host, $path);
    }

    /** Where a link on this page leads, or null where it leads to no public address. */
    public function to(string $link): ?self
    {
        $link = trim($link);

        if ($link === '' || strlen($link) > self::LONGEST || preg_match('/[\s\\\\\x00-\x1F\x7F]/', $link) === 1) {
            return null;
        }

        // A whole address is judged as it stands and never read as the name of a page.
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) === 1) {
            return self::of($link);
        }

        try {
            return self::of((string) UriResolver::resolve(new Uri($this->url), new Uri($link)));
        } catch (MalformedUriException|InvalidArgumentException) {
            return null;
        }
    }

    public function digest(): string
    {
        return hash('sha256', $this->url);
    }

    /** `www.` and the name without it are one site; so is a part of it under its name. */
    public function isOfOneSiteWith(self $other): bool
    {
        [$a, $b] = array_map(static fn (string $host): string => (string) preg_replace('/^www\./', '', $host), [$this->host, $other->host]);

        return $a === $b || str_ends_with($a, '.'.$b) || str_ends_with($b, '.'.$a);
    }

    /** Whether it looks like one of the addresses a site can go on making for ever. */
    public function hasNoEnd(): bool
    {
        $parts = array_values(array_filter(explode('/', explode('?', $this->path)[0]), static fn (string $one): bool => $one !== ''));
        $names = array_filter($parts, static fn (string $one): bool => ! ctype_digit($one));

        return count($parts) > self::MOST_PARTS
            || ($names !== [] && max(array_count_values($names)) >= self::MOST_ALIKE)
            || substr_count($this->path, '&') > self::MOST_PARTS;
    }

    /** A host by its name, in the letters names are sent in. */
    private static function host(string $written): ?string
    {
        $host = rtrim(mb_strtolower(rawurldecode($written)), '.');
        $sent = preg_match('/[^\x21-\x7E]/', $host) === 1 ? idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : $host;

        // The last part of a name has a letter in it. "127.1" and "0x7f.1" are numbers.
        return is_string($sent) && strlen($sent) <= 253
            && preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D', $sent) === 1
            && ! PrivateHost::is($sent) ? $sent : null;
    }
}
