<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Exceptions\OdooAuthenticationException;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooNotConfiguredException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRateLimitException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\Exceptions\OdooUnavailableException;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Odoo\Support\RedirectDestination;
use App\Domain\Odoo\Wire\Json2Wire;
use App\Domain\Odoo\Wire\OdooWire;
use App\Domain\Odoo\Wire\VersionQuestion;
use App\Domain\Support\Redactor;
use App\Domain\Support\WayOut;
use App\Models\OdooConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * Transport for the Odoo 19 JSON-2 External API.
 *
 *   POST {base}/json/2/{model}/{method}
 *   Authorization: Bearer <api key>
 *   Content-Type: application/json
 *   X-Odoo-Database: <db>            (sent only when the connection specifies one)
 *
 * The body is the method's keyword arguments, e.g.
 *   {"domain": [], "fields": ["id","name"], "limit": 200, "offset": 0}
 *
 * This class owns: the read-only allowlist check, the SSRF guard, timeouts, retries with
 * exponential back-off and jitter, error classification, the circuit breaker, and
 * structured logging with credentials redacted. It knows nothing about business models.
 */
final class OdooClient
{
    private int $apiCallCount = 0;

    /**
     * The uid this account authenticated as, for the protocols that need one.
     *
     * Held on the client rather than cached across requests on purpose: a client is built per
     * account per job, so one authentication serves a whole sync pass and no uid outlives the
     * credentials it was obtained with. A key revoked mid-run fails the next call rather than
     * being honoured from a cache.
     */
    private ?int $uid = null;

    /** Whether Odoo has answered a question that takes the account's key, since this client was made. */
    private bool $letIn = false;

    private HostGuard $hostGuard;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly OdooConnection $connection,
        private readonly CircuitBreaker $breaker,
        HostGuard $hostGuard,
        /*
         * How this account speaks. Defaults to JSON-2, which is what every account spoke before
         * the owner could choose, so a caller that does not care is unchanged.
         */
        private readonly OdooWire $wire = new Json2Wire,
    ) {
        // For this account: an address inside that was opened for it counts here and nowhere else.
        $this->hostGuard = $hostGuard->forAccount($connection);
    }

    public function apiCallCount(): int
    {
        return $this->apiCallCount;
    }

    public function resetApiCallCount(): void
    {
        $this->apiCallCount = 0;
    }

    public function letIn(): bool
    {
        return $this->letIn;
    }

    /**
     * Execute one read-only call against a model.
     *
     * @param  array<string, mixed>  $payload
     * @return mixed decoded JSON result
     */
    public function call(string $model, string $method, array $payload = []): mixed
    {
        // Layer 1 — method allowlist. Nothing below this line runs for a mutating method. That
        // this line is here, and not only that the allowlist is right, is asserted by
        // ReadOnlyGuaranteeTest::the_client_itself_refuses_a_mutating_method_and_sends_nothing;
        // until that existed, deleting this line left the whole suite green.
        MethodAllowlist::assertAllowed($model, $method);
        // Layer 2 — model registry. Checked here rather than only in the provider's data
        // methods, because the documents present it as a layer every call passes through and
        // it was not one: the version probe and the access check both reached models the
        // registry had never heard of.
        ModelRegistry::assertRegistered($model);
        // Layer 3 — body scan. Held in the transport, not only as a rule, by
        // ReadOnlyGuaranteeTest::the_client_itself_refuses_a_mutating_method_smuggled_into_the_body_and_sends_nothing.
        MethodAllowlist::assertBodyIsClean($model, $method, $payload);

        $this->breaker->assertClosed();

        $apiKey = $this->connection->plainApiKey();

        if ($apiKey === null || $apiKey === '') {
            throw new OdooNotConfiguredException(
                'No Odoo API key is configured. Add one on the Odoo connection page of Administration.'
            );
        }

        $url = $this->endpoint($model, $method);

        // What this server may reach at all: scheme, port, allowlist, and the address the host
        // resolves to right now, so a host that has since been repointed into the private range
        // is refused on this request and not only when it was saved.
        //
        // The addresses it judged come back, and the request below is pinned to them. Without
        // that, the guard resolves the name, judges the answer, and then hands the **name** to
        // the HTTP client — which resolves it again. A record that changes between those two
        // lookups passes the check and reaches the address the check would have refused, which
        // is the rebinding this guard's own docblock promises is refused. `HostResolver` states
        // the principle and the Legal fetcher has always pinned; this path had not.
        $pinned = $this->hostGuard->assertSafe($url);

        // And then, separately: was this host approved for *this* account? The allowlist is one
        // deployment-wide variable, so without this a host added for one connection is reachable
        // by every connection. Checked per request, like the DNS check and for the same reason:
        // a revocation that only took effect at the next save would not be a revocation.
        HostApprovals::assertApproved($this->connection, $url);

        /*
         * JSON-RPC and XML-RPC authenticate once and carry a numeric uid on every later call, so
         * the round trip happens here — after every guard above has passed, and through the same
         * `dispatch()` as the data request, so it meets the same timeouts, the same refusal to
         * follow a redirect and the same pinned addresses. A protocol that authenticated through a
         * socket of its own would be a second way out of this process.
         *
         * Once per client. A client is built per account per job, so one authentication serves a
         * sync pass and no uid outlives the credentials it was obtained with.
         */
        $this->authenticateIfNeeded($apiKey, $pinned);

        $attempt = 0;
        $maxAttempts = max(1, $this->connection->max_retries + 1);
        $lastException = null;

        while ($attempt < $maxAttempts) {
            $attempt++;
            $startedAt = microtime(true);

            try {
                if ($attempt > 1) {
                    // Asked again after the wait: what was closed meanwhile is not asked a second time.
                    $pinned = $this->hostGuard->assertSafe($url);
                    HostApprovals::assertApproved($this->connection, $url);
                }

                $response = $this->send($url, $apiKey, $model, $method, $payload, $pinned);
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

                $this->apiCallCount++;
                $result = $this->interpret($response, $model, $method, $durationMs, $attempt);

                $this->breaker->recordSuccess();
                $this->letIn = true;

                return $result;
            } catch (OdooException $e) {
                $lastException = $e;

                if (! $e->retryable || $attempt >= $maxAttempts) {
                    // Auth/permission/forbidden failures are not circuit-breaker material:
                    // retrying will not help, but neither should one bad call trip the breaker
                    // for everybody. Only transport-class failures count.
                    if ($e->retryable) {
                        $this->breaker->recordFailure();
                    }

                    throw $e;
                }

                $this->breaker->recordFailure();
                $this->sleepBeforeRetry($attempt, $e);
            }
        }

        throw $lastException ?? new OdooUnavailableException('Odoo call failed without a recorded cause.');
    }

    /**
     * Which release this server says it is, asked of it before anybody signs in.
     *
     * The guards of every request stand before each of these, and each address is judged for itself. The
     * key, the login and the name of the database stay here. A refusal, or a page that is not an answer,
     * means the next address. A server that does not answer at all is not asked again: the account's next
     * question will say so, and say why. For the same reason nothing here counts against the breaker.
     *
     * @return array{server_version: ?string, server_version_info: list<int|string>|null, server_serie: ?string}|null
     */
    public function serverVersion(): ?array
    {
        $this->breaker->assertClosed();

        foreach (VersionQuestion::askedOf($this->connection) as $question) {
            $pinned = $this->hostGuard->assertSafe($question['url']);
            HostApprovals::assertApproved($this->connection, $question['url']);

            $startedAt = microtime(true);
            $response = $this->dispatch($question['url'], $question['headers'], $question['body'], $pinned);

            $this->apiCallCount++;
            $this->logCall('server', 'version', $response->status(), (int) round((microtime(true) - $startedAt) * 1000), 1);

            if (($said = VersionQuestion::read($response)) !== null) {
                return $said;
            }
        }

        return null;
    }

    /**
     * What answers at an address inside that was approved and is not open yet, for its test.
     *
     * The one request that goes there before it is open, and it carries nothing of the account's: which
     * release a server is, is asked of it without the key, the login or the name of the database. The
     * certificate is checked like that of every other request, so an answer of another machine at the same
     * address is no answer.
     *
     * @return array{version: array{server_version: ?string, server_version_info: list<int|string>|null, server_serie: ?string}|null, stats: array<string, mixed>}
     */
    public function answersPrivately(): array
    {
        $guard = $this->hostGuard;
        $this->hostGuard = $guard->forAccount($this->connection, onTrial: true);
        $stats = [];

        try {
            foreach (VersionQuestion::askedOf($this->connection) as $question) {
                $pinned = $this->hostGuard->assertSafe($question['url']);
                $response = $this->dispatch($question['url'], $question['headers'], $question['body'], $pinned, [CURLOPT_CERTINFO => true]);
                $stats = $response->handlerStats() ?: $stats;
                $this->apiCallCount++;

                if (($said = VersionQuestion::read($response)) !== null) {
                    return ['version' => $said, 'stats' => $stats];
                }
            }
        } finally {
            $this->hostGuard = $guard;
        }

        return ['version' => null, 'stats' => $stats];
    }

    /**
     * Establish the uid this account authenticates as, where the protocol needs one.
     *
     * A refusal here is an authentication failure and is reported as one, not as "nothing was
     * read": an owner whose login or database is wrong needs to be told that, and a uid of `false`
     * — which is what Odoo answers for a bad credential over both RPC protocols — is exactly that
     * answer rather than a transport fault.
     *
     * @param  list<string>  $pinned
     */
    private function authenticateIfNeeded(string $apiKey, array $pinned): void
    {
        if ($this->uid !== null) {
            return;
        }

        $request = $this->wire->authentication($this->connection, $apiKey);

        if ($request === null) {
            return;
        }

        // The authentication endpoint is a different path on the same host, and the host guard
        // judged the host rather than the path — but it is asked again, because the guard's answer
        // is about one URL and quietly reusing it for another is how a second path escapes it.
        $this->hostGuard->assertSafe($request['url']);
        HostApprovals::assertApproved($this->connection, $request['url']);

        $response = $this->dispatch($request['url'], $request['headers'], $request['body'], $pinned);

        if ($response->status() >= 300) {
            // A redirect or an error on the authentication call. Read exactly as it would be on a
            // data call, so "Odoo sent me to its database selector" says the same thing here.
            $this->interpret($response, 'common', 'authenticate', 0, 1);
        }

        // Read before the login is, because Odoo reports both by not signing anybody in: an owner told
        // that the login was refused would go on correcting a login that was right.
        if (OdooErrorDiagnostics::saysNoSuchDatabase($response->body())) {
            throw new OdooRequestException(
                'Odoo answered, and has no database of the name this account sends. Nobody was signed in and '
                .'nothing was read. Correct the database name on this account.',
                'database_unknown',
                [
                    'model' => 'common', 'method' => 'authenticate',
                    'protocol' => $this->wire->protocol(),
                    'category' => 'database_unknown', 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        $uid = $this->wire->uidFrom($response);

        if ($uid === null || $uid <= 0) {
            // Nobody was signed in, and it was not always Odoo that said so: a maintenance page and a
            // server that speaks another protocol identify no user either, and correcting the login
            // of a server that is down helps nobody. The wire says what came back.
            try {
                $this->wire->result($response, 'common', 'authenticate');
            } catch (OdooPermissionException) {
                // The refusal, in the words of an error. It is told below like any other.
            }

            throw new OdooAuthenticationException(
                'Odoo refused this account\'s login. Over '.$this->wire->protocol().' it authenticates with the '
                .'database name, a login and the key together, and it answered that the three of them do not '
                .'identify a user. Check the database name and the login on this account; the key alone is not '
                .'enough for this protocol.',
                [
                    'model' => 'common', 'method' => 'authenticate',
                    'protocol' => $this->wire->protocol(),
                    'category' => 'auth',
                ],
            );
        }

        $this->uid = $uid;
    }

    /** Which protocol this client speaks, for the provider and for anything that records it. */
    public function protocol(): string
    {
        return $this->wire->protocol();
    }

    private function endpoint(string $model, string $method): string
    {
        return $this->wire->url($this->connection, $model, $method);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $pinned  the addresses the guard judged, for `CURLOPT_RESOLVE`
     */
    private function send(
        string $url,
        string $apiKey,
        string $model,
        string $method,
        array $payload,
        array $pinned = [],
    ): Response {
        $headers = $this->wire->headers($this->connection, $apiKey);
        $body = $this->wire->body($this->connection, $apiKey, $model, $method, $payload, $this->uid);

        return $this->dispatch($url, $headers, $body, $pinned);
    }

    /**
     * Put one request on the wire, with every guard already applied by the caller.
     *
     * Shared by the data request and by the authentication round trip JSON-RPC and XML-RPC need,
     * so the second goes through the same timeouts, the same refusal to follow a redirect and the
     * same address pinning as the first. A protocol that authenticated through a socket of its own
     * would be a second way out of this process, which is the thing the host guard exists to stop.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>|string|null  $body  null is a plain GET, which only the version is asked by
     * @param  list<string>  $pinned  the addresses the guard judged, for `CURLOPT_RESOLVE`
     * @param  array<int, mixed>  $also  more of cURL's options
     */
    private function dispatch(string $url, array $headers, array|string|null $body, array $pinned = [], array $also = []): Response
    {
        try {
            $request = $this->http
                ->withHeaders($headers)
                ->timeout($this->connection->timeout_seconds)
                ->connectTimeout(min(10, $this->connection->timeout_seconds))
                ->withOptions([
                    // A redirect could leave the allowlisted host.
                    'allow_redirects' => false,
                    // Straight there, or by the operator's own way out, which is asked for the address.
                    'proxy' => WayOut::to($pinned),
                    // The authorities every browser knows, or the certificate this one address is known by.
                    'verify' => $this->hostGuard->checkedAgainst(),
                    // Pinned to the addresses the guard judged, so this request reaches the one
                    // that was examined rather than whatever the name resolves to now. Empty
                    // where there is nothing to pin — DNS checking off, or a literal address.
                    //
                    // Under `curl`, which is where Guzzle takes cURL options and where the Legal
                    // fetcher puts the same entry. NOT spread into the array above: `CURLOPT_*`
                    // are integer constants and array unpacking renumbers integer keys, so the
                    // option would silently become `0` and pin nothing.
                    'curl' => HostGuard::pinnedTo($url, $pinned),
                ]);

            if ($also !== []) {
                $request = $request->withOptions(['curl' => HostGuard::pinnedTo($url, $pinned) + $also]);
            }

            if ($body === null) {
                return $request->get($url);
            }

            /*
             * A string body goes as it stands. XML-RPC's body is an XML document, and handing it
             * to `post()` as an array would send a JSON object to an endpoint that answers only
             * XML — a 400 from Odoo and an owner told their key was wrong.
             */
            return is_string($body)
                ? $request->withBody($body, $headers['Content-Type'] ?? 'text/xml')->post($url)
                : $request->post($url, $body);
        } catch (ConnectionException $e) {
            // Guzzle raises one exception for every failure below the HTTP conversation, and the
            // cause survives only in its message. Reading it apart is what lets a name that does
            // not resolve be reported as a typo in the address rather than as a slow server — and
            // what stops a permanent fault being retried once per dataset, thirty times over.
            // Redacted first and classified from the redacted form, not from the raw message.
            // The cause survives redaction — cURL's "error N:" marker is not a credential — so
            // nothing is gained by holding the raw text, and `ReadOnlyGuaranteeTest` is right that
            // holding it at all is how one eventually reaches a log.
            $message = Redactor::string($e->getMessage());

            throw new OdooTransportException(
                'Could not reach Odoo: '.$message,
                OdooTransportException::classify($message),
                ['url' => $this->safeUrlForLog($url)],
                $e,
            );
        }
    }

    private function interpret(Response $response, string $model, string $method, int $durationMs, int $attempt): mixed
    {
        $status = $response->status();

        $this->logCall($model, $method, $status, $durationMs, $attempt);

        if ($status === 401) {
            throw new OdooAuthenticationException(
                'Odoo rejected the API key (401). The key may be expired, revoked, or for another database.',
                ['model' => $model, 'method' => $method],
            );
        }

        if ($status === 403) {
            // The sentence follows the diagnosis, not the status.
            //
            // One fixed sentence was composed for every 403 — "grant read access to that model"
            // — and Odoo raises a 403 for a refusal about the COMPANY as readily as for one
            // about the model. One company removed from the integration user after the mirror
            // was populated makes every company-scoped read fail, and the owner was sent to
            // Administration → Access Rights for something that lives in Settings → Users →
            // Allowed Companies.
            $diagnosis = OdooErrorDiagnostics::diagnose($model, $method, $status, $response->body());

            throw new OdooPermissionException(
                $diagnosis['category'] === 'company_scope'
                    ? "Odoo refused this read because of which COMPANIES the integration user may see, not because of {$model} (403). "
                        .'In Odoo, open Settings, then Users & Companies, then Users, select the integration user, and make sure every '
                        .'company this platform mirrors is in its Allowed Companies.'
                    : "The Odoo integration user is not allowed to read {$model} (403). "
                        .'Grant read access to that model, or disable the module in Administration.',
                $diagnosis,
            );
        }

        if ($status === 404) {
            /*
             * A 404 is read off the BODY, not off the status alone.
             *
             * Odoo's JSON-2 dispatcher serialises the exception into the body. A 404 whose
             * body IS that JSON is Odoo saying something — the dispatcher has no such model,
             * or the record asked for is gone. A 404 whose body is an HTML error page is a
             * proxy, a mistyped base URL, a rejected `X-Odoo-Database` header or a reverse
             * proxy with no route: Odoo itself never got to answer.
             *
             * All three used to arrive here as `category: not_found`, which
             * CapabilityDiscovery stores as "this model is not installed on the Odoo
             * database". So one wrong character in a URL presented the owner with an Odoo that
             * has no accounting, no stock, no sales and no subscriptions, every step reporting
             * `skipped` rather than failed, and `SubscriptionSource::assess()` reporting a
             * question that was never asked as a definite ABSENT.
             *
             * `diagnose()` already reads the body: a non-JSON body carries no
             * `odoo_exception` and is classified transient.
             */
            $diagnosis = OdooErrorDiagnostics::diagnose($model, $method, $status, $response->body());

            if ($diagnosis['odoo_exception'] === null) {
                throw new OdooUnavailableException(
                    "Odoo did not answer at the address configured for this connection (404 on {$model}.{$method}). "
                    .'Check the server URL and the database name on the Odoo connection page of Administration. '
                    .'This says nothing about whether the model is installed.',
                    [...$diagnosis, 'category' => 'endpoint_missing', 'retry' => OdooErrorDiagnostics::TRANSIENT],
                );
            }

            if ($diagnosis['odoo_exception'] === 'odoo.exceptions.MissingError') {
                // A record that is gone, which says nothing about the model. Marking the
                // capability unavailable for it would disable the whole feature because one
                // row was deleted between a read and a follow-up.
                throw new OdooRequestException(
                    self::summarise($diagnosis),
                    'record_missing',
                    [...$diagnosis, 'category' => 'record_missing'],
                );
            }

            // Odoo's own dispatcher, in its own words, has no such model.
            throw new OdooPermissionException(
                "Odoo has no endpoint for {$model}.{$method} (404). The model may not be installed.",
                [...$diagnosis, 'category' => 'not_found'],
            );
        }

        /*
         * A redirect is not a result, and this is the branch whose absence cost the owner a week.
         *
         * `allow_redirects` is false above — deliberately, because following one could leave the
         * allowlisted host — so a 3xx arrives here as the response. Nothing below 400 was handled,
         * so it fell through to the success path, `$response->json()` on a redirect body answered
         * `null`, and every caller turned that null into an answer: `searchCount` into **0**,
         * `searchRead` into an **empty page**, `fieldsGet` into an **empty field map**. The owner's
         * second account then reported *"Odoo returned no field definitions for account.move"* on
         * all thirty-three models while the connection test said *"Connected. 0 company(ies)
         * visible"* and marked the account **healthy** — one missing branch, every symptom.
         *
         * Odoo Online answers a request it will not authenticate with exactly this: a redirect to
         * the login page. So the most likely meaning is that the key is not accepted for this
         * database — and a proxy in front of Odoo is the other, which is why the sentence names
         * both rather than picking one.
         *
         * Permanent, not transient: a login page does not become a field map by being asked again.
         */
        if ($status >= 300 && $status < 400) {
            /*
             * And WHERE it tried to send us, because that is the whole diagnosis.
             *
             * "A redirect, so probably the key" is true and not actionable. Odoo redirects to its
             * login page when it knows the database and will not authenticate the request, to its
             * database selector when it does not know which database to use, and a proxy in front
             * of it redirects somewhere else entirely. Those are three different things to go and
             * fix, and the `Location` header is what tells them apart.
             *
             * Sanitised before it is stored or shown: a login redirect routinely carries the
             * original URL in `?redirect=`, a database selector can carry a database name, and an
             * SSO portal can carry a token. {@see RedirectDestination} keeps the scheme, host and
             * path and drops the rest.
             */
            $destination = RedirectDestination::read(
                $response->header('Location'),
                (string) (parse_url($this->connection->base_url ?? '', PHP_URL_HOST) ?: ''),
            );

            throw new OdooRequestException(
                $destination->explain($model, $method, $status),
                $destination->kind,
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => $destination->kind,
                    'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                    // Kept apart from the sentence so a client can act on the shape rather than
                    // parse prose, and so the Arabic reads as Arabic rather than as a translation
                    // with a URL glued on.
                    'redirect_to' => $destination->sanitised,
                    'redirect_host' => $destination->host,
                    'redirect_path' => $destination->path,
                    'message_ar' => $destination->explainAr($model, $method, $status),
                ],
            );
        }

        if ($status === 429) {
            throw new OdooRateLimitException(
                'Odoo rate limited the integration (429). Backing off.',
                [
                    'model' => $model, 'method' => $method, 'http_status' => 429,
                    'retry' => OdooErrorDiagnostics::TRANSIENT,
                    'retry_after' => $response->header('Retry-After'),
                ],
            );
        }

        if ($status >= 400) {
            // JSON-2 answers an ORM error — an invalid field above all — with a 500 and the
            // serialised exception. That is a statement about the request, not an outage, and
            // it is told apart here so it is neither retried in a loop nor allowed to trip the
            // breaker for every other model. The raw body, and with it Odoo's traceback, is
            // never kept: only the sanitised diagnosis is.
            $diagnosis = OdooErrorDiagnostics::diagnose($model, $method, $status, $response->body());
            $summary = self::summarise($diagnosis);

            if ($diagnosis['retry'] === OdooErrorDiagnostics::TRANSIENT) {
                throw new OdooUnavailableException($summary, $diagnosis);
            }

            throw new OdooRequestException($summary, $diagnosis['category'], $diagnosis);
        }

        /*
         * Everything above is the same for every protocol: a redirect is a redirect, a 401 is a
         * 401, and a 500 is a 500 whatever shape the body would have had. What a *successful* body
         * means is the protocol's own business — JSON-2's body is the result, JSON-RPC's is an
         * envelope that can carry an error at HTTP 200, and XML-RPC's is XML — so the reading of
         * it is the wire's, and only the reading of it.
         */
        return $this->wire->result($response, $model, $method);
    }

    /**
     * One readable line from a diagnosis: what was asked, how Odoo answered, and the field.
     *
     * @param  array<string, mixed>  $d
     */
    public static function summarise(array $d): string
    {
        $line = "Odoo returned {$d['http_status']} for {$d['model']}.{$d['method']}";

        if ($d['odoo_exception'] !== null) {
            $line .= " ({$d['odoo_exception']})";
        }

        if ($d['odoo_message'] !== null && $d['odoo_message'] !== '') {
            $line .= ': '.$d['odoo_message'];
        }

        if ($d['field'] !== null) {
            $line .= " [field: {$d['field']}]";
        }

        return $line.($d['retry'] === OdooErrorDiagnostics::DETERMINISTIC
            ? ' — this request will fail the same way until it is corrected; it is not retried automatically.'
            : ' — temporary; it will be retried.');
    }

    private function sleepBeforeRetry(int $attempt, OdooException $e): void
    {
        // Exponential back-off with full jitter: 0.5s, 1s, 2s, 4s … capped at 20s.
        $base = min(20_000, (int) (500 * (2 ** ($attempt - 1))));
        $delayMicroseconds = random_int(0, $base) * 1000;

        if ($e instanceof OdooRateLimitException) {
            $retryAfter = (int) ($e->context['retry_after'] ?? 0);

            if ($retryAfter > 0) {
                $delayMicroseconds = min($retryAfter, 60) * 1_000_000;
            }
        }

        usleep($delayMicroseconds);
    }

    private function logCall(string $model, string $method, int $status, int $durationMs, int $attempt): void
    {
        Log::channel(config('odoo.log_channel', 'stack'))->info('odoo.call', [
            'connection_id' => $this->connection->id,
            'model' => $model,
            'method' => $method,
            'status' => $status,
            'duration_ms' => $durationMs,
            'attempt' => $attempt,
            // Deliberately no headers, no payload, no key: see Redactor.
        ]);
    }

    private function safeUrlForLog(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '?').($parts['path'] ?? '');
    }
}
