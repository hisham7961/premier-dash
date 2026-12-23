<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Wire;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\ServerIdentity;
use App\Models\OdooConnection;
use Illuminate\Http\Client\Response;

/**
 * How an Odoo is asked which release it is.
 *
 * It says so to whoever asks, before anybody signs in, because its own pages need to know. Nothing about
 * the account goes with the question: no key, no login and no name of a database. So the answer is there
 * for an account whose key does not work yet, and for one that speaks a protocol the server lacks.
 *
 * Like a protocol, this describes a request and reads a reply. The client sends it.
 */
final class VersionQuestion
{
    /** What of an answer is kept. It comes from outside and is shown on a page. */
    private const WORD = '/^[\w.~+ -]{1,64}$/u';

    /**
     * Where to ask, in this order, until one address answers.
     *
     * A null body is a plain GET. The two last are for a server whose pages are closed to the outside
     * and whose interface is open.
     *
     * @return list<array{url: string, headers: array<string, string>, body: array<string, mixed>|string|null}>
     */
    public static function askedOf(OdooConnection $connection): array
    {
        $at = static fn (string $path): string => rtrim((string) $connection->base_url, '/').$path;
        $call = static fn (array|object $params): array => ['jsonrpc' => '2.0', 'method' => 'call', 'id' => 1, 'params' => $params];
        // Told by its kind of content. The key each of the two would take is not asked for, so none is given.
        $json = (new JsonRpcWire)->headers($connection, '');
        $xml = (new XmlRpcWire)->headers($connection, '');

        return [
            // Every release from 14.0 to 20.1 answers here.
            ['url' => $at('/web/webclient/version_info'), 'headers' => $json, 'body' => $call(new \stdClass)],
            // From 19.0 on, and the address Odoo's own source names for this question since.
            ['url' => $at('/web/version'), 'headers' => ['Accept' => $json['Accept'], 'User-Agent' => $json['User-Agent']], 'body' => null],
            ['url' => $at('/jsonrpc'), 'headers' => $json, 'body' => $call(['service' => 'common', 'method' => 'version', 'args' => []])],
            ['url' => $at('/xmlrpc/2/common'), 'headers' => $xml, 'body' => XmlRpcWire::request('version', [])],
        ];
    }

    /**
     * What the reply says, or null where it is no answer to the question.
     *
     * @return array{server_version: ?string, server_version_info: list<int|string>|null, server_serie: ?string}|null
     */
    public static function read(Response $response): ?array
    {
        if ($response->status() !== 200) {
            return null;
        }

        $said = $response->json();

        if (is_array($said) && array_key_exists('result', $said)) {
            $said = $said['result'];
        }

        if ($said === null) {
            try {
                $said = XmlRpcWire::readResponse($response->body());
            } catch (OdooException) {
                return null;
            }
        }

        if (! is_array($said)) {
            return null;
        }

        $parts = $said['server_version_info'] ?? $said['version_info'] ?? null;
        $parts = is_array($parts) ? array_slice(array_values(array_filter(
            $parts,
            static fn (mixed $part): bool => is_int($part) || $part === '' || self::word($part) !== null,
        )), 0, 6) : null;

        $version = [
            // Odoo's own page writes both. "version" alone is a word any program has.
            'server_version' => self::word($said['server_version'] ?? ($parts !== null ? $said['version'] ?? null : null)),
            'server_version_info' => $parts,
            // The first two parts are the release, and that is how Odoo writes it down itself.
            'server_serie' => self::word($said['server_serie'] ?? null)
                ?? ($parts !== null && count($parts) > 1 ? $parts[0].'.'.$parts[1] : null),
        ];

        // Another program behind the address may well answer with a map of its own.
        return ServerIdentity::readSeries($version)['series'] === null ? null : $version;
    }

    private static function word(mixed $said): ?string
    {
        return is_string($said) && preg_match(self::WORD, $said) === 1 ? $said : null;
    }
}
