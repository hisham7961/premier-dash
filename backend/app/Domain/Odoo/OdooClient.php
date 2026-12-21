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
use App\Domain\Support\Redactor;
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

    public function __construct(
        private readonly HttpFactory $http,
        private readonly OdooConnection $connection,
        private readonly CircuitBreaker $breaker,
        private readonly HostGuard $hostGuard,
    ) {}

    public function apiCallCount(): int
    {
        return $this->apiCallCount;
    }

    public function resetApiCallCount(): void
    {
        $this->apiCallCount = 0;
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
                'No Odoo API key is configured. Add one in Administration → Odoo connection.'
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

        $attempt = 0;
        $maxAttempts = max(1, $this->connection->max_retries + 1);
        $lastException = null;

        while ($attempt < $maxAttempts) {
            $attempt++;
            $startedAt = microtime(true);

            try {
                $response = $this->send($url, $apiKey, $payload, $pinned);
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

                $this->apiCallCount++;
                $result = $this->interpret($response, $model, $method, $durationMs, $attempt);

                $this->breaker->recordSuccess();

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

    private function endpoint(string $model, string $method): string
    {
        return rtrim($this->connection->base_url, '/')."/json/2/{$model}/{$method}";
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $pinned  the addresses the guard judged, for `CURLOPT_RESOLVE`
     */
    private function send(string $url, string $apiKey, array $payload, array $pinned = []): Response
    {
        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            // Generic client name: never identifies the owner, their company or their email.
            'User-Agent' => 'PremierDashboard/1.0 (+read-only integration)',
        ];

        if (filled($this->connection->database_name)) {
            $headers['X-Odoo-Database'] = $this->connection->database_name;
        }

        try {
            return $this->http
                ->withHeaders($headers)
                ->timeout($this->connection->timeout_seconds)
                ->connectTimeout(min(10, $this->connection->timeout_seconds))
                ->withOptions([
                    // A redirect could leave the allowlisted host.
                    'allow_redirects' => false,
                    // Pinned to the addresses the guard judged, so this request reaches the one
                    // that was examined rather than whatever the name resolves to now. Empty
                    // where there is nothing to pin — DNS checking off, or a literal address.
                    //
                    // Under `curl`, which is where Guzzle takes cURL options and where the Legal
                    // fetcher puts the same entry. NOT spread into the array above: `CURLOPT_*`
                    // are integer constants and array unpacking renumbers integer keys, so the
                    // option would silently become `0` and pin nothing.
                    'curl' => HostGuard::pinnedTo($url, $pinned),
                ])
                ->post($url, $payload);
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
                        .'In Odoo, open Settings → Users & Companies → Users, select the integration user, and make sure every '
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
                    .'Check the server URL and the database name in Administration → Odoo connection. '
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

        $decoded = $response->json();

        /*
         * A 2xx whose body is not JSON is not a result either.
         *
         * A proxy, a load balancer or a maintenance page can answer 200 with HTML, and
         * `$response->json()` answers null for it exactly as it does for a redirect — with the same
         * consequence. `diagnose()` already reads a non-JSON body as `server_unavailable`, which is
         * the right reading: Odoo itself never got to answer. An empty body with a 204 is the one
         * case where null is Odoo's own answer, and no method this platform calls returns one.
         */
        if ($decoded === null && trim($response->body()) !== '') {
            $diagnosis = OdooErrorDiagnostics::diagnose($model, $method, $status, $response->body());

            throw new OdooUnavailableException(
                "Odoo answered {$model}.{$method} with {$status} and a body that is not JSON, so "
                .'something other than Odoo answered — a proxy, a load balancer or a maintenance '
                .'page. Nothing was read.',
                [...$diagnosis, 'category' => 'server_unavailable'],
            );
        }

        /*
         * A JSON-RPC envelope is not a JSON-2 result.
         *
         * This platform posts to `/json/2/{model}/{method}`, whose body IS the result. Odoo's older
         * `/jsonrpc` endpoint answers `{"jsonrpc": "2.0", "id": …, "result": …}` instead, and so do
         * some gateways that translate one for the other. Unwrapped, that envelope reaches
         * `searchRead` as an associative array, which used to fall to a `default => []` arm and
         * become an empty page — a connection that reads nothing and reports no reason, which is
         * the shape of the owner's second account.
         *
         * The repository's own `HostApprovalTest` faked exactly this envelope and passed, because
         * the fabricated empty page hid the disagreement. Diagnosed rather than unwrapped: this
         * platform speaks JSON-2, and quietly accepting the other protocol's shape would hide
         * which endpoint a deployment is actually answering on.
         *
         * The key test is strict — nothing beyond a JSON-RPC envelope's own four keys — so a
         * `fields_get` answer for a model that happens to have a field called `result` is not
         * mistaken for one.
         */
        if (is_array($decoded) && ! array_is_list($decoded) && $decoded !== []
            && array_diff(array_keys($decoded), ['jsonrpc', 'id', 'result', 'error']) === []
            && (isset($decoded['jsonrpc']) || array_key_exists('result', $decoded))) {
            throw new OdooRequestException(
                "Odoo answered {$model}.{$method} with a JSON-RPC envelope rather than a JSON-2 "
                .'result. This platform posts to /json/2/, whose body is the result itself; an '
                .'envelope means the request reached the older /jsonrpc endpoint, or a gateway '
                .'translated it. Nothing was read.',
                'jsonrpc_envelope',
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => 'jsonrpc_envelope', 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        // JSON-2 reports application errors in the body even on a 200 in some deployments.
        // fields_get is skipped: its answer is keyed by field name, and a model may well have a
        // field called `error`.
        if ($method !== 'fields_get' && is_array($decoded) && ! array_is_list($decoded) && isset($decoded['error'])) {
            $error = $decoded['error'];
            $message = is_array($error)
                ? ($error['message'] ?? $error['data']['message'] ?? 'Unknown Odoo error')
                : (string) $error;

            $message = OdooErrorDiagnostics::sanitise((string) $message);

            if (str_contains(strtolower($message), 'access denied') || str_contains(strtolower($message), 'access error')) {
                throw new OdooPermissionException(
                    "Odoo denied access on {$model}.{$method}: {$message}",
                    ['model' => $model, 'method' => $method],
                );
            }

            throw new OdooException(
                "Odoo error on {$model}.{$method}: {$message}",
                'odoo_error',
                ['model' => $model, 'method' => $method],
            );
        }

        return $decoded;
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
