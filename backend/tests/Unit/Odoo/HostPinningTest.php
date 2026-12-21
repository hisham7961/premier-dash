<?php

declare(strict_types=1);

namespace Tests\Unit\Odoo;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\HostGuard;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The request goes to the address the guard judged, not to whatever the name resolves to next.
 *
 * `HostResolver`'s docblock states the principle for the Legal fetcher: *"A fetcher that resolves
 * a host to judge it and then hands the name to an HTTP client has judged one answer and fetched
 * another: a name whose DNS record changes between the two requests — a DNS rebind — passes the
 * check and reaches the address the check would have refused."* The Legal fetcher pins. The Odoo
 * client did not: `HostGuard::assertSafe()` returned void, so there was nothing to pin to, and the
 * name went to Guzzle which resolved it again.
 *
 * That is the window the owner's report asks about under *"protection against DNS rebinding"*, and
 * it was a difference between two fetchers in one codebase rather than a missing feature.
 *
 * ## How this is tested without a network
 *
 * `HostGuard` takes a resolver, for the reason `HostResolver`'s docblock gives for the Legal
 * fetcher's: **a test cannot resolve a host it invented**. Every name in this suite is a `.test`
 * name with no A record, so until now the address path could only be driven by putting a literal
 * address in the host position — which exercises the ranges, as `HostGuardIpRangeTest` does, and
 * never exercises what a *name* resolves to. That is precisely where the rebinding protection
 * lives, and it meant **deleting the whole return value from the guard broke no test at all**.
 * That was found by removing it and watching the suite stay green, which is the only way a gap of
 * this shape is ever found.
 *
 * So the resolver is injected here, a name answers with addresses a test chose, and the rebind
 * itself is driven: one answer judged, a different answer afterwards, and the request still going
 * to the first.
 */
final class HostPinningTest extends TestCase
{
    #[Test]
    public function a_guard_that_did_not_resolve_has_nothing_to_pin(): void
    {
        $guard = new HostGuard(['odoo.example.test'], [443], resolveDns: false);

        self::assertSame([], $guard->assertSafe('https://odoo.example.test/'));
    }

    /**
     * A literal address in the host position is judged directly, and the name the client resolves
     * is that same address — so there is nothing a pin could add.
     */
    #[Test]
    public function a_literal_address_needs_no_pin(): void
    {
        // A public one, as `HostGuardIpRangeTest` uses for the same purpose: the documentation
        // ranges this file pins against elsewhere are reserved, and the guard refuses them —
        // which is correct, and is why an address that must *pass* cannot be one of them.
        $guard = new HostGuard(['8.8.8.8'], [443], resolveDns: true);

        self::assertSame([], $guard->assertSafe('https://8.8.8.8/'));
    }

    #[Test]
    public function a_resolving_host_hands_back_every_address_that_was_judged(): void
    {
        $guard = new HostGuard(
            ['odoo.example.test'],
            [443],
            resolveDns: true,
            resolver: static fn (string $host): array => ['8.8.8.8', '1.1.1.1'],
        );

        self::assertSame(['8.8.8.8', '1.1.1.1'], $guard->assertSafe('https://odoo.example.test/'));
    }

    /**
     * The defect itself, driven rather than described.
     *
     * The name answers with a public address, is judged, and then answers with the cloud metadata
     * address — which is what a rebind is. The request must go to what was judged, so the pin
     * names the first answer and not the second.
     */
    #[Test]
    public function a_name_that_changes_its_answer_is_still_reached_at_the_address_that_was_judged(): void
    {
        $answers = [['8.8.8.8'], ['169.254.169.254']];

        $guard = new HostGuard(
            ['odoo.example.test'],
            [443],
            resolveDns: true,
            resolver: static function (string $host) use (&$answers): array {
                return array_shift($answers) ?? [];
            },
        );

        $judged = $guard->assertSafe('https://odoo.example.test/');

        self::assertSame(['8.8.8.8'], $judged);

        // The second answer is the one an unpinned client would have reached. The pin carries the
        // first, so the socket never asks again.
        self::assertSame(
            [CURLOPT_RESOLVE => ['odoo.example.test:443:8.8.8.8']],
            HostGuard::pinnedTo('https://odoo.example.test/', $judged),
        );
        self::assertStringNotContainsString(
            '169.254.169.254',
            json_encode(HostGuard::pinnedTo('https://odoo.example.test/', $judged), JSON_THROW_ON_ERROR),
        );
    }

    /** And the rebind in the other direction is refused outright rather than pinned. */
    #[Test]
    public function a_name_answering_with_a_private_address_is_refused_before_anything_is_pinned(): void
    {
        $guard = new HostGuard(
            ['odoo.example.test'],
            [443],
            resolveDns: true,
            resolver: static fn (string $host): array => ['8.8.8.8', '10.0.0.5'],
        );

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('non-public address');

        $guard->assertSafe('https://odoo.example.test/');
    }

    #[Test]
    public function a_name_that_answers_with_nothing_is_refused_as_unresolvable(): void
    {
        $guard = new HostGuard(
            ['odoo.example.test'],
            [443],
            resolveDns: true,
            resolver: static fn (string $host): array => [],
        );

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessage('did not resolve');

        $guard->assertSafe('https://odoo.example.test/');
    }

    #[Test]
    public function the_pin_names_the_host_its_port_and_every_judged_address(): void
    {
        self::assertSame(
            [CURLOPT_RESOLVE => ['odoo.example.test:443:203.0.113.9,198.51.100.4']],
            HostGuard::pinnedTo('https://odoo.example.test/json/2/res.company/search_read', [
                '203.0.113.9',
                '198.51.100.4',
            ]),
        );
    }

    /** cURL wants an IPv6 address bracketed in this list and an IPv4 one bare. */
    #[Test]
    public function an_ipv6_address_is_bracketed_and_an_ipv4_one_is_not(): void
    {
        self::assertSame(
            [CURLOPT_RESOLVE => ['odoo.example.test:443:203.0.113.9,[2001:db8::1]']],
            HostGuard::pinnedTo('https://odoo.example.test/', ['203.0.113.9', '2001:db8::1']),
        );
    }

    #[Test]
    public function a_non_default_port_is_the_port_pinned(): void
    {
        self::assertSame(
            [CURLOPT_RESOLVE => ['odoo.example.test:8443:203.0.113.9']],
            HostGuard::pinnedTo('https://odoo.example.test:8443/', ['203.0.113.9']),
        );
    }

    #[Test]
    public function nothing_judged_pins_nothing(): void
    {
        self::assertSame([], HostGuard::pinnedTo('https://odoo.example.test/', []));
        self::assertSame([], HostGuard::pinnedTo('not a url', ['203.0.113.9']));
    }

    /**
     * The sequence, asserted where a test without DNS can reach it: the client takes what the
     * guard returned and puts it on the request, under `curl`, which is where Guzzle reads cURL
     * options.
     *
     * Read off the source rather than driven, because driving it needs a name that resolves — and
     * because the failure this guards against is somebody later writing `assertSafe($url);` and
     * discarding the return, which looks exactly like the code that was here before.
     */
    #[Test]
    public function the_client_sends_what_the_guard_judged(): void
    {
        $source = (string) file_get_contents(app_path('Domain/Odoo/OdooClient.php'));

        self::assertStringContainsString('$pinned = $this->hostGuard->assertSafe($url);', $source,
            'OdooClient must keep the addresses the guard judged; discarding them is the defect.');

        self::assertStringContainsString("'curl' => HostGuard::pinnedTo(\$url, \$pinned),", $source,
            'the judged addresses must reach the request as a cURL resolve entry');

        /*
         * And not by array unpacking. `CURLOPT_*` are integer constants and `[...$a, ...$b]`
         * renumbers integer keys, so a spread would set option `0` and pin nothing at all — with
         * no error and no failing test anywhere else.
         */
        self::assertStringNotContainsString('...HostGuard::pinnedTo', $source);
    }
}
