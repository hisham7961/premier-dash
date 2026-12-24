<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Wire\XmlRpcWire;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/**
 * An Odoo of one release that answers over the wire, in the words of the protocol it is asked in.
 *
 * What it holds and which fields it has is {@see TableOdooProvider}. This is what stands in front of it: the
 * addresses, the signing in, the envelope and the form of a refusal. It was written from Odoo's published
 * source and stands for no server anybody has met.
 */
final class InventedOdoo
{
    public const LOGIN = 'reader@example.test';

    public const DATABASE = 'books';

    /** @var list<string> the addresses it was asked at */
    public array $asked = [];

    /** What it answers to everything instead, while something is wrong with it. */
    public ?Closure $trouble = null;

    /**
     * @param  array<string, list<array<string, mixed>>>  $tables
     * @param  list<string>  $ways  the protocols it lets through
     */
    public function __construct(public readonly string $release, public array $tables, private readonly array $ways) {}

    /** @param  array<string, self>  $servers  by their host. Everything else is a request that should not have been made */
    public static function answering(array $servers): void
    {
        Http::preventStrayRequests();
        Http::fake(static fn (Request $request): ?PromiseInterface => ($servers[(string) parse_url($request->url(), PHP_URL_HOST)] ?? null)?->answer($request));
    }

    /** No two of them have the same, so a key that went to another account's server is refused there. */
    public function key(): string
    {
        return 'an-invented-key-of-'.$this->release;
    }

    private function answer(Request $request): PromiseInterface
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $this->asked[] = $path;

        if ($this->trouble !== null) {
            return ($this->trouble)($request);
        }

        [$major] = explode('.', $this->release);

        return match (true) {
            $path === '/web/webclient/version_info' => self::inAnEnvelope(['result' => ['server_version' => $this->release, 'server_version_info' => [(int) $major, 0, 0, 'final', 0, ''], 'server_serie' => $this->release]]),
            str_starts_with($path, '/json/2/') && in_array('json2', $this->ways, true) => $this->overJson2($request, explode('/', $path)),
            $path === '/jsonrpc' && in_array('jsonrpc', $this->ways, true) => $this->overJsonRpc($request->data()['params']),
            str_starts_with($path, '/xmlrpc/2/') && in_array('xmlrpc', $this->ways, true) => $this->overXmlRpc($request->body()),
            default => Http::response('<html>Not Found</html>', 404, ['Content-Type' => 'text/html']),
        };
    }

    /** @param  list<string>  $path */
    private function overJson2(Request $request, array $path): PromiseInterface
    {
        if ($request->header('Authorization') !== ['Bearer '.$this->key()]) {
            return Http::response(['name' => 'werkzeug.exceptions.Unauthorized', 'message' => 'Invalid apikey'], 401);
        }

        try {
            return Http::response((string) json_encode($this->said($path[3], $path[4], $request->data())), 200, ['Content-Type' => 'application/json']);
        } catch (OdooException $refusal) {
            return Http::response(
                ['name' => $refusal instanceof OdooPermissionException ? 'odoo.exceptions.AccessError' : 'builtins.ValueError', 'message' => $refusal->getMessage()],
                match (true) {
                    $refusal instanceof OdooPermissionException => 403,
                    str_contains($refusal->getMessage(), "doesn't exist") => 404,
                    default => 500,
                },
            );
        }
    }

    /** @param  array{service: string, method: string, args: list<mixed>}  $asked */
    private function overJsonRpc(array $asked): PromiseInterface
    {
        try {
            return self::inAnEnvelope(['result' => $this->asOldProtocolsDo($asked['service'] === 'common', $asked['args'])]);
        } catch (OdooException $refusal) {
            return self::inAnEnvelope(['error' => ['code' => 200, 'message' => 'Odoo Server Error', 'data' => [
                'name' => $refusal instanceof OdooPermissionException ? 'odoo.exceptions.AccessError' : 'builtins.ValueError', 'message' => $refusal->getMessage(),
            ]]]);
        }
    }

    private function overXmlRpc(string $body): PromiseInterface
    {
        $call = simplexml_load_string($body);
        $args = array_map(self::plain(...), iterator_to_array($call->params->param, false));

        try {
            $sent = XmlRpcWire::request('x', [$this->asOldProtocolsDo((string) $call->methodName === 'authenticate', $args)]);
            $answer = '<methodResponse>'.str_replace('</methodCall>', '', substr($sent, (int) strpos($sent, '<params>'))).'</methodResponse>';
        } catch (OdooException $refusal) {
            $answer = '<methodResponse><fault><value><struct><member><name>faultCode</name><value><int>'.($refusal instanceof OdooPermissionException ? 4 : 1).'</int></value></member>'
                .'<member><name>faultString</name><value><string>'.htmlspecialchars($refusal->getMessage(), ENT_XML1).'</string></value></member></struct></value></fault></methodResponse>';
        }

        return Http::response('<?xml version="1.0"?>'.$answer, 200, ['Content-Type' => 'text/xml']);
    }

    /** @param  list<mixed>  $args */
    private function asOldProtocolsDo(bool $signsIn, array $args): mixed
    {
        if ($signsIn) {
            return array_slice($args, 0, 3) === [self::DATABASE, self::LOGIN, $this->key()] ? 7 : false;
        }

        [$database, $user, $key, $model, $method, $given, $named] = $args;

        if ([$database, $user, $key] !== [self::DATABASE, 7, $this->key()]) {
            throw new OdooPermissionException('Access Denied');
        }

        return $this->said($model, $method, [...$named, ...match ($method) {
            'search_read', 'search_count' => ['domain' => $given[0]],
            'check_access_rights' => ['operation' => $given[0]],
            'has_access' => ['operation' => $given[1]],
            default => [],
        }]);
    }

    /** @param  array<string, mixed>  $asked */
    private function said(string $model, string $method, array $asked): mixed
    {
        $holds = new TableOdooProvider($this->tables, pageSize: 200, release: $this->release);

        return match ($method) {
            'fields_get' => self::kinds($model, $holds->fieldsGet($model)),
            'search_count' => $holds->searchCount($model, $asked['domain']),
            'search_read' => array_map(
                // As Odoo: what was asked for and the number, and nothing beside it.
                static fn (array $record): array => array_intersect_key($record, array_flip(['id', ...$asked['fields']])),
                $holds->searchRead($model, $asked['domain'], $asked['fields'], (int) ($asked['offset'] ?? 0), (int) ($asked['limit'] ?? 200), ['order' => $asked['order'] ?? ''])->records,
            ),
            'check_access_rights' => $asked['operation'] === 'read',
            'has_access' => version_compare($this->release, '18.0', '>=') ? $asked['operation'] === 'read'
                : throw new OdooException("The method 'has_access' does not exist on the model '{$model}'"),
            default => throw new OdooException("The method '{$method}' does not exist on the model '{$model}'"),
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>>
     */
    private static function kinds(string $model, array $fields): array
    {
        foreach (array_keys($fields) as $field) {
            $fields[$field]['type'] = match (true) {
                $field === 'write_date' => 'datetime',
                $model === 'account.account' && $field === 'company_ids' => 'many2many',
                str_ends_with($field, '_id') => 'many2one',
                default => $fields[$field]['type'],
            };
        }

        return $fields;
    }

    /** @param  array<string, mixed>  $says */
    private static function inAnEnvelope(array $says): PromiseInterface
    {
        return Http::response(['jsonrpc' => '2.0', 'id' => 1] + $says);
    }

    private static function plain(SimpleXMLElement $holder): mixed
    {
        $value = $holder->getName() === 'param' ? $holder->value : $holder;
        $is = $value->children()[0] ?? null;

        return match ($is?->getName()) {
            null, 'string', 'dateTime.iso8601' => (string) ($is ?? $value),
            'int', 'i4' => (int) $is,
            'double' => (float) $is,
            'boolean' => (string) $is === '1',
            'nil' => null,
            'array' => array_map(self::plain(...), iterator_to_array($is->data->value ?? [], false)),
            'struct' => array_reduce(iterator_to_array($is->member, false), static fn (array $all, SimpleXMLElement $member): array => [...$all, (string) $member->name => self::plain($member->value)], []),
        };
    }
}
