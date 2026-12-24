<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Whether an address is one of the open internet, and how a request is tied to it.
 *
 * The one list of what is not public. Everything here that opens a connection to a place a person typed,
 * an operator listed or a page linked to asks it: the Odoo client, the reader of official sources, error
 * monitoring, push, sign-in. PHP's own range flags are asked nowhere, because they pass addresses that lead
 * inside once those are written as IPv6.
 *
 * **IPv4** is refused by range. **IPv6** is refused by default: only the space handed out for the public
 * internet (2000::/3) is accepted, without the parts of it that are tunnels, documentation or protocol
 * use. An IPv6 address that carries an IPv4 one is judged as the IPv4 address its packets reach.
 *
 * It resolves nothing and knows nobody: whoever has a name looks it up once ({@see HostNames}), judges
 * every answer here and hands exactly those answers to {@see self::pinnedTo()}. A second lookup is a
 * second answer.
 */
final class PublicAddress
{
    /** @var array<string, string> range => what it is */
    private const NOT_PUBLIC_V4 = [
        '0.0.0.0/8' => 'this network',
        '10.0.0.0/8' => 'private',
        '100.64.0.0/10' => 'shared by a carrier',
        '127.0.0.0/8' => 'loopback',
        '168.63.129.16/32' => 'a cloud answering its own servers',
        '169.254.0.0/16' => 'link-local',
        '172.16.0.0/12' => 'private',
        '192.0.0.0/24' => 'protocol assignments',
        '192.0.2.0/24' => 'documentation',
        '192.88.99.0/24' => '6to4 relay',
        '192.168.0.0/16' => 'private',
        '198.18.0.0/15' => 'benchmarking',
        '198.51.100.0/24' => 'documentation',
        '203.0.113.0/24' => 'documentation',
        '224.0.0.0/3' => 'multicast or reserved',
    ];

    /** @var array<string, string> what is named, so that a refusal can say what it met */
    private const NOT_PUBLIC_V6 = [
        '::1/128' => 'loopback',
        '::/128' => 'unspecified',
        '100::/64' => 'discard-only',
        '64:ff9b:1::/48' => 'local translation to IPv4',
        '2001::/32' => 'Teredo tunnel',
        '2001::/23' => 'protocol assignments',
        '2001:db8::/32' => 'documentation',
        '2002::/16' => '6to4 tunnel',
        '3fff::/20' => 'documentation',
        'fc00::/7' => 'unique local',
        'fe80::/10' => 'link-local',
        'fec0::/10' => 'site-local',
        'ff00::/8' => 'multicast',
    ];

    private const GLOBAL_V6 = '2000::/3';

    /**
     * IPv6 prefixes whose last four bytes are the IPv4 address a packet really reaches: mapped,
     * translated, the well-known NAT64 prefix, and the compatible form that is long withdrawn and still parsed.
     */
    private const CARRIES_V4 = ['::ffff:0:0/96', '::ffff:0:0:0/96', '64:ff9b::/96', '::/96'];

    public static function is(string $address): bool
    {
        return self::whyNot($address) === null;
    }

    /**
     * Why an address is not one of the open internet, or null where it is.
     *
     * @return array{why: string, address: string, version: int}|null the address is the one that was judged,
     *                                                                which is the IPv4 one where IPv6 carried it
     */
    public static function whyNot(string $address): ?array
    {
        $plain = self::plain($address);

        if ($plain === null) {
            return ['why' => 'not an address', 'address' => $address, 'version' => 0];
        }

        $isV4 = ! str_contains($plain, ':');

        foreach ($isV4 ? self::NOT_PUBLIC_V4 : self::NOT_PUBLIC_V6 as $range => $why) {
            if (self::isWithin($plain, $range)) {
                return ['why' => $why, 'address' => $plain, 'version' => $isV4 ? 4 : 6];
            }
        }

        if ($isV4) {
            return null;
        }

        if (! self::isWithin($plain, self::GLOBAL_V6)) {
            return ['why' => 'not handed out for the internet', 'address' => $plain, 'version' => 6];
        }

        // A tunnel endpoint names its IPv4 address in the second half, below any prefix at all.
        $tunnelled = self::tunnelledV4($plain);

        return $tunnelled === null ? null : self::whyNot($tunnelled);
    }

    /**
     * The one spelling of an address, or null where it is none: an IPv4 address in four numbers, also
     * where it arrived inside an IPv6 one, and an IPv6 address in its shortest form.
     */
    public static function plain(string $address): ?string
    {
        $address = trim($address, " \t[]");

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($address);

        if ($packed === false) {
            return null;
        }

        // `::` is in `::/96` by arithmetic and is not a way of writing 0.0.0.0.
        if (strlen($packed) === 16 && $packed !== str_repeat("\0", 16) && $packed !== str_repeat("\0", 15)."\x01") {
            foreach (self::CARRIES_V4 as $prefix) {
                if (self::packedIsWithin($packed, $prefix)) {
                    return (string) inet_ntop(substr($packed, 12));
                }
            }
        }

        return (string) inet_ntop($packed);
    }

    /** Whether an address lies in a range written as `10.0.0.0/8` or `fd00::/8`. */
    public static function isWithin(string $address, string $range): bool
    {
        $packed = @inet_pton(trim($address, '[]'));

        return $packed !== false && self::packedIsWithin($packed, $range);
    }

    /**
     * What a request has to carry so that it reaches the judged addresses and nothing else.
     *
     * The name goes on being sent, so the certificate is checked against it, while the connection is made to
     * the addresses. A redirect is an answer and is not followed. A proxy that the server's
     * environment names is left out, because it would be handed the name and look it up for itself. The
     * operator's own is asked for the address: {@see WayOut}.
     *
     * Under `curl`, because `CURLOPT_*` are numbers and unpacking an array renumbers those.
     *
     * @param  list<string>  $addresses  as they were judged; an empty list pins nothing, which only a caller
     *                                   whose address is itself a number may ask for
     * @param  string|null  $way  see {@see WayOut::to()}
     * @return array<string, mixed> options of the HTTP client
     */
    public static function pinnedTo(string $url, array $addresses, ?string $way = null): array
    {
        return [
            'allow_redirects' => false,
            'proxy' => WayOut::to($addresses, $way),
            'curl' => self::pin($url, $addresses, $way),
        ];
    }

    /**
     * @param  list<string>  $addresses
     * @return array<int, list<string>|bool>
     */
    public static function pin(string $url, array $addresses, ?string $way = null): array
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? trim(strtolower($parts['host'] ?? ''), '[]') : '';

        if ($addresses === [] || $host === '') {
            return [];
        }

        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'http' ? 80 : 443);

        // An IPv6 address stands in brackets in this list, an IPv4 one bare.
        $written = array_map(
            static fn (string $address): string => str_contains($address, ':') ? '['.trim($address, '[]').']' : $address,
            $addresses,
        );

        if (WayOut::to($addresses, $way) !== '') {
            // One address, and an IPv4 one where there is any: a proxy need not know the other kind.
            $one = array_find($written, static fn (string $address): bool => ! str_starts_with($address, '[')) ?? $written[0];

            return [CURLOPT_CONNECT_TO => [$host.':'.$port.':'.$one.':'.$port], CURLOPT_HTTPPROXYTUNNEL => true];
        }

        return [CURLOPT_RESOLVE => [$host.':'.$port.':'.implode(',', $written)]];
    }

    /** ISATAP: `0000:5efe` or `0200:5efe` and then the IPv4 address, whatever the network before it. */
    private static function tunnelledV4(string $address): ?string
    {
        $packed = (string) inet_pton($address);

        return in_array(substr($packed, 8, 4), ["\x00\x00\x5e\xfe", "\x02\x00\x5e\xfe"], true)
            ? (string) inet_ntop(substr($packed, 12))
            : null;
    }

    private static function packedIsWithin(string $packed, string $range): bool
    {
        [$base, $bits] = explode('/', $range) + [1 => ''];
        $base = @inet_pton($base);

        if ($base === false || strlen($base) !== strlen($packed) || ! ctype_digit($bits) || (int) $bits > strlen($base) * 8) {
            return false;
        }

        $bytes = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;

        if (substr($packed, 0, $bytes) !== substr($base, 0, $bytes)) {
            return false;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return $rest === 0 || (ord($packed[$bytes]) & $mask) === (ord($base[$bytes]) & $mask);
    }
}
