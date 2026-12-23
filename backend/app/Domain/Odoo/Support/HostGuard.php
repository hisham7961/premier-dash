<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;

/**
 * SSRF guard for outbound Odoo calls.
 *
 * The Odoo base URL is owner-configurable from the admin panel, which makes it an untrusted
 * input from the application's point of view. This guard enforces, before any connection:
 *
 *   - HTTPS only (no http, no file://, no gopher://)
 *   - host must match the configured allowlist (exact host or *.suffix)
 *   - the ports the server allows for every host (443 as shipped), or one somebody allowed with this host
 *   - the resolved IP must not be private, loopback, link-local, or reserved
 *
 * The DNS check is re-run at request time, not only at save time, so a host that later
 * resolves into the private range (DNS rebinding) is still refused.
 *
 * ## One authority for the address question
 *
 * The last clause used to be decided by two different authorities: this class's own range table
 * for IPv4, and PHP's `FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE` for IPv6. The
 * IPv4-mapped prefix falls between them. `::ffff:169.254.169.254` is an IPv6 address as far as
 * `filter_var` is concerned, and those flags do not treat `::ffff:0:0/96` as private or
 * reserved — so the cloud metadata address was accepted in its mapped form and refused in its
 * plain one, and so was every RFC1918 range and loopback. The reachable form was a DNS answer
 * carrying a mapped address, which is precisely the rebinding case the paragraph above promises
 * is refused.
 *
 * So every address, in whatever encoding it arrives, is reduced to one of two comparisons here:
 * an IPv4 address against {@see self::BLOCKED_V4_RANGES}, or an IPv6 address against
 * {@see self::BLOCKED_V6_RANGES}. An address that embeds an IPv4 one — `::ffff:a.b.c.d`,
 * `::a.b.c.d` and the `64:ff9b::/96` NAT64 prefix — is unwrapped first and judged as the IPv4
 * address it reaches. `filter_var`'s flags decide nothing any more.
 *
 * Two smaller holes closed with it: `parse_url` leaves the brackets on an IPv6 literal, so
 * `https://[::1]/` reached neither the allowlist comparison nor the address check in a form
 * either could recognise; and a `dns_get_record` answer carrying neither an `ip` nor an `ipv6`
 * key was skipped silently, so a host whose every answer was of some other type passed a check
 * that had examined nothing.
 */
final class HostGuard
{
    /** @var list<array{start:string,end:string}> */
    private const BLOCKED_V4_RANGES = [
        ['start' => '0.0.0.0',         'end' => '0.255.255.255'],     // this network
        ['start' => '10.0.0.0',        'end' => '10.255.255.255'],    // RFC1918
        ['start' => '100.64.0.0',      'end' => '100.127.255.255'],   // CGNAT
        ['start' => '127.0.0.0',       'end' => '127.255.255.255'],   // loopback
        ['start' => '169.254.0.0',     'end' => '169.254.255.255'],   // link-local / cloud metadata
        ['start' => '172.16.0.0',      'end' => '172.31.255.255'],    // RFC1918
        ['start' => '192.0.0.0',       'end' => '192.0.0.255'],       // IETF protocol assignments
        ['start' => '192.0.2.0',       'end' => '192.0.2.255'],       // TEST-NET-1 (RFC 5737)
        ['start' => '192.88.99.0',     'end' => '192.88.99.255'],     // 6to4 relay anycast
        ['start' => '192.168.0.0',     'end' => '192.168.255.255'],   // RFC1918
        ['start' => '198.18.0.0',      'end' => '198.19.255.255'],    // benchmarking
        ['start' => '198.51.100.0',    'end' => '198.51.100.255'],    // TEST-NET-2 (RFC 5737)
        ['start' => '203.0.113.0',     'end' => '203.0.113.255'],     // TEST-NET-3 (RFC 5737)
        ['start' => '224.0.0.0',       'end' => '255.255.255.255'],   // multicast + reserved
    ];

    /**
     * IPv6 ranges, as prefix and length, judged here rather than by `filter_var`'s flags.
     *
     * The flags are not wrong about these — they refused loopback, unique-local, link-local and
     * the documentation range correctly — they are simply not a policy this class can state or
     * test. Writing the ranges out means the IPv6 answer and the IPv4 answer come from the same
     * kind of comparison, and that a range can be added without discovering whether some flag
     * happens to cover it.
     *
     * `::/96` is deliberately absent: it is handled by the unwrapping below, because an address
     * in it embeds an IPv4 address and is judged as that address. `::` itself is `::/128`.
     *
     * @var list<array{prefix:string,bits:int,why:string}>
     */
    private const BLOCKED_V6_RANGES = [
        ['prefix' => '::1',       'bits' => 128, 'why' => 'loopback'],
        ['prefix' => '::',        'bits' => 128, 'why' => 'unspecified'],
        ['prefix' => '100::',     'bits' => 64,  'why' => 'discard-only'],
        ['prefix' => '2001:db8::', 'bits' => 32, 'why' => 'documentation'],
        ['prefix' => 'fc00::',    'bits' => 7,   'why' => 'unique local'],
        ['prefix' => 'fe80::',    'bits' => 10,  'why' => 'link-local'],
        ['prefix' => 'ff00::',    'bits' => 8,   'why' => 'multicast'],
    ];

    /**
     * IPv6 prefixes whose last four bytes are an IPv4 address that the packet really reaches.
     *
     * `::ffff:0:0/96` is the IPv4-mapped form every dual-stack resolver and socket layer
     * produces; `::/96` is the deprecated IPv4-compatible form, still accepted by `inet_pton`;
     * `64:ff9b::/96` is the well-known NAT64 prefix, which a translating gateway rewrites into a
     * plain IPv4 packet. All three are a way of naming an IPv4 host, so all three are judged as
     * the IPv4 host they name.
     *
     * @var list<string>
     */
    private const V4_BEARING_V6_PREFIXES = ['::ffff:0:0/96', '64:ff9b::/96', '::/96'];

    /**
     * @param  list<string>|\Closure(): list<string>  $allowedHosts  exact hosts or '*.suffix' patterns, or how to read them now
     * @param  list<int>  $allowedPorts  open for every host
     * @param  (\Closure(string): list<string>)|null  $resolver  how a host name is looked up
     * @param  (\Closure(string): list<int>)|null  $portsOf  the ports open for one host alone, read now
     *
     * The resolver exists for the reason `HostResolver` gives for the Legal fetcher's: *a test
     * cannot resolve a host it invented*. Every name in this suite is a `.test` name with no A
     * record, so a guard that only ever looked a host up inline could be tested against the
     * address ranges — `HostGuardIpRangeTest` does that by putting a literal in the host position
     * — and never against what a *name* resolves to, which is where the rebinding protection
     * lives. Removing the whole return value from this class used to break nothing.
     *
     * Null is the production path and `fromConfig()` never passes one.
     */
    public function __construct(
        private readonly array|\Closure $allowedHosts,
        private readonly array $allowedPorts = [443],
        private readonly bool $resolveDns = true,
        private readonly ?\Closure $resolver = null,
        private readonly ?\Closure $portsOf = null,
    ) {}

    /**
     * The guard this deployment actually runs, from both of its sources.
     *
     * `ODOO_ALLOWED_HOSTS` is the deployment's own list, set by whoever runs the server, and it
     * keeps its wildcards and its meaning exactly. {@see AuthorizedHosts} is the list an owner can
     * change from inside the product, which is what an owner adding their second Odoo account
     * needs and did not have — the refusal below used to tell them to edit a server environment
     * variable on a machine they have no shell on.
     *
     * **Unioned, never replaced.** A deployment that lists its hosts in the environment keeps
     * working unchanged, and nothing already reachable becomes unreachable. The union widens the
     * *name* check only: every other clause of `assertSafe` — https, no embedded credentials, and
     * above all the address check that refuses a private, loopback, link-local or reserved range —
     * applies to an authorised host exactly as it does to a configured one.
     *
     * Ports are united the same way, and one that was allowed with a host is open for that host only.
     *
     * Both lists are read before every request and not when the guard is made: a worker holds one
     * guard for a whole dataset, and what is withdrawn or authorised meanwhile has to reach its
     * next request.
     */
    public static function fromConfig(): self
    {
        return new self(
            allowedHosts: static fn (): array => [...AuthorizedHosts::onTheServer(), ...AuthorizedHosts::all()],
            allowedPorts: AuthorizedHosts::portsOnTheServer(),
            resolveDns: (bool) config('odoo.resolve_dns', true),
            portsOf: AuthorizedHosts::portsOf(...),
        );
    }

    /**
     * Judge a URL, and hand back the addresses the judgement was made against.
     *
     * The return is what closes the rebinding window. A guard that resolves a host, judges the
     * answer and then hands the **name** to an HTTP client has judged one answer and fetched
     * another: a record that changes between the two lookups passes the check and reaches the
     * address the check would have refused. `HostResolver`'s docblock says this in as many words
     * about the Legal fetcher, which pins; this path did not, and that difference was the whole
     * of the gap.
     *
     * An empty list means there is nothing to pin and nothing is lost by it: either DNS checking
     * is off, or the host is a literal address, in which case the name the client resolves is the
     * address this method judged.
     *
     * @return list<string> the addresses judged public, for the caller to pin its request to
     *
     * @throws UnsafeOdooHostException
     */
    public function assertSafe(string $url): array
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeOdooHostException("Odoo URL could not be parsed: {$url}", messageAr: "تعذّرت قراءة عنوان Odoo: {$url}");
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new UnsafeOdooHostException(
                "Odoo URL must use https, got '{$parts['scheme']}'.",
                messageAr: "يجب أن يبدأ عنوان Odoo بـ https، والمكتوب هو '{$parts['scheme']}'.",
            );
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeOdooHostException('Odoo URL must not embed credentials.', messageAr: 'لا تكتب اسم مستخدم ولا كلمة مرور داخل عنوان Odoo.');
        }

        // `parse_url` leaves the brackets on an IPv6 literal, so `https://[::1]/` arrives here as
        // the host `[::1]` — which matches no allowlist entry and is not a valid IP to
        // `filter_var` either, so it used to fall through to DNS and resolve nothing.
        $host = trim(strtolower($parts['host']), '[]');
        $port = $parts['port'] ?? AuthorizedHosts::USUAL_PORT;
        $portIsOpenForAll = in_array($port, $this->allowedPorts, true);

        if (! $this->hostIsAllowed($host)) {
            // Named in both languages, and pointing at a screen rather than at a file on the
            // server: the person who reads this is the owner adding an Odoo account, and the old
            // wording sent them to an environment variable on a machine they cannot log into.
            // The port with it, so that they are not sent there a second time for it.
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' is not authorised for this installation. "
                .'Authorise it '.($portIsOpenForAll ? '' : "together with its port {$port} ")
                .'under Authorised hosts on the Odoo accounts page of Administration, then try again.',
                messageAr: "مضيف أودو '{$host}' غير مُصرَّح به لهذا التثبيت. "
                    .'صرِّح به '.($portIsOpenForAll ? '' : "مع منفذه {$port} ")
                    .'من «المضيفات المُصرَّح بها» في صفحة حسابات أودو ضمن الإدارة، ثم أعد المحاولة.',
            );
        }

        if (! $portIsOpenForAll && ! in_array($port, $this->portsOf === null ? [] : ($this->portsOf)($host), true)) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' is authorised, but port {$port} is not allowed on it. "
                .'Allow the port with the host under Authorised hosts on the Odoo accounts page of Administration, then try again.',
                messageAr: "مضيف أودو '{$host}' مُصرَّح به، لكن المنفذ {$port} غير مسموح به فيه. "
                    .'اسمح بالمنفذ مع المضيف من «المضيفات المُصرَّح بها» في صفحة حسابات أودو ضمن الإدارة، ثم أعد المحاولة.',
            );
        }

        if (! $this->resolveDns) {
            return [];
        }

        return $this->assertResolvesPublicly($host);
    }

    private function hostIsAllowed(string $host): bool
    {
        return AuthorizedHosts::names($this->allowedHosts instanceof \Closure ? ($this->allowedHosts)() : $this->allowedHosts, $host);
    }

    /**
     * @return list<string> every address judged public for this host
     */
    private function assertResolvesPublicly(string $host): array
    {
        // A literal IP in the host position is checked directly. Nothing is returned to pin: the
        // name the client will resolve is already the address this judged.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->assertIpIsPublic($host, $host);

            return [];
        }

        $answer = $this->lookUp($host);

        // A host we cannot resolve is refused rather than optimistically allowed.
        if (! $answer['resolved']) {
            throw new UnsafeOdooHostException("Odoo host '{$host}' did not resolve.", ['category' => 'dns_failure'], messageAr: "لا يوجد عنوان للمضيف '{$host}'. تأكد من كتابته.");
        }

        $judged = [];

        foreach ($answer['addresses'] as $ip) {
            $this->assertIpIsPublic($ip, $host);
            $judged[] = trim($ip, '[]');
        }

        // An answer with no address in it is not an answer. `dns_get_record` returns CNAME and
        // other record types alongside, and a host whose whole answer carried no `ip` or `ipv6`
        // key used to pass this method having examined nothing at all — the same shape of
        // vacuous pass as a scanner that scans no files.
        if ($judged === []) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' resolved, but to no address this guard could examine.",
                ['category' => 'dns_failure'],
                messageAr: "المضيف '{$host}' موجود، لكن بلا عنوان يمكن فحصه.",
            );
        }

        return $judged;
    }

    /**
     * What a host name answers with, and whether it answered at all.
     *
     * The two are different and the caller refuses them differently: a name that resolves to
     * nothing is refused as unresolvable, a name whose whole answer carried no address is refused
     * as unexaminable. Collapsing them would lose the second, which was itself a fix.
     *
     * @return array{resolved: bool, addresses: list<string>}
     */
    private function lookUp(string $host): array
    {
        if ($this->resolver !== null) {
            $addresses = array_values(array_filter(
                ($this->resolver)($host),
                static fn (string $address): bool => trim($address) !== '',
            ));

            return ['resolved' => $addresses !== [], 'addresses' => $addresses];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        if ($records === []) {
            // Fall back to the system resolver.
            $ip = gethostbyname($host);

            return $ip === $host
                ? ['resolved' => false, 'addresses' => []]
                : ['resolved' => true, 'addresses' => [$ip]];
        }

        $addresses = [];

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null) {
                $addresses[] = (string) $ip;
            }
        }

        // Records came back. Whether any of them carried an address is the caller's question.
        return ['resolved' => true, 'addresses' => $addresses];
    }

    /**
     * The `CURLOPT_RESOLVE` entry that pins a request to the addresses this guard judged.
     *
     * Handed the result of {@see self::assertSafe()} rather than resolving again, because a
     * second lookup is a second answer and the point of pinning is that the request reaches the
     * one that was examined.
     *
     * @param  list<string>  $addresses  as `assertSafe()` returned them
     * @return array<int, list<string>> cURL options, empty where there is nothing to pin
     */
    public static function pinnedTo(string $url, array $addresses): array
    {
        if ($addresses === []) {
            return [];
        }

        $parts = parse_url($url);
        $host = isset($parts['host']) ? trim(strtolower($parts['host']), '[]') : '';

        if ($host === '') {
            return [];
        }

        $port = $parts['port'] ?? 443;

        // cURL wants an IPv6 address bracketed in this list, and bare IPv4.
        $pinned = array_map(
            static fn (string $address): string => str_contains($address, ':') ? '['.$address.']' : $address,
            $addresses,
        );

        return [CURLOPT_RESOLVE => [$host.':'.$port.':'.implode(',', $pinned)]];
    }

    private function assertIpIsPublic(string $ip, string $host): void
    {
        $ip = trim($ip, '[]');

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $this->assertV4IsPublic($ip, $ip, $host);

            return;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // An address that embeds an IPv4 one is the IPv4 one, whatever it looks like.
            $embedded = $this->embeddedV4($ip);

            if ($embedded !== null) {
                $this->assertV4IsPublic($embedded, $ip, $host);

                return;
            }

            $this->assertV6IsPublic($ip, $host);

            return;
        }

        throw new UnsafeOdooHostException("Odoo host '{$host}' resolved to an invalid address.", messageAr: "يشير المضيف '{$host}' إلى عنوان غير صالح.");
    }

    /**
     * @param  string  $address  the IPv4 address to judge
     * @param  string  $asWritten  how it arrived, which is what the owner typed or DNS returned
     */
    private function assertV4IsPublic(string $address, string $asWritten, string $host): void
    {
        $long = ip2long($address);

        if ($long === false) {
            throw new UnsafeOdooHostException("Odoo host '{$host}' resolved to an invalid address.", messageAr: "يشير المضيف '{$host}' إلى عنوان غير صالح.");
        }

        foreach (self::BLOCKED_V4_RANGES as $range) {
            if ($long >= ip2long($range['start']) && $long <= ip2long($range['end'])) {
                // Both forms, because the one the owner typed is the one they will search the
                // configuration for and the plain one is the one that says why it was refused.
                $named = $asWritten === $address ? $address : "{$asWritten} = {$address}";

                throw new UnsafeOdooHostException(
                    "Odoo host '{$host}' resolves to a non-public address ({$named}).",
                    ['category' => 'address_not_public'],
                    messageAr: "يشير المضيف '{$host}' إلى عنوان غير عام ({$named}).",
                );
            }
        }
    }

    private function assertV6IsPublic(string $ip, string $host): void
    {
        $packed = inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16) {
            throw new UnsafeOdooHostException("Odoo host '{$host}' resolved to an invalid address.", messageAr: "يشير المضيف '{$host}' إلى عنوان غير صالح.");
        }

        foreach (self::BLOCKED_V6_RANGES as $range) {
            if ($this->inPrefix($packed, $range['prefix'], $range['bits'])) {
                throw new UnsafeOdooHostException(
                    "Odoo host '{$host}' resolves to a non-public IPv6 address "
                    ."({$ip}, {$range['why']}).",
                    ['category' => 'address_not_public'],
                    messageAr: "يشير المضيف '{$host}' إلى عنوان IPv6 غير عام ({$ip}).",
                );
            }
        }
    }

    /**
     * The IPv4 address an IPv6 address carries in its last four bytes, where it carries one.
     *
     * `::` on its own is excluded: it is in `::/96` by arithmetic, but it is the unspecified
     * address rather than a way of writing `0.0.0.0`, and it is refused by its own range entry
     * with a message that says so.
     */
    private function embeddedV4(string $ip): ?string
    {
        $packed = inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16 || $packed === str_repeat("\0", 16)) {
            return null;
        }

        foreach (self::V4_BEARING_V6_PREFIXES as $cidr) {
            [$prefix, $bits] = explode('/', $cidr);

            if ($this->inPrefix($packed, $prefix, (int) $bits)) {
                return inet_ntop(substr($packed, 12));
            }
        }

        return null;
    }

    /** Whether a packed 16-byte address falls inside `prefix/bits`. */
    private function inPrefix(string $packed, string $prefix, int $bits): bool
    {
        $base = inet_pton($prefix);

        if ($base === false || strlen($base) !== 16) {
            return false;
        }

        $wholeBytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($wholeBytes > 0 && substr($packed, 0, $wholeBytes) !== substr($base, 0, $wholeBytes)) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = chr((0xFF << (8 - $remainder)) & 0xFF);

        return ($packed[$wholeBytes] & $mask) === ($base[$wholeBytes] & $mask);
    }
}
