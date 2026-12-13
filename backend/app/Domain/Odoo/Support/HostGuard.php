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
 *   - default port only (443) unless explicitly whitelisted in config
 *   - host must match the configured allowlist (exact host or *.suffix)
 *   - the resolved IP must not be private, loopback, link-local, or reserved
 *
 * The DNS check is re-run at request time, not only at save time, so a host that later
 * resolves into the private range (DNS rebinding) is still refused.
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
        ['start' => '192.168.0.0',     'end' => '192.168.255.255'],   // RFC1918
        ['start' => '198.18.0.0',      'end' => '198.19.255.255'],    // benchmarking
        ['start' => '224.0.0.0',       'end' => '255.255.255.255'],   // multicast + reserved
    ];

    /**
     * @param  list<string>  $allowedHosts  exact hosts or '*.suffix' patterns
     */
    public function __construct(
        private readonly array $allowedHosts,
        private readonly array $allowedPorts = [443],
        private readonly bool $resolveDns = true,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            allowedHosts: (array) config('odoo.allowed_hosts', []),
            allowedPorts: (array) config('odoo.allowed_ports', [443]),
            resolveDns: (bool) config('odoo.resolve_dns', true),
        );
    }

    /**
     * @throws UnsafeOdooHostException
     */
    public function assertSafe(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeOdooHostException("Odoo URL could not be parsed: {$url}");
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new UnsafeOdooHostException(
                "Odoo URL must use https, got '{$parts['scheme']}'."
            );
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeOdooHostException('Odoo URL must not embed credentials.');
        }

        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? 443;

        if (! in_array($port, $this->allowedPorts, true)) {
            throw new UnsafeOdooHostException("Odoo port {$port} is not allowed.");
        }

        if (! $this->hostIsAllowed($host)) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' is not in the configured allowlist. "
                .'Add it to ODOO_ALLOWED_HOSTS before connecting.'
            );
        }

        if ($this->resolveDns) {
            $this->assertResolvesPublicly($host);
        }
    }

    private function hostIsAllowed(string $host): bool
    {
        foreach ($this->allowedHosts as $pattern) {
            $pattern = strtolower(trim($pattern));

            if ($pattern === '') {
                continue;
            }

            if ($pattern === $host) {
                return true;
            }

            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // ".example.com"

                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function assertResolvesPublicly(string $host): void
    {
        // A literal IP in the host position is checked directly.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->assertIpIsPublic($host, $host);

            return;
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        if ($records === []) {
            // Fall back to the system resolver; a host we cannot resolve is refused rather
            // than optimistically allowed.
            $ip = gethostbyname($host);

            if ($ip === $host) {
                throw new UnsafeOdooHostException("Odoo host '{$host}' did not resolve.");
            }

            $this->assertIpIsPublic($ip, $host);

            return;
        }

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null) {
                $this->assertIpIsPublic($ip, $host);
            }
        }
    }

    private function assertIpIsPublic(string $ip, string $host): void
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);

            foreach (self::BLOCKED_V4_RANGES as $range) {
                if ($long >= ip2long($range['start']) && $long <= ip2long($range['end'])) {
                    throw new UnsafeOdooHostException(
                        "Odoo host '{$host}' resolves to a non-public address ({$ip})."
                    );
                }
            }

            return;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $isPublic = filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );

            if ($isPublic === false) {
                throw new UnsafeOdooHostException(
                    "Odoo host '{$host}' resolves to a non-public IPv6 address ({$ip})."
                );
            }

            return;
        }

        throw new UnsafeOdooHostException("Odoo host '{$host}' resolved to an invalid address.");
    }
}
