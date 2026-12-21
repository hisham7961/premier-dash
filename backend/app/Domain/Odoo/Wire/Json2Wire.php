<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Wire;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Exceptions\OdooUnavailableException;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Models\OdooConnection;
use Illuminate\Http\Client\Response;

/**
 * Odoo 19's JSON-2 External API: `POST /json/2/{model}/{method}`.
 *
 * The protocol this platform was written against, and the one every account spoke before P2 gave
 * the owner a choice. Nothing in it changes here: the URL, the Bearer header, the optional
 * database header and the reading of a reply are exactly what `OdooClient` did inline, moved out
 * so that a second protocol is a second class rather than a second branch in a method that also
 * holds the SSRF guard and the circuit breaker.
 *
 * ## What makes this protocol distinctive, and dangerous to read loosely
 *
 * The body of the reply **is** the result. There is no envelope and no `result` key, so there is
 * nothing in a well-formed answer that says "this is a well-formed answer" — which is why
 * `$response->json()` returning `null` for a login page was read as an empty field map for a week.
 * Every shape a non-answer can take is therefore refused by name below: a non-JSON body, a
 * JSON-RPC envelope from the other endpoint, and an `error` member.
 *
 * Authentication is one Bearer key and no round trip. The key belongs to one user in one database,
 * which is why a key minted on another database authenticates nothing here and Odoo Online says so
 * with a redirect to its login page.
 */
final class Json2Wire implements OdooWire
{
    public function protocol(): string
    {
        return OdooProtocol::JSON2;
    }

    public function url(OdooConnection $connection, string $model, string $method): string
    {
        return rtrim($connection->base_url, '/')."/json/2/{$model}/{$method}";
    }

    /** @return array<string, string> */
    public function headers(OdooConnection $connection, string $apiKey): array
    {
        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            // Generic client name: never identifies the owner, their company or their email.
            'User-Agent' => 'PremierDashboard/1.0 (+read-only integration)',
        ];

        if (filled($connection->database_name)) {
            // Optional on JSON-2 and sent when it is set: a single-database server ignores it, and
            // a server with several needs it to know which one is meant.
            $headers['X-Odoo-Database'] = $connection->database_name;
        }

        return $headers;
    }

    /**
     * The payload, unchanged. JSON-2 takes the method's own arguments as the body.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function body(
        OdooConnection $connection,
        string $apiKey,
        string $model,
        string $method,
        array $payload,
        ?int $uid,
    ): array {
        return $payload;
    }

    /** None. A Bearer key authenticates each request on its own. */
    public function authentication(OdooConnection $connection, string $apiKey): ?array
    {
        return null;
    }

    public function uidFrom(Response $response): ?int
    {
        return null;
    }

    public function result(Response $response, string $model, string $method): mixed
    {
        $status = $response->status();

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
}
