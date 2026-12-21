<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Wire;

use App\Models\OdooConnection;
use Illuminate\Http\Client\Response;

/**
 * How one request is put on the wire, and how one reply is read off it — V4's P2.
 *
 * The owner's report: *"do not assume that every Odoo installation uses JSON-2"*, and *"do not
 * implement cosmetic dropdowns without implementing the underlying adapters"*. This is the seam
 * those adapters hang on.
 *
 * ## What a wire is responsible for, and what it is emphatically not
 *
 * A wire decides three things: the URL, the headers and body of a request, and how to read a
 * successful reply. That is all. Everything that makes a call *safe* stays in `OdooClient` and is
 * passed through by every protocol without exception:
 *
 * - the read-only method allowlist, and the body scan that catches a mutating method smuggled into
 *   a payload;
 * - the model registry;
 * - the circuit breaker;
 * - the SSRF host guard, with the addresses it judged pinned onto the request;
 * - the per-account host approval;
 * - `allow_redirects = false`, and the reading of any redirect that does arrive;
 * - the retry loop and its classification of what may be retried.
 *
 * A wire that could reach past those would make "add a protocol" mean "re-establish every
 * guarantee", which is how a second protocol becomes a second set of holes. `WireBoundaryTest`
 * holds this from the other side: no wire sends anything.
 *
 * ## Authentication differs, and that is the interesting part
 *
 * JSON-2 carries a Bearer key on every request and needs no round trip. JSON-RPC and XML-RPC
 * authenticate once — `common.authenticate(db, login, password)` — and carry the numeric uid it
 * returns on every later call. So a wire may ask for that round trip, and the client performs it
 * through the same guarded path rather than letting the wire open a socket of its own.
 */
interface OdooWire
{
    /** Which of `OdooProtocol`'s this is. */
    public function protocol(): string;

    /** Where this request goes. Judged by the host guard before anything is sent. */
    public function url(OdooConnection $connection, string $model, string $method): string;

    /**
     * The headers for a data request.
     *
     * @return array<string, string>
     */
    public function headers(OdooConnection $connection, string $apiKey): array;

    /**
     * The body for a data request, already shaped for this protocol.
     *
     * `$uid` is what {@see self::authentication()} produced, or null for a protocol that needs
     * none. An array is sent as JSON; a string is sent as a raw body, which is what XML-RPC needs.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|string
     */
    public function body(
        OdooConnection $connection,
        string $apiKey,
        string $model,
        string $method,
        array $payload,
        ?int $uid,
    ): array|string;

    /**
     * The round trip that establishes a uid, or null where the protocol needs none.
     *
     * Returned as a description rather than performed, so the client sends it through the same
     * host guard, the same pinning and the same breaker as everything else.
     *
     * @return array{url: string, headers: array<string, string>, body: array<string, mixed>|string}|null
     */
    public function authentication(OdooConnection $connection, string $apiKey): ?array;

    /**
     * Read the uid out of the authentication reply, or null if it did not authenticate.
     *
     * Null rather than an exception: the client turns it into the one sentence an owner can act
     * on, and a wire raising its own would make the message depend on which protocol was chosen.
     */
    public function uidFrom(Response $response): ?int;

    /**
     * Read the result out of a successful reply, or throw if the body is not what it should be.
     *
     * This is where a protocol's own error shape is caught: a JSON-RPC envelope carrying an
     * `error` member is an HTTP 200, and reading it as a result is how a refusal becomes an empty
     * field map. The redirect, the 4xx and the 5xx are the client's business and never reach here.
     */
    public function result(Response $response, string $model, string $method): mixed;
}
