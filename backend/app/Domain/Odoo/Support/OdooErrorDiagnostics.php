<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Support\Redactor;

/**
 * Turns an Odoo JSON-2 error response into a safe, structured diagnosis.
 *
 * Odoo 19's JSON-2 dispatcher (`odoo/http.py`, `Json2Dispatcher.handle_error`) answers every
 * exception with a JSON body built by `serialize_exception`:
 *
 *     {"name": "builtins.ValueError",
 *      "message": "Invalid field 'mobile' on 'res.partner'",
 *      "arguments": [...], "context": {}, "debug": "Traceback (most recent call last): ..."}
 *
 * and a status taken from the exception: `UserError` subclasses carry their own
 * (AccessError 403, MissingError 404, LockError 409, UserError/ValidationError 422), and
 * everything else — including the ORM's `ValueError("Invalid field ...")` — is a 500.
 *
 * So a 500 from JSON-2 is usually NOT an outage. An invalid field in `fields`, a domain leaf
 * on a field the model no longer has, or a bad `order` are deterministic: sending the same
 * request again gets the same 500, every time. Retrying them only trips the circuit breaker
 * for every other model. This class tells the two apart.
 *
 * What it never passes on: the `debug` traceback, the `arguments` and `context` members (any
 * of which can carry record values), and any quoted literal in the message that is not
 * shaped like a field or model name. The message is kept short and run through the Redactor.
 */
final class OdooErrorDiagnostics
{
    /** Deterministic: the request itself is wrong for this database. Retrying cannot help. */
    public const DETERMINISTIC = 'deterministic';

    /** Transient: the server or the network failed. The same request may succeed later. */
    public const TRANSIENT = 'transient';

    /** Exception types that describe the request, not the server's health. */
    private const DETERMINISTIC_TYPES = [
        'builtins.ValueError', 'builtins.KeyError', 'builtins.TypeError',
        'builtins.AttributeError', 'builtins.AssertionError', 'builtins.NotImplementedError',
        'odoo.exceptions.UserError', 'odoo.exceptions.ValidationError',
        'odoo.exceptions.AccessError', 'odoo.exceptions.AccessDenied',
        'odoo.exceptions.MissingError', 'odoo.exceptions.RedirectWarning',
        'werkzeug.exceptions.BadRequest', 'werkzeug.exceptions.NotFound',
        'werkzeug.exceptions.UnprocessableEntity',
    ];

    /** Exception types that describe the server's state at that moment. */
    private const TRANSIENT_TYPES = [
        'psycopg2.OperationalError', 'psycopg2.errors.SerializationFailure',
        'psycopg2.errors.LockNotAvailable', 'psycopg2.errors.QueryCanceled',
        'psycopg2.errors.DeadlockDetected', 'psycopg2.errors.AdminShutdown',
        'odoo.exceptions.LockError', 'odoo.exceptions.ConcurrencyError',
        'builtins.MemoryError', 'builtins.TimeoutError', 'builtins.ConnectionError',
        'werkzeug.exceptions.ServiceUnavailable', 'werkzeug.exceptions.GatewayTimeout',
        'werkzeug.exceptions.BadGateway', 'werkzeug.exceptions.TooManyRequests',
    ];

    private const MAX_MESSAGE = 300;

    /**
     * @return array{
     *     model: string, method: string, http_status: int, odoo_exception: ?string,
     *     odoo_message: ?string, field: ?string, category: string, retry: string,
     * }
     */
    public static function diagnose(string $model, string $method, int $status, string $body): array
    {
        $decoded = json_decode($body, true);
        $type = null;
        $message = null;

        if (is_array($decoded)) {
            // JSON-2 answers with the serialised exception at the top level; some proxies and
            // older JSON-RPC shapes nest it under `error` / `error.data`.
            $error = $decoded;

            if (isset($decoded['error']) && is_array($decoded['error'])) {
                $error = $decoded['error']['data'] ?? $decoded['error'];
                $message = is_string($decoded['error']['message'] ?? null) ? $decoded['error']['message'] : null;
            }

            $type = is_string($error['name'] ?? null) ? $error['name'] : null;
            $message = is_string($error['message'] ?? null) ? $error['message'] : $message;
        }

        $field = $message !== null ? self::fieldFrom($message, $model) : null;
        [$category, $retry] = self::classify($status, $type, $message, is_array($decoded));

        return [
            'model' => $model,
            'method' => $method,
            'http_status' => $status,
            'odoo_exception' => $type !== null ? self::cleanType($type) : null,
            'odoo_message' => $message !== null ? self::sanitise($message) : null,
            'field' => $field,
            'category' => $category,
            'retry' => $retry,
        ];
    }

    /**
     * The field an "Invalid field" message names, if it names one.
     *
     * Odoo 19 phrases it several ways depending on where the check fires:
     *   search_read/read fields:  Invalid field 'mobile' on 'res.partner'
     *   fields_get / web_read:    Invalid field 'mobile' on model 'res.partner'
     *   domain leaf:              Invalid field res.partner.mobile in condition (...)
     *   write (never sent here):  Invalid field 'mobile' in 'res.partner'
     */
    public static function fieldFrom(string $message, string $model): ?string
    {
        if (preg_match("/Invalid field (?:name )?'([A-Za-z0-9_.]+)'/", $message, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/Invalid field ([A-Za-z0-9_.]+)/', $message, $m) === 1) {
            $name = $m[1];

            return str_starts_with($name, $model.'.') ? substr($name, strlen($model) + 1) : $name;
        }

        return null;
    }

    /**
     * Whether a refused sign-in is about the name of the database.
     *
     * The older protocols name the database in the sign-in, and Odoo passes on what PostgreSQL said
     * about a name it does not have. The whole reply is looked at because the sentence is the last line
     * of a traceback, which is never kept.
     */
    public static function saysNoSuchDatabase(string $reply): bool
    {
        return preg_match('/\bdatabase\s+(?:\\\\?"|&quot;)[^"&\\\\]{0,120}(?:\\\\?"|&quot;)\s+does not exist/i', $reply) === 1;
    }

    /**
     * Keep the shape of Odoo's message and drop any value that might be business data.
     *
     * Field and model names are identifiers and are what make the message useful, so a quoted
     * token that looks like one is kept. Any other quoted literal — a partner's name in a
     * constraint message, an email in a "wrong value" error — becomes `[value]`. Emails and
     * long digit runs outside quotes are masked as well.
     */
    public static function sanitise(string $message): string
    {
        // First line only: a multi-line message is where tracebacks and record dumps live.
        $message = trim(strtok($message, "\n") ?: '');

        $message = (string) preg_replace_callback(
            "/'([^']*)'|\"([^\"]*)\"/",
            static function (array $m): string {
                $inner = isset($m[2]) && $m[2] !== '' ? $m[2] : $m[1];

                return preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)*$/', $inner) === 1
                    ? "'{$inner}'"
                    : "'[value]'";
            },
            $message,
        );

        $message = (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[email]', $message);
        $message = (string) preg_replace('/\+?\d[\d\s\-]{7,}\d/', '[number]', $message);
        $message = Redactor::string($message);

        return mb_strlen($message) > self::MAX_MESSAGE
            ? mb_substr($message, 0, self::MAX_MESSAGE).'…'
            : $message;
    }

    /**
     * @return array{0: string, 1: string} [category, retry]
     */
    private static function classify(int $status, ?string $type, ?string $message, bool $isJson): array
    {
        if ($type !== null && in_array($type, self::TRANSIENT_TYPES, true)) {
            return ['server_busy', self::TRANSIENT];
        }

        /*
         * Odoo's company-scope AccessError, which is not a statement about the model.
         *
         * `_check_company` and the `allowed_company_ids` guard raise an AccessError at HTTP 403
         * with this wording, and OdooClient composed one fixed sentence for every 403 — "grant
         * read access to that model, or disable the module in Administration". So an owner whose
         * integration user lost one company in Odoo was sent to Settings → Technical → Access
         * Rights for a problem that lives in Settings → Users → Allowed Companies, and every
         * company-scoped read on the account fails until they find it.
         *
         * Checked before the type table, because the type IS `odoo.exceptions.AccessError` and
         * would otherwise be flattened into the generic ORM-error category.
         */
        if ($message !== null && preg_match('/unauthorized or invalid compan|allowed_company_ids/i', $message) === 1) {
            return ['company_scope', self::DETERMINISTIC];
        }

        if ($message !== null && preg_match('/^Invalid field/i', trim($message)) === 1) {
            return ['invalid_field', self::DETERMINISTIC];
        }

        if ($message !== null && preg_match('/Invalid (?:\"order\"|order)/i', $message) === 1) {
            return ['invalid_order', self::DETERMINISTIC];
        }

        if ($message !== null && preg_match('/Domain\(\)|invalid item in domain|malformed domain/i', $message) === 1) {
            return ['invalid_domain', self::DETERMINISTIC];
        }

        if ($type !== null && in_array($type, self::DETERMINISTIC_TYPES, true)) {
            return ['odoo_orm_error', self::DETERMINISTIC];
        }

        if (in_array($status, [502, 503, 504], true) || ! $isJson) {
            // A gateway answered, or the body is not Odoo's JSON at all (an HTML error page
            // from the load balancer in front of Odoo Online). Odoo itself never got to say.
            return ['server_unavailable', self::TRANSIENT];
        }

        // A JSON-2 500 with an exception type we do not know. Odoo did answer, with a
        // reasoned error, so the request is treated as the likely cause: it is not retried in
        // a loop, and the next scheduled cycle tries again.
        return ['odoo_server_error', self::DETERMINISTIC];
    }

    private static function cleanType(string $type): string
    {
        return preg_match('/^[A-Za-z0-9_.]{1,120}$/', $type) === 1 ? $type : 'unknown';
    }
}
