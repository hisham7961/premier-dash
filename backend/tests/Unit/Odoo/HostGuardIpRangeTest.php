<?php

declare(strict_types=1);

namespace Tests\Unit\Odoo;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\HostGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which addresses the SSRF guard refuses, in every encoding an address can arrive in.
 *
 * `HostGuard` used to decide this question with two different authorities: the project's own
 * range table for IPv4, and PHP's `FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE` for IPv6.
 * The IPv4-mapped prefix falls between them. `::ffff:169.254.169.254` is an IPv6 address as far
 * as `filter_var` is concerned, and those flags do not treat `::ffff:0:0/96` as private or
 * reserved, so the cloud metadata address was accepted in its mapped form while being refused in
 * its plain one. The same held for every RFC1918 range and for loopback.
 *
 * A literal is not the only way in. The class docblock promises that a host which *later* resolves
 * into the private range is still refused, so a DNS answer carrying a mapped address was the
 * reachable form of this — the rebinding case the guard was written for.
 *
 * These are unit tests over the address decision alone, by design: no DNS is issued and no socket
 * is opened. The guard is constructed with `resolveDns: false` and the address put to it as a
 * literal host, which is the same code path a resolved answer reaches.
 */
final class HostGuardIpRangeTest extends TestCase
{
    /**
     * Addresses that must never be reached, and the encodings they can arrive in.
     *
     * Each plain form is paired with its `::ffff:` short form, its fully expanded form and, for
     * the ones a NAT64 gateway would translate, the `64:ff9b::` form. The encodings are the point:
     * every one of them reaches the same host, and a guard that refuses one and accepts another
     * is a guard with a hole rather than a guard with a policy.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function blockedAddresses(): iterable
    {
        $plain = [
            'loopback' => '127.0.0.1',
            'loopback, high' => '127.255.255.254',
            'RFC1918 ten' => '10.0.0.5',
            'RFC1918 one-seven-two' => '172.16.0.1',
            'RFC1918 one-nine-two' => '192.168.1.1',
            'cloud metadata' => '169.254.169.254',
            'link-local' => '169.254.0.1',
            'CGNAT' => '100.64.0.1',
            'this network' => '0.0.0.0',
            'IETF protocol assignments' => '192.0.0.1',
            'benchmarking' => '198.18.0.1',
            'multicast' => '224.0.0.1',
            // The three the table omitted. 6to4 relay anycast is routable and has been used to
            // reach a relay rather than a host; the TEST-NET ranges are reserved for
            // documentation and an address in one is never a real Odoo server.
            '6to4 relay anycast' => '192.88.99.1',
            'TEST-NET-1' => '192.0.2.1',
            'TEST-NET-2' => '198.51.100.7',
            'TEST-NET-3' => '203.0.113.9',
        ];

        foreach ($plain as $name => $ip) {
            yield $name => [$ip, 'plain'];
            yield $name.', IPv4-mapped' => ['::ffff:'.$ip, 'mapped'];
            yield $name.', IPv4-mapped expanded' => ['0:0:0:0:0:ffff:'.$ip, 'mapped'];
            yield $name.', NAT64' => ['64:ff9b::'.$ip, 'translated'];
        }

        // IPv6 in its own right. The filter flags got the first four of these right and are no
        // longer what decides them, so they are asserted rather than assumed.
        $v6 = [
            'IPv6 loopback' => '::1',
            'IPv6 unspecified' => '::',
            'unique local' => 'fd00::1',
            'unique local, low half' => 'fc00::1',
            'IPv6 link-local' => 'fe80::1',
            'IPv6 documentation' => '2001:db8::1',
            'IPv6 discard-only' => '100::1',
            'IPv4-compatible loopback' => '::127.0.0.1',
        ];

        foreach ($v6 as $name => $ip) {
            yield $name => [$ip, 'native'];
        }
    }

    #[Test]
    #[DataProvider('blockedAddresses')]
    public function a_non_public_address_is_refused_in_every_encoding(string $ip, string $encoding): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        $this->guardFor($ip)->assertSafe($this->urlFor($ip));
    }

    /**
     * The same addresses, put to the address decision directly.
     *
     * The test above goes through `assertSafe()`, which is the real entry point and the right
     * thing to assert — but it cannot tell *which* check refused. Before the bracket fix,
     * `https://[::ffff:127.0.0.1]/` was refused by the allowlist comparison, because `parse_url`
     * left the brackets on and `[::ffff:127.0.0.1]` matched no entry. So the mapped cases above
     * would have passed against the old guard for a reason that has nothing to do with the
     * address table, and a regression in the table alone would not have shown.
     *
     * This calls the private decision with the address and nothing else, which is the only way
     * to assert the table itself. Reflection, deliberately: the method is private because
     * nothing outside this class may decide the question, and widening it to make it testable
     * would be a worse trade than reaching for reflection in one test file.
     */
    #[Test]
    #[DataProvider('blockedAddresses')]
    public function the_address_decision_itself_refuses_every_encoding(string $ip, string $encoding): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        $this->decide($ip);
    }

    #[Test]
    #[DataProvider('publicAddresses')]
    public function the_address_decision_itself_admits_a_public_address(string $ip): void
    {
        $this->decide($ip);

        $this->addToAssertionCount(1);
    }

    /**
     * Addresses that must still be reached, so the fix is a boundary and not a refusal of
     * everything. Without these, returning `false` unconditionally would pass the suite above.
     *
     * @return iterable<string, array{string}>
     */
    public static function publicAddresses(): iterable
    {
        yield 'a public v4 address' => ['8.8.8.8'];
        yield 'another public v4 address' => ['1.1.1.1'];
        yield 'the first address above the CGNAT block' => ['100.128.0.1'];
        yield 'the last address below the multicast block' => ['223.255.255.255'];
        yield 'an address just outside TEST-NET-2' => ['198.51.101.1'];
        yield 'an address just outside the 6to4 relay block' => ['192.88.100.1'];
        yield 'a public v6 address' => ['2606:4700:4700::1111'];
        yield 'a public v6 address, mapped from a public v4 one' => ['::ffff:8.8.8.8'];
        yield 'a public v4 address through NAT64' => ['64:ff9b::8.8.8.8'];
    }

    #[Test]
    #[DataProvider('publicAddresses')]
    public function a_public_address_is_still_reached(string $ip): void
    {
        $this->guardFor($ip)->assertSafe($this->urlFor($ip));

        $this->addToAssertionCount(1);
    }

    /**
     * Every protection that runs before the address check still runs, so widening the table has
     * not made any of them unreachable.
     */
    #[Test]
    public function the_checks_that_run_before_the_address_still_run(): void
    {
        $guard = new HostGuard(['8.8.8.8'], [443], false);

        foreach ([
            'http://8.8.8.8/' => 'https',
            'https://user:pass@8.8.8.8/' => 'credentials',
            'https://8.8.8.8:8080/' => 'port',
            'https://1.1.1.1/' => 'allowlist',
        ] as $url => $because) {
            try {
                $guard->assertSafe($url);
                self::fail($url.' was accepted; the '.$because.' check no longer runs');
            } catch (UnsafeOdooHostException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * A mapped address is refused for the reason it is actually refused for.
     *
     * Asserting only that *something* was thrown would be satisfied by a guard that refused
     * `::ffff:10.0.0.5` for being unparseable. The message is what an owner reads in the admin
     * panel when their Odoo URL is rejected, and it has to name the address they typed.
     */
    #[Test]
    public function the_refusal_names_the_address_and_the_reason(): void
    {
        try {
            $this->guardFor('::ffff:169.254.169.254')->assertSafe($this->urlFor('::ffff:169.254.169.254'));
            self::fail('the mapped metadata address was accepted');
        } catch (UnsafeOdooHostException $e) {
            self::assertStringContainsString('169.254.169.254', $e->getMessage());
            self::assertStringContainsString('non-public', $e->getMessage());
        }
    }

    /**
     * A guard that allows exactly this address.
     *
     * `resolveDns: true`, and no DNS is issued all the same: `assertResolvesPublicly()` sends a
     * literal IP in the host position straight to the address check and returns. That is the
     * real path — `resolveDns: false` skips the address check altogether, which would make every
     * assertion in this file vacuous.
     */
    private function guardFor(string $ip): HostGuard
    {
        return new HostGuard([strtolower($ip)], [443], true);
    }

    /**
     * Put one address to `assertIpIsPublic()` and nothing else.
     *
     * @throws UnsafeOdooHostException
     */
    private function decide(string $ip): void
    {
        $guard = new HostGuard([], [443], true);
        $method = new \ReflectionMethod($guard, 'assertIpIsPublic');
        $method->invoke($guard, $ip, 'odoo.example.test');
    }

    /**
     * The URL an address appears in. An IPv6 literal is bracketed in a URL; `parse_url` leaves
     * the brackets on the host, which is the second half of what this test found.
     */
    private function urlFor(string $ip): string
    {
        return str_contains($ip, ':') ? 'https://['.$ip.']/' : 'https://'.$ip.'/';
    }
}
