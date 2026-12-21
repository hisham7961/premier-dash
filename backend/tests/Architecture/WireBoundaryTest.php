<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\Wire\Json2Wire;
use App\Domain\Odoo\Wire\JsonRpcWire;
use App\Domain\Odoo\Wire\OdooWire;
use App\Domain\Odoo\Wire\XmlRpcWire;
use App\Models\OdooConnection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A protocol adapter shapes a request. It does not send one — V4's P2.
 *
 * The owner asked for three protocols with real adapters behind them. The risk in granting that is
 * specific: every guarantee this platform makes about reaching Odoo lives in `OdooClient` — the
 * read-only method allowlist and the body scan, the model registry, the circuit breaker, the SSRF
 * host guard with its pinned addresses, the per-account host approval, the refusal to follow a
 * redirect, and the retry classification. A wire that opened a socket of its own would be a second
 * way out of this process with none of them, and "add a protocol" would come to mean
 * "re-establish every guarantee".
 *
 * So a wire may describe a request and read a reply, and nothing else. Even the authentication
 * round trip JSON-RPC and XML-RPC need is *described* by the wire and *performed* by the client,
 * which is why {@see OdooWire::authentication()} returns an array rather than a `Response`.
 */
final class WireBoundaryTest extends TestCase
{
    /** @return list<class-string<OdooWire>> */
    private const WIRES = [Json2Wire::class, JsonRpcWire::class, XmlRpcWire::class];

    #[Test]
    public function no_wire_sends_anything(): void
    {
        $offences = [];

        foreach (self::WIRES as $class) {
            $source = (string) file_get_contents((string) (new \ReflectionClass($class))->getFileName());
            $code = self::withoutComments($source);

            foreach ([
                'Http::',
                'Illuminate\Support\Facades\Http',
                'HttpFactory',
                'curl_',
                'file_get_contents',
                'fopen',
                'stream_context_create',
                'OdooClient',
            ] as $forbidden) {
                if (str_contains($code, $forbidden)) {
                    $offences[] = basename($class).' reaches for '.$forbidden;
                }
            }
        }

        self::assertSame([], $offences, implode("\n", $offences));
    }

    #[Test]
    public function every_protocol_has_a_wire_and_every_wire_has_a_protocol(): void
    {
        // A protocol offered on the screen with no adapter behind it is the cosmetic dropdown the
        // owner's message rules out in as many words.
        $protocols = [];

        foreach (self::WIRES as $class) {
            /** @var OdooWire $wire */
            $wire = new $class;
            $protocols[] = $wire->protocol();
        }

        sort($protocols);
        $declared = OdooProtocol::ALL;
        sort($declared);

        self::assertSame($declared, $protocols);
    }

    #[Test]
    public function a_wire_that_needs_a_login_says_so_and_one_that_does_not_asks_for_nothing(): void
    {
        /*
         * `execute_kw(db, uid, password, …)` takes the database first and a uid second, and the
         * uid comes from authenticating a named login. An owner switching to one of those
         * protocols has to supply two more fields, and a screen that let them switch without
         * asking would produce a connection that cannot authenticate and a diagnosis saying so
         * three hundred times.
         */
        self::assertSame(['api_key'], OdooProtocol::requires(OdooProtocol::JSON2));

        foreach ([OdooProtocol::JSONRPC, OdooProtocol::XMLRPC] as $protocol) {
            self::assertSame(
                ['api_key', 'database_name', 'auth_login'],
                OdooProtocol::requires($protocol),
                $protocol,
            );
        }

        // And the wires agree: the one that needs no round trip describes none.
        self::assertNull((new Json2Wire)->authentication(new OdooConnection, 'k'));
    }

    #[Test]
    public function json_two_is_refused_against_a_series_that_does_not_have_it(): void
    {
        /*
         * `/json/2/` arrived in Odoo 19. Against 18 and earlier it is a 404 on every call, which
         * is the concrete form of "do not assume that every Odoo installation uses JSON-2" — so
         * this pairing is impossible rather than merely untested, and the two are told apart.
         */
        foreach (['14.0', '16.0', '18.0'] as $series) {
            self::assertFalse(OdooProtocol::existsIn(OdooProtocol::JSON2, $series), $series);
            self::assertTrue(OdooProtocol::isImpossible(OdooProtocol::JSON2, $series), $series);

            // The other two reach back far enough for every series this platform offers.
            self::assertTrue(OdooProtocol::existsIn(OdooProtocol::JSONRPC, $series), $series);
            self::assertTrue(OdooProtocol::existsIn(OdooProtocol::XMLRPC, $series), $series);
        }

        self::assertTrue(OdooProtocol::existsIn(OdooProtocol::JSON2, '19.0'));
        self::assertFalse(OdooProtocol::isImpossible(OdooProtocol::JSON2, '19.0'));
    }

    #[Test]
    public function an_untested_pairing_is_warned_about_and_not_refused(): void
    {
        /*
         * §10: "Do not claim support for an untested version" — and the other side of it, which is
         * that this platform has no right to say an untested pairing will not work. Said out loud
         * rather than silently allowed, and allowed rather than silently refused.
         */
        $problems = OdooProtocol::problemsWith(OdooProtocol::XMLRPC, '17.0');

        self::assertContains('this_pairing_is_not_one_this_platform_has_been_tested_against', $problems);
        self::assertFalse(OdooProtocol::isImpossible(OdooProtocol::XMLRPC, '17.0'));
    }

    #[Test]
    public function an_unknown_series_is_not_a_refusal(): void
    {
        // Nobody has established what this server is. Declaring a protocol unavailable on that
        // basis would be inventing a finding, which is the direction this codebase never goes.
        foreach (OdooProtocol::ALL as $protocol) {
            self::assertTrue(OdooProtocol::existsIn($protocol, null), $protocol);
            self::assertFalse(OdooProtocol::isImpossible($protocol, null), $protocol);
        }
    }

    private static function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
