<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooConnection;

/**
 * How this platform talks to one Odoo server — V4's P2, the owner's own list.
 *
 * The owner's report is exact: *"the current Odoo account management interface has no option to
 * select the Odoo version or communication protocol"*, and *"do not assume that every Odoo
 * installation uses JSON-2"*. Until now the assumption was in the code rather than in a dropdown:
 * `ProviderFactory` matched `'json2'` and everything else fell to the demo fixtures, so an Odoo 16
 * server — which has no `/json/2/` endpoint at all — produced a 404 on every call and an owner with
 * no idea why.
 *
 * Three protocols, and all three are real here. The owner's instruction about that is the sharpest
 * one in the message: *"Do not implement cosmetic dropdowns without implementing the underlying
 * adapters."*
 *
 * ## What each one is
 *
 * - **JSON-2** (`/json/2/{model}/{method}`) — Odoo 19 and later. The body of the reply *is* the
 *   result: no envelope, no `result` key. Authenticated with `Authorization: Bearer <api key>`,
 *   and the key belongs to one user in one database.
 * - **JSON-RPC** (`/jsonrpc`) — Odoo 8 to the present. A JSON-RPC 2.0 envelope wrapping
 *   `execute_kw`, which is why a JSON-2 client pointed at it reads an envelope where it expected a
 *   field map. Authenticated by `common.authenticate(db, login, password)` returning a numeric uid
 *   that every later call carries, so it needs the database name and a login as well as the key.
 * - **XML-RPC** (`/xmlrpc/2/common` and `/xmlrpc/2/object`) — Odoo's oldest and most universal
 *   interface, present in every version this platform might meet. Same credentials as JSON-RPC,
 *   XML on the wire.
 *
 * ## Why the credentials differ, and why that is the interesting part
 *
 * JSON-2 needs one secret. The other two need three things — database, login, secret — and the
 * database is not optional for them: `execute_kw` takes it as its first argument. An owner
 * switching an account from JSON-2 to XML-RPC therefore has to supply two more fields, and a
 * dropdown that let them switch without asking would produce a connection that cannot authenticate
 * and a diagnosis that says so three hundred times. {@see self::requires()} is what the screen and
 * the validator both read, so the question is asked once and in one place.
 *
 * ## Manual selection does not bypass anything
 *
 * *"Manual selection must not bypass actual compatibility, authentication or security
 * verification."* Choosing a protocol here chooses which adapter is built. It does not mark the
 * connection verified, does not skip the capability ladder, does not skip the host allowlist, and
 * does not make an untested series tested — {@see ServerIdentity::VERIFIED} still answers that, per
 * protocol, and still says so on the screen.
 */
final class OdooProtocol
{
    /** `/json/2/{model}/{method}`. Odoo 19+. The reply body is the result. */
    public const JSON2 = 'json2';

    /** `/jsonrpc`. Odoo 8+. A JSON-RPC 2.0 envelope around `execute_kw`. */
    public const JSONRPC = 'jsonrpc';

    /** `/xmlrpc/2/*`. Every version. XML on the wire. */
    public const XMLRPC = 'xmlrpc';

    /**
     * In the order to try them when detecting: newest and cheapest first.
     *
     * JSON-2 first because it is one request and no login round-trip; XML-RPC last because it is
     * the one that answers everywhere and so proves the least about what else is available.
     *
     * @var list<string>
     */
    public const ALL = [self::JSON2, self::JSONRPC, self::XMLRPC];

    /** What each is called, in either language. */
    public const NAMES = [self::JSON2 => 'JSON-2', self::JSONRPC => 'JSON-RPC', self::XMLRPC => 'XML-RPC'];

    /** The protocol used when nobody has chosen and nothing has been detected. */
    public const DEFAULT = self::JSON2;

    /** Chosen by detection, and re-detected when the server changes. */
    public const AUTOMATIC = 'automatic';

    /** Chosen by the owner, and left alone by detection. */
    public const MANUAL = 'manual';

    /** @var list<string> */
    public const MODES = [self::AUTOMATIC, self::MANUAL];

    /**
     * The first Odoo series each protocol exists in.
     *
     * Not a guess: `/json/2/` was introduced in Odoo 19 and is absent from 18 and earlier, which is
     * why pointing this platform at an Odoo 16 server produced a 404 on every call. The one release
     * before 19 that has it is the online one of 18.4, by Odoo's published source. `/jsonrpc` has
     * been there since Odoo 8 and `/xmlrpc/2/` since Odoo 8 as well — both long before any series
     * this platform is likely to meet, which is why they are floored at the oldest series offered
     * rather than at their true first version.
     *
     * @var array<string, float>
     */
    public const SINCE = [
        self::JSON2 => 18.4,
        self::JSONRPC => 8.0,
        self::XMLRPC => 8.0,
    ];

    /**
     * The series an owner may choose from, oldest first.
     *
     * The owner asked for "Odoo 14 through 20.1 and future versions". The list is what the screen
     * offers; it is not a claim that any of them is tested, which is `ServerIdentity::VERIFIED`'s
     * business and is said separately and plainly. A series beyond this list is accepted when the
     * server reports it — "and future versions" — because refusing to record what a server said
     * about itself would be worse than recording something untested.
     *
     * @var list<string>
     */
    public const SERIES = [
        '14.0', '15.0', '16.0', '17.0', '18.0', '19.0', '20.0', '20.1',
    ];

    /**
     * What a connection must carry for this protocol to authenticate at all.
     *
     * Read by the validator and by both screens, so an owner switching protocol is asked for the
     * two extra fields rather than finding out from three hundred failed datasets.
     *
     * @return list<string>
     */
    public static function requires(string $protocol): array
    {
        return match ($protocol) {
            // The key alone. It is a Bearer token and it names its own user and database.
            self::JSON2 => ['api_key'],
            // `execute_kw(db, uid, password, ...)`: the database is the first argument and the uid
            // comes from authenticating a named login. None of the three is optional.
            self::JSONRPC, self::XMLRPC => ['api_key', 'database_name', 'auth_login'],
            default => ['api_key'],
        };
    }

    /** Whether this protocol can speak to a server of this series at all. */
    public static function existsIn(string $protocol, ?string $series): bool
    {
        if ($series === null || ! array_key_exists($protocol, self::SINCE)) {
            // An unknown series is not a refusal. Nobody has established what this server is, and
            // declaring the protocol unavailable on that basis would be inventing a finding.
            return true;
        }

        return (float) $series >= self::SINCE[$protocol];
    }

    /**
     * What is wrong with pairing this protocol with this series, in machine-readable form.
     *
     * A *warning*, not a refusal, except where the endpoint provably does not exist. The owner
     * asked for "clear warnings when the manually selected version or protocol is incompatible",
     * and the difference matters: an untested pairing may well work and this platform has no right
     * to say it will not, while JSON-2 against Odoo 16 is a 404 by construction.
     *
     * @return list<string>
     */
    public static function problemsWith(string $protocol, ?string $series): array
    {
        $problems = [];

        if (! in_array($protocol, self::ALL, true)) {
            return ['unknown:protocol'];
        }

        if (! self::existsIn($protocol, $series)) {
            // The hard one. `/json/2/` is not present before Odoo 19, so this pairing answers 404
            // to every call this platform makes.
            $problems[] = 'the_endpoint_does_not_exist_in_this_series:'.$protocol.':'.$series;
        }

        if ($series !== null && ! in_array($series, ServerIdentity::VERIFIED[$protocol] ?? [], true)) {
            // §10: "Do not claim support for an untested version." Said out loud rather than
            // silently allowed, and allowed rather than silently refused.
            $problems[] = 'this_pairing_is_not_one_this_platform_has_been_tested_against';
        }

        return $problems;
    }

    /**
     * What stands against how this account is set up, by what its server says of itself.
     *
     * What was typed counts only where the server has not said. Where both are known and differ, that is
     * said too: Odoo was upgraded or somebody mistyped, and only a person can tell which.
     *
     * @return list<string>
     */
    public static function problemsOf(OdooConnection $connection): array
    {
        $said = $connection->server_series;
        $typed = $connection->configured_series;
        $protocol = $connection->protocol ?? self::DEFAULT;

        return array_values(array_filter([
            self::existsIn($protocol, $said ?? $typed) ? null : 'the_endpoint_does_not_exist_in_this_series:'.$protocol.':'.($said ?? $typed),
            $said === null || $typed === null || $said === $typed ? null : 'the_version_typed_is_not_the_one_the_server_says:'.$typed.':'.$said,
        ]));
    }

    /**
     * What this account signs in with, by the protocol it speaks. Where its server says it does not have
     * that one, it can only be read over an older one, so what those need is what is missing. A version
     * that was typed does not count here: a mistyped one must not hold up an account that is being read.
     *
     * @return list<string>
     */
    public static function signsInWith(OdooConnection $connection): array
    {
        $protocol = $connection->protocol ?? self::DEFAULT;

        return self::requires(
            self::existsIn($protocol, $connection->server_series) ? $protocol : self::JSONRPC,
        );
    }

    /** Whether a pairing is refused outright rather than merely untested. */
    public static function isImpossible(string $protocol, ?string $series): bool
    {
        foreach (self::problemsWith($protocol, $series) as $problem) {
            if (str_starts_with($problem, 'the_endpoint_does_not_exist_in_this_series')
                || $problem === 'unknown:protocol') {
                return true;
            }
        }

        return false;
    }

    /** The protocols worth trying against a server of this series, in detection order. */
    public static function candidatesFor(?string $series): array
    {
        return array_values(array_filter(
            self::ALL,
            static fn (string $protocol): bool => self::existsIn($protocol, $series),
        ));
    }
}
