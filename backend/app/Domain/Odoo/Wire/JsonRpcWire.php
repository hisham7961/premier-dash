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
 * Odoo's JSON-RPC endpoint: `POST /jsonrpc`, present since Odoo 8.
 *
 * The protocol every Odoo this platform is likely to meet actually has — which is the point. The
 * owner's second message asks for JSON-2, JSON-RPC and XML-RPC, with real adapters behind each,
 * because *"do not assume that every Odoo installation uses JSON-2"*: `/json/2/` arrived in Odoo
 * 19, and against 18 and earlier it answers 404 to every call this platform makes.
 *
 * ## The envelope, and what it hides
 *
 * A JSON-RPC reply is `{"jsonrpc": "2.0", "id": …, "result": …}` on success and
 * `{"jsonrpc": "2.0", "id": …, "error": {...}}` on failure — **both at HTTP 200**. That is the
 * trap this file exists to avoid: an access error, a missing model, a wrong database and a
 * perfectly good field map all arrive as a 200, and a reader that took `$body['result'] ?? []`
 * would turn every one of those refusals into an empty answer. It is the same mistake that cost
 * the owner a week on JSON-2, in the shape this protocol offers it, so `result()` refuses a body
 * with an `error` member before it looks for a result and refuses a body with neither.
 *
 * ## Authentication is a round trip, and the database is not optional
 *
 * `execute_kw(db, uid, password, model, method, args, kwargs)` takes the database as its first
 * argument and a numeric uid as its second. The uid comes from
 * `common.authenticate(db, login, password)`, so this protocol needs three things where JSON-2
 * needs one: the database name, a login, and the key. {@see OdooProtocol::requires()} is what the
 * screen and the validator read, so an owner switching to this protocol is asked for the two extra
 * fields rather than finding out from thirty failed datasets.
 *
 * The round trip itself is described here and performed by `OdooClient`, so it passes the host
 * guard, the pinned addresses and the breaker exactly as a data call does.
 *
 * ## Positional arguments
 *
 * `execute_kw` is positional: `args` is a list and `kwargs` a map. JSON-2 takes a single object,
 * so the payloads this platform builds are maps, and {@see self::split()} turns one into the pair
 * this protocol wants — per method, by name, rather than by guessing from the keys. A guess would
 * put a domain where a field list belongs and read the wrong records without failing.
 */
final class JsonRpcWire implements OdooWire
{
    public function protocol(): string
    {
        return OdooProtocol::JSONRPC;
    }

    public function url(OdooConnection $connection, string $model, string $method): string
    {
        // One endpoint for every model and method: the model and the method travel in the body.
        return rtrim($connection->base_url, '/').'/jsonrpc';
    }

    /** @return array<string, string> */
    public function headers(OdooConnection $connection, string $apiKey): array
    {
        /*
         * No Authorization header. This protocol authenticates inside the body, and sending a
         * Bearer key beside it would put the key in a second place for no benefit — Odoo ignores
         * it, and a proxy or an access log in front of Odoo would not.
         */
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'PremierDashboard/1.0 (+read-only integration)',
        ];
    }

    /**
     * `execute_kw`, with the uid the client established.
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
        [$args, $kwargs] = self::split($method, $payload);

        return [
            'jsonrpc' => '2.0',
            'method' => 'call',
            // Fixed rather than random: this platform sends one request at a time per client and
            // never matches a reply by id, so a random one would be noise in a log and nothing more.
            'id' => 1,
            'params' => [
                'service' => 'object',
                'method' => 'execute_kw',
                'args' => [
                    (string) $connection->database_name,
                    $uid ?? 0,
                    $apiKey,
                    $model,
                    $method,
                    $args,
                    $kwargs,
                ],
            ],
        ];
    }

    /**
     * `common.authenticate(db, login, password)`.
     *
     * @return array{url: string, headers: array<string, string>, body: array<string, mixed>}
     */
    public function authentication(OdooConnection $connection, string $apiKey): array
    {
        return [
            'url' => rtrim($connection->base_url, '/').'/jsonrpc',
            'headers' => $this->headers($connection, $apiKey),
            'body' => [
                'jsonrpc' => '2.0',
                'method' => 'call',
                'id' => 1,
                'params' => [
                    'service' => 'common',
                    'method' => 'authenticate',
                    'args' => [
                        (string) $connection->database_name,
                        (string) $connection->auth_login,
                        $apiKey,
                        // The client context. Empty: Odoo accepts it and this platform has nothing
                        // to say about the session it is opening.
                        new \stdClass,
                    ],
                ],
            ],
        ];
    }

    public function uidFrom(Response $response): ?int
    {
        $body = $response->json();

        if (! is_array($body)) {
            return null;
        }

        /*
         * Odoo answers `false` for a credential it does not accept, and `false` is a perfectly
         * valid JSON-RPC *result*. So the check is for an integer, not for truthiness: `(int)
         * false` is 0 and 0 is a real uid in Odoo (the superuser in some versions), and reading
         * one as the other would authenticate a refused account as root.
         */
        $result = $body['result'] ?? null;

        return is_int($result) && $result > 0 ? $result : null;
    }

    public function result(Response $response, string $model, string $method): mixed
    {
        $body = $response->json();
        $status = $response->status();

        if (! is_array($body)) {
            // A 200 whose body is not JSON. A proxy, a load balancer or a maintenance page, and
            // reading it as an empty result is the mistake this whole file is written against.
            throw new OdooUnavailableException(
                "Odoo answered {$model}.{$method} over JSON-RPC with {$status} and a body that is not JSON, so "
                .'something other than Odoo answered — a proxy, a load balancer or a maintenance page. '
                .'Nothing was read.',
                [
                    ...OdooErrorDiagnostics::diagnose($model, $method, $status, $response->body()),
                    'category' => 'server_unavailable',
                ],
            );
        }

        /*
         * The error member, before the result member. A JSON-RPC refusal is an HTTP 200, so this
         * is the branch that stops an access error, a missing model or a wrong database becoming
         * an empty field map — the same failure the owner lived with on JSON-2, in this protocol's
         * clothing.
         */
        if (isset($body['error'])) {
            $error = is_array($body['error']) ? $body['error'] : [];
            $data = is_array($error['data'] ?? null) ? $error['data'] : [];

            $message = OdooErrorDiagnostics::sanitise((string) (
                $data['message'] ?? $error['message'] ?? 'Odoo refused the request and said nothing readable.'
            ));
            $exception = (string) ($data['name'] ?? '');

            if (str_contains(mb_strtolower($message), 'access denied')
                || str_contains(mb_strtolower($message), 'access error')
                || str_contains($exception, 'AccessError')
                || str_contains($exception, 'AccessDenied')) {
                throw new OdooPermissionException(
                    "Odoo denied access on {$model}.{$method}: {$message}",
                    ['model' => $model, 'method' => $method, 'protocol' => OdooProtocol::JSONRPC],
                );
            }

            throw new OdooException(
                "Odoo error on {$model}.{$method}: {$message}",
                'odoo_error',
                ['model' => $model, 'method' => $method, 'protocol' => OdooProtocol::JSONRPC],
            );
        }

        if (! array_key_exists('result', $body)) {
            /*
             * Neither a result nor an error. A JSON-RPC server answers one or the other, so this
             * is something else wearing the shape — and inventing an empty result for it is how a
             * connection reads nothing and reports no reason.
             */
            throw new OdooRequestException(
                "Odoo answered {$model}.{$method} over JSON-RPC with neither a result nor an error. A JSON-RPC "
                .'reply carries one or the other, so what answered is not speaking this protocol. Nothing was read.',
                'not_a_jsonrpc_reply',
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => 'not_a_jsonrpc_reply', 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        return $body['result'];
    }

    /**
     * Turn one payload map into `execute_kw`'s positional args and keyword args.
     *
     * Per method and by name. `execute_kw` is positional — `search_read(domain)` with the fields
     * as a keyword, `read(ids, fields)` with both positional — and a generic rule that put the
     * keys in whatever order they happened to arrive would send a field list where a domain
     * belongs. Odoo would not refuse that: `search_read` with a domain of `['id', 'name']` is a
     * malformed domain, but `read` with its arguments the wrong way round reads the wrong records
     * and answers cheerfully.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: list<mixed>, 1: array<string, mixed>}
     */
    public static function split(string $method, array $payload): array
    {
        $kwargs = $payload;
        $take = static function (string $key) use (&$kwargs): mixed {
            $value = $kwargs[$key] ?? null;
            unset($kwargs[$key]);

            return $value;
        };

        return match ($method) {
            // `search_read(domain)` — fields, limit, offset and order are keywords.
            'search_read', 'search_count', 'search' => [[$take('domain') ?? []], $kwargs],
            // `read(ids, fields)` — both positional, in that order.
            'read' => [[$take('ids') ?? [], $take('fields') ?? []], $kwargs],
            // `fields_get(allfields, attributes)`.
            'fields_get' => [[$take('allfields') ?? [], $take('attributes') ?? []], $kwargs],
            // `read_group(domain, fields, groupby)` — three positional.
            'read_group' => [[$take('domain') ?? [], $take('fields') ?? [], $take('groupby') ?? []], $kwargs],
            // `formatted_read_group(domain, groupby, aggregates)`.
            'formatted_read_group' => [[$take('domain') ?? [], $take('groupby') ?? [], $take('aggregates') ?? []], $kwargs],
            // `check_access_rights(operation)`.
            'check_access_rights' => [[$take('operation') ?? 'read'], $kwargs],
            // `has_access(operation)` is asked of records, and `execute_kw` takes their ids first. None is
            // the question about the whole model.
            'has_access' => [[[], $take('operation') ?? 'read'], $kwargs],
            /*
             * Anything else keeps its map as keywords and sends no positional arguments. Not a
             * guess: a method this table does not name is one nobody has established the argument
             * order of, and inventing one is how the wrong records get read without an error.
             */
            default => [[], $kwargs],
        };
    }
}
