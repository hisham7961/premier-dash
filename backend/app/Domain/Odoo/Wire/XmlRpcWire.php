<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Wire;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Models\OdooConnection;
use Illuminate\Http\Client\Response;

/**
 * Odoo's XML-RPC endpoints: `POST /xmlrpc/2/common` and `POST /xmlrpc/2/object`.
 *
 * The oldest and most universal of the three, present in every Odoo version this platform might
 * meet, and the one to reach for when a server answers neither of the others. Same credentials as
 * JSON-RPC — database, login, key — and the same `execute_kw` underneath; what differs is XML on
 * the wire instead of JSON.
 *
 * ## Why this is written by hand and not with `ext-xmlrpc`
 *
 * `xmlrpc_encode_request` was removed from PHP in 8.0 and the PECL replacement is not something a
 * deployment should need. More to the point, the encoder here refuses what it cannot represent
 * rather than coercing it: `xmlrpc_encode` turns an unrepresentable value into something, and
 * "something" sent to an accounting system is worse than a refusal. Every value this platform
 * sends to Odoo is a string, an integer, a boolean, a float or a list or map of those, and
 * anything else is a bug in the caller that should surface as one.
 *
 * ## Reading a reply
 *
 * XML-RPC answers a `<methodResponse>` carrying either `<params>` or `<fault>`, **both at HTTP
 * 200** — the same trap JSON-RPC sets, in angle brackets. A fault is read as a refusal and never
 * as an empty answer, which is the mistake that cost the owner a week on JSON-2.
 *
 * Parsed with `libxml` with entity loading left off and the document given no DTD: an XML parser
 * pointed at a reply from a server you do not control is an XXE waiting to happen, and this one is
 * pointed at a reply from a server the owner configured but a proxy may have replaced.
 */
final class XmlRpcWire implements OdooWire
{
    public function protocol(): string
    {
        return OdooProtocol::XMLRPC;
    }

    public function url(OdooConnection $connection, string $model, string $method): string
    {
        return rtrim($connection->base_url, '/').'/xmlrpc/2/object';
    }

    /** @return array<string, string> */
    public function headers(OdooConnection $connection, string $apiKey): array
    {
        return [
            'Content-Type' => 'text/xml',
            'Accept' => 'text/xml',
            'User-Agent' => 'PremierDashboard/1.0 (+read-only integration)',
        ];
    }

    /**
     * `execute_kw(db, uid, password, model, method, args, kwargs)` as an XML document.
     *
     * @param  array<string, mixed>  $payload
     */
    public function body(
        OdooConnection $connection,
        string $apiKey,
        string $model,
        string $method,
        array $payload,
        ?int $uid,
    ): string {
        [$args, $kwargs] = JsonRpcWire::split($method, $payload);

        return self::request('execute_kw', [
            (string) $connection->database_name,
            $uid ?? 0,
            $apiKey,
            $model,
            $method,
            $args,
            $kwargs,
        ]);
    }

    /**
     * `common.authenticate(db, login, password, {})` against `/xmlrpc/2/common`.
     *
     * @return array{url: string, headers: array<string, string>, body: string}
     */
    public function authentication(OdooConnection $connection, string $apiKey): array
    {
        return [
            // A different path from the data calls, which is why the client asks the host guard
            // again rather than reusing the answer it got for the other one.
            'url' => rtrim($connection->base_url, '/').'/xmlrpc/2/common',
            'headers' => $this->headers($connection, $apiKey),
            'body' => self::request('authenticate', [
                (string) $connection->database_name,
                (string) $connection->auth_login,
                $apiKey,
                [],
            ]),
        ];
    }

    public function uidFrom(Response $response): ?int
    {
        try {
            $value = self::readResponse($response->body());
        } catch (OdooException) {
            // A fault on the authentication call is a refused credential, and the client turns a
            // null into the sentence an owner can act on.
            return null;
        }

        // Odoo answers `false` for a credential it does not accept. `false` is a valid XML-RPC
        // value, so the check is for an integer: reading `false` as `0` would authenticate a
        // refused account as uid zero.
        return is_int($value) && $value > 0 ? $value : null;
    }

    public function result(Response $response, string $model, string $method): mixed
    {
        /*
         * `readResponse` builds the whole sentence, including what was asked. Re-wrapping its
         * exception here would mean taking a message off an exception and putting it in another,
         * and `ReadOnlyGuaranteeTest` refuses that pattern across this codebase for a good reason:
         * every such hop is a place where a message that had not been through the redactor can be
         * kept. One message, built once, from parts that were sanitised where they were read.
         */
        return self::readResponse($response->body(), $model, $method, $response->status());
    }

    // ------------------------------------------------------------------ encoding

    /**
     * One `<methodCall>` document.
     *
     * @param  list<mixed>  $params
     */
    public static function request(string $method, array $params): string
    {
        $body = '<?xml version="1.0"?><methodCall><methodName>'
            .htmlspecialchars($method, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</methodName><params>';

        foreach ($params as $param) {
            $body .= '<param>'.self::value($param).'</param>';
        }

        return $body.'</params></methodCall>';
    }

    /**
     * One XML-RPC `<value>`.
     *
     * Refuses what it cannot represent. An encoder that coerced an object into a string would send
     * `"Object"` where a domain belongs, and Odoo would read it as a malformed domain or, worse,
     * as an empty one — which reads every record in the model.
     */
    private static function value(mixed $value): string
    {
        if (is_bool($value)) {
            return '<value><boolean>'.($value ? '1' : '0').'</boolean></value>';
        }

        if (is_int($value)) {
            return '<value><int>'.$value.'</int></value>';
        }

        if (is_float($value)) {
            // Fixed notation: `1.0E-5` is not a valid XML-RPC double and Odoo reads it as zero.
            return '<value><double>'.rtrim(rtrim(sprintf('%.10F', $value), '0'), '.').'</double></value>';
        }

        if (is_string($value)) {
            return '<value><string>'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</string></value>';
        }

        if ($value === null) {
            // Odoo's Python side reads `<boolean>0</boolean>` as `False`, which is what it uses
            // for an absent value everywhere. `<nil/>` is an extension not every version accepts.
            return '<value><boolean>0</boolean></value>';
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                $items = '';

                foreach ($value as $item) {
                    $items .= self::value($item);
                }

                return '<value><array><data>'.$items.'</data></array></value>';
            }

            $members = '';

            foreach ($value as $name => $item) {
                $members .= '<member><name>'
                    .htmlspecialchars((string) $name, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                    .'</name>'.self::value($item).'</member>';
            }

            return '<value><struct>'.$members.'</struct></value>';
        }

        if ($value instanceof \stdClass) {
            return '<value><struct></struct></value>';
        }

        throw new OdooRequestException(
            'This platform will not send a value of type '.get_debug_type($value).' to Odoo over XML-RPC. '
            .'Coercing it would put something unintended where an argument belongs.',
            'unencodable_argument',
            ['category' => 'unencodable_argument', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
        );
    }

    // ------------------------------------------------------------------ decoding

    /**
     * Read a `<methodResponse>`, or throw what its `<fault>` says.
     *
     * Entity loading is left off and the document is parsed with `LIBXML_NONET`: a reply from a
     * server this platform does not control is an XXE waiting to happen, and the server it is
     * pointed at may well have a proxy in front of it answering instead.
     */
    public static function readResponse(
        string $xml,
        string $model = 'the request',
        string $method = '',
        int $status = 200,
    ): mixed {
        $asked = $method === '' ? $model : $model.'.'.$method;

        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string(
                $xml,
                \SimpleXMLElement::class,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($document === false) {
            throw new OdooRequestException(
                "Odoo answered {$asked} over XML-RPC with a body that is not XML, so what answered is not "
                .'speaking this protocol. Nothing was read.',
                'not_an_xmlrpc_reply',
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => self::notAReply($xml), 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        /*
         * And the root element, checked by name. libxml parses a maintenance page into a perfectly
         * good `<html>` document rather than failing, so "it parsed" is not "it is an XML-RPC
         * reply" — and the difference decides whether the owner is told their server is down or
         * that their request was malformed.
         */
        if ($document->getName() !== 'methodResponse') {
            throw new OdooRequestException(
                "Odoo answered {$asked} with a reply that is not XML-RPC: its root element is <"
                .$document->getName().'> rather than <methodResponse>, so what answered is not speaking this '
                .'protocol. Nothing was read.',
                'not_an_xmlrpc_reply',
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => self::notAReply($xml), 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        if (isset($document->fault)) {
            $fault = self::read($document->fault->value);
            $message = OdooErrorDiagnostics::sanitise(
                is_array($fault) ? (string) ($fault['faultString'] ?? 'Odoo refused the request.') : (string) $fault
            );

            if (str_contains(mb_strtolower($message), 'access denied')
                || str_contains(mb_strtolower($message), 'access error')) {
                throw new OdooPermissionException(
                    "Odoo denied access on {$asked}: {$message}",
                    ['model' => $model, 'method' => $method, 'protocol' => OdooProtocol::XMLRPC],
                );
            }

            throw new OdooException(
                "Odoo error on {$asked}: {$message}",
                'odoo_error',
                ['model' => $model, 'method' => $method, 'protocol' => OdooProtocol::XMLRPC],
            );
        }

        if (! isset($document->params->param->value)) {
            throw new OdooRequestException(
                "Odoo answered {$asked} with neither a result nor a fault, which an XML-RPC reply always "
                .'carries one of. Nothing was read.',
                'not_an_xmlrpc_reply',
                [
                    'model' => $model, 'method' => $method, 'http_status' => $status,
                    'category' => 'not_an_xmlrpc_reply', 'retry' => OdooErrorDiagnostics::DETERMINISTIC,
                ],
            );
        }

        return self::read($document->params->param->value);
    }

    /** A web page means that something stands in front of Odoo, and says nothing about the protocol. */
    private static function notAReply(string $body): string
    {
        return preg_match('/^\s*(<\?xml[^>]*>\s*)?<(!doctype\s+html|html)\b/i', $body) === 1 ? 'server_unavailable' : 'not_an_xmlrpc_reply';
    }

    /** One `<value>`, as PHP. */
    private static function read(\SimpleXMLElement $value): mixed
    {
        foreach ($value->children() as $name => $child) {
            return match ((string) $name) {
                'int', 'i4', 'i8' => (int) (string) $child,
                'boolean' => ((string) $child) === '1',
                'double' => (float) (string) $child,
                'string' => (string) $child,
                'dateTime.iso8601' => (string) $child,
                'base64' => base64_decode((string) $child, true) ?: '',
                'nil' => null,
                'array' => self::readArray($child),
                'struct' => self::readStruct($child),
                // A type this platform does not know. Returned as its text rather than guessed at,
                // and never as null: null is "Odoo said nothing", which would be a different claim.
                default => (string) $child,
            };
        }

        // `<value>text</value>` with no type child is a string, per the XML-RPC specification.
        return (string) $value;
    }

    /** @return list<mixed> */
    private static function readArray(\SimpleXMLElement $array): array
    {
        $items = [];

        foreach ($array->data->value ?? [] as $item) {
            $items[] = self::read($item);
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private static function readStruct(\SimpleXMLElement $struct): array
    {
        $members = [];

        foreach ($struct->member ?? [] as $member) {
            $members[(string) $member->name] = self::read($member->value);
        }

        return $members;
    }
}
