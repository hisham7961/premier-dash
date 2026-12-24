<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * What a host name resolves to, so that the addresses can be judged before anything is sent.
 *
 * Asked once for each hop: whoever looks a name up judges the whole answer with {@see PublicAddress} and
 * ties the request to it. A class in the container and not two calls inline, because a test cannot
 * resolve a host it invented.
 */
class HostNames
{
    /**
     * Every address a host resolves to, IPv4 and IPv6, or an empty list where it resolves to nothing.
     *
     * An empty list is a refusal rather than an error: a source whose host does not resolve cannot be
     * fetched, and saying so is more useful than an exception from inside a scheduled job.
     *
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $addresses = [];

        $v4 = gethostbynamel($host);

        if (is_array($v4)) {
            $addresses = $v4;
        }

        // `DNS_AAAA` is asked for separately because `gethostbynamel()` is IPv4-only, and a host that
        // answers on v6 alone would otherwise look unresolvable — and then, on a machine with v6, be
        // fetched anyway by a client that does its own lookup.
        $v6 = @dns_get_record($host, DNS_AAAA);

        if (is_array($v6)) {
            foreach ($v6 as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique(array_filter(
            $addresses,
            static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP) !== false,
        )));
    }
}
