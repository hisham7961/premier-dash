<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Domain\Legal\PublicUrl;

/**
 * An address a search returned, and whether two of them lead to the same page.
 */
final class WebAddress
{
    private const LONGEST = 2048;

    /** What is hung on an address to count who came from where. It leads nowhere else without it. */
    private const COUNTERS = '/^(?:utm_\w+|gclid|fbclid|msclkid|srsltid)$/i';

    /** Sends a visitor on to a page whose address it does not give, and stops doing so after a while. */
    private const ONLY_FORWARDS = '#^https?://vertexaisearch\.cloud\.google\.com/grounding-api-redirect/#i';

    /** As it is kept: a public address without its counters and without the place inside the page, or null. */
    public static function kept(string $url): ?string
    {
        $host = PublicUrl::hostOf($url);

        if ($host === null) {
            return null;
        }

        $parts = (array) parse_url(trim($url));
        $asked = array_filter(explode('&', (string) ($parts['query'] ?? '')), static fn (string $pair): bool => $pair !== ''
            && preg_match(self::COUNTERS, rawurldecode(explode('=', $pair, 2)[0])) !== 1);
        $address = strtolower((string) $parts['scheme']).'://'.$host.($parts['path'] ?? '/').($asked === [] ? '' : '?'.implode('&', $asked));

        return strlen($address) > self::LONGEST ? null : $address;
    }

    public static function onlyForwards(string $url): bool
    {
        return preg_match(self::ONLY_FORWARDS, trim($url)) === 1;
    }

    /** The same for two addresses of one page: neither the scheme, nor `www.`, nor the last stroke makes another. */
    public static function sameAs(string $url): ?string
    {
        $address = self::kept($url);

        return $address === null ? null : rtrim((string) preg_replace('#^https?://(?:www\.)?#', '', $address), '/');
    }

    public static function host(string $url): ?string
    {
        $host = PublicUrl::hostOf($url);

        return $host === null ? null : (string) preg_replace('/^www\./', '', $host);
    }
}
