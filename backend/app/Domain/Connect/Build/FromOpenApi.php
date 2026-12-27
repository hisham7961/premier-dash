<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Place;

/**
 * Reads a published description of an interface (OpenAPI 3.0 and 3.1, Swagger 2) by plain rules, without a model and
 * without asking anybody anything: no address in it is opened, and a part that stands elsewhere is not fetched.
 *
 * Taken are questions by GET, and those by POST whose address says that they only look. What creates, changes or
 * removes something is counted and left behind.
 */
final class FromOpenApi
{
    public const MOST_BYTES = 6_000_000;

    private const MOST_QUESTIONS = 5_000;

    private const DEEPEST = 6;

    private const METHODS = ['get', 'post', 'put', 'patch', 'delete', 'head', 'options', 'trace'];

    /** A path by GET whose last step is a deed. Some old interfaces have them. */
    private const A_DEED = '~(?:^|[/_-])(?:create|update|delete|remove|cancel|void|send|pay|transfer|approve|activate|deactivate|archive|publish|upload|insert|import|mutate|write|destroy|set|add|edit)(?:$|[/_-])~i';

    /** @var array<string, array<string, Leaf>> what a schema by name was read as, so a large one is read once */
    private array $read = [];

    private int $steps = 0;

    /** @param  array<string, mixed>  $told */
    private function __construct(private readonly array $told, private readonly Described $out) {}

    /** @throws NotBuilt */
    public static function read(string $text): Described
    {
        strlen($text) <= self::MOST_BYTES || throw NotBuilt::because('too_much');
        $first = ltrim($text, " \t\r\n\u{FEFF}")[0] ?? '';
        $told = $first === '{' || $first === '[' ? Steps::json(ltrim($text, "\u{FEFF}")) : PlainYaml::read($text);
        $version = is_array($told) ? (string) ($told['openapi'] ?? $told['swagger'] ?? '') : '';

        if (! is_array($told) || preg_match('/^(?:3\.[01](?:\.\d+)?|2(?:\.0)?)$/D', $version) !== 1) {
            throw NotBuilt::because('not_a_description');
        }

        $out = new Described;
        // The text itself is kept nowhere, and no line that holds one is: {@see Builder} leaves it out.
        LooksLikeAKey::inText($text) && $out->without('looks_like_a_key');
        $its = new self($told, $out);
        $out->title = mb_substr(self::plain($told['info']['title'] ?? null) ?? '', 0, 120) ?: null;
        $out->version = mb_substr(self::plain($told['info']['version'] ?? null) ?? '', 0, 40) ?: null;
        $version[0] === '2' ? $its->oldHosts() : $its->hosts();
        $its->signsIn();
        $its->questions();

        return $out;
    }

    private function hosts(): void
    {
        foreach (array_slice(array_filter((array) ($this->told['servers'] ?? []), is_array(...)), 0, 20) as $nth => $server) {
            $address = self::plain($server['url'] ?? null) ?? '';

            foreach ((array) ($server['variables'] ?? []) as $name => $one) {
                $address = str_replace('{'.$name.'}', (string) (self::plain(is_array($one) ? ($one['default'] ?? null) : null) ?? ''), $address);
            }

            $this->host($address, self::plain($server['description'] ?? null), "#/servers/{$nth}");
        }
    }

    private function oldHosts(): void
    {
        $schemes = array_map(strval(...), array_filter((array) ($this->told['schemes'] ?? ['https']), is_string(...)));
        $host = self::plain($this->told['host'] ?? null);
        $host === null || $this->host((in_array('https', $schemes, true) ? 'https' : (string) ($schemes[0] ?? '')).'://'.$host.'/'.ltrim(self::plain($this->told['basePath'] ?? null) ?? '', '/'), null, '#/host');
    }

    /** Only a name of the open internet by https. One inside a network, a file or a number is counted and left behind. */
    private function host(string $address, ?string $says, string $source): void
    {
        $parts = parse_url($address);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['query']) || ($parts['port'] ?? 443) !== 443 || ! ManifestCheck::isAName($host)) {
            $this->out->without('host_not_public');

            return;
        }

        $base = rtrim((string) ($parts['path'] ?? ''), '/');

        if (preg_match('~^(?:/[A-Za-z0-9._-]+)*$~D', $base) !== 1 || str_contains($base, '..')) {
            $this->out->without('host_not_public');

            return;
        }

        $this->out->hosts[] = ['host' => $host, 'base' => $base, 'says' => $says ?? $address, 'source' => $source];
    }

    private function signsIn(): void
    {
        $isOld = ! isset($this->told['components']['securitySchemes']);
        $found = [];

        foreach ((array) ($this->told['components']['securitySchemes'] ?? $this->told['securityDefinitions'] ?? []) as $name => $one) {
            $one = $this->looked($one);
            $source = '#/'.($isOld ? 'securityDefinitions' : 'components/securitySchemes').'/'.$name;
            $kind = strtolower((string) (self::plain($one['type'] ?? null) ?? ''));
            $scheme = strtolower((string) (self::plain($one['scheme'] ?? null) ?? ''));
            $key = [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة']]];
            $auth = match (true) {
                $kind === 'http' && $scheme === 'bearer' => ['kind' => 'bearer', 'secrets' => $key],
                $kind === 'basic', $kind === 'http' && $scheme === 'basic' => ['kind' => 'basic', 'secrets' => [['key' => 'user', 'names' => ['en' => 'User name', 'ar' => 'اسم المستخدم']], ['key' => 'pass', 'names' => ['en' => 'Password of the interface', 'ar' => 'كلمة مرور الواجهة']]]],
                $kind === 'apikey' && in_array($one['in'] ?? null, ['header', 'query'], true) => ['kind' => $one['in'], 'name' => (string) self::plain($one['name'] ?? null), 'secrets' => $key],
                $kind === 'oauth2' => $this->exchanged($one),
                default => null,
            };

            if ($auth === null) {
                $this->out->without('sign_in_not_read');

                continue;
            }

            $says = self::plain($one['description'] ?? null);
            // A right in the address is the last choice, one that is exchanged the first.
            $found[] = [['client' => 0, 'bearer' => 1, 'header' => 2, 'basic' => 3, 'query' => 4][$auth['kind']], ['auth' => $auth, 'says' => $says === null ? null : mb_substr($says, 0, 300), 'source' => $source]];
        }

        usort($found, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $this->out->signsIn = array_column($found, 1);
    }

    /** @param  array<string, mixed>  $one  @return array<string, mixed>|null */
    private function exchanged(array $one): ?array
    {
        $flows = (array) ($one['flows'] ?? []);
        $flow = $flows['clientCredentials'] ?? (($one['flow'] ?? null) === 'application' ? $one : null);
        $parts = is_array($flow) ? parse_url(self::plain($flow['tokenUrl'] ?? null) ?? '') : false;

        // Where a person gives the right on a page of the provider, somebody writes that by hand: too much of it is not told here.
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! ManifestCheck::isAName((string) ($parts['host'] ?? '')) || ! isset($parts['path'])) {
            return null;
        }

        in_array($parts['host'], array_column($this->out->hosts, 'host'), true) || $this->out->hosts[] = ['host' => $parts['host'], 'base' => '', 'says' => $parts['host'], 'source' => '#/tokenUrl'];

        return [
            'kind' => 'client', 'secrets' => [['key' => 'client_id', 'names' => ['en' => 'Number of the application', 'ar' => 'رقم التطبيق']], ['key' => 'client_secret', 'names' => ['en' => 'Secret of the application', 'ar' => 'سر التطبيق']]],
            'ask' => ['host' => $parts['host'], 'path' => $parts['path'], 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
            'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        ];
    }

    private function questions(): void
    {
        $count = 0;

        foreach ((array) ($this->told['paths'] ?? []) as $path => $of) {
            $of = $this->looked($of);

            foreach (array_intersect_key($of, array_flip(self::METHODS)) as $method => $one) {
                if (! is_array($one) || ! is_string($path) || ++$count > self::MOST_QUESTIONS) {
                    $this->out->without('not_read');

                    continue;
                }

                if (! $this->onlyReads($method, $path)) {
                    $this->out->without(in_array($method, ['get', 'post'], true) ? 'says_it_changes' : 'changes_something');

                    continue;
                }

                if (in_array($method, ['head', 'options', 'trace'], true) || preg_match('~^/[A-Za-z0-9._{}/$-]*$~D', $path) !== 1 || str_contains($path, '..')) {
                    $this->out->without('not_read');

                    continue;
                }

                $this->question($method, $path, $of, $one);
            }
        }
    }

    private function onlyReads(string $method, string $path): bool
    {
        $last = strtolower((string) array_last(array_filter(explode('/', $path), static fn (string $one): bool => $one !== '' && ! str_contains($one, '{')) ?: ['']));

        return match ($method) {
            'get', 'head', 'options', 'trace' => preg_match(self::A_DEED, $path) !== 1,
            'post' => in_array($last, array_diff(ManifestCheck::READING_WORDS, ['token']), true) && preg_match(self::A_DEED, $path) !== 1,
            default => false,
        };
    }

    /** @param  array<string, mixed>  $of  @param  array<string, mixed>  $one */
    private function question(string $method, string $path, array $of, array $one): void
    {
        [$takes, $body] = [[], []];

        foreach ([...array_values((array) ($of['parameters'] ?? [])), ...array_values((array) ($one['parameters'] ?? []))] as $param) {
            $param = $this->looked($param);
            $name = self::plain($param['name'] ?? null);

            if ($name === null || strlen($name) > 80) {
                continue;
            }

            if (($param['in'] ?? null) === 'query') {
                $takes[$name] = $this->taken($param, $this->looked($param['schema'] ?? $param));
            } elseif (($param['in'] ?? null) === 'body') {
                $body = $this->bodyOf($this->looked($param['schema'] ?? []));
            }
        }

        if ($method === 'post' && $body === []) {
            $body = $this->bodyOf($this->looked($this->looked($one['requestBody'] ?? [])['content']['application/json']['schema'] ?? []));
        }

        [$rows, $fields, $around] = $this->answer($one);
        $rights = [];

        foreach ((array) ($one['security'] ?? $this->told['security'] ?? []) as $way) {
            foreach (is_array($way) ? $way : [] as $scopes) {
                array_push($rights, ...array_filter((array) $scopes, static fn (mixed $scope): bool => is_string($scope) && $scope !== '' && strlen($scope) <= 120));
            }
        }

        $tag = self::plain(is_array($one['tags'] ?? null) ? ($one['tags'][0] ?? null) : null);
        $source = '#/paths/'.str_replace(['~', '/'], ['~0', '~1'], $path)."/{$method}";
        $says = self::plain($one['summary'] ?? null) ?? self::plain($one['description'] ?? null);
        $this->out->questions[] = new Question(strtoupper($method), $path, mb_substr(self::plain($one['operationId'] ?? null) ?? $says ?? $tag ?? $path, 0, 120), $source, $says === null ? null : mb_substr($says, 0, 300), $takes, $body, $rows, $fields, $around, array_values(array_unique($rights)));

        foreach ($rights as $right) {
            $this->out->rights[$right] ??= $source;
        }
    }

    /** @param  array<string, mixed>  $param  @param  array<string, mixed>  $schema  @return array{required: bool, kind: ?string, example: mixed, words: list<string>} */
    private function taken(array $param, array $schema): array
    {
        return [
            'required' => ($param['required'] ?? false) === true, 'kind' => self::kindOf($schema), 'example' => array_find([$param['example'] ?? null, $schema['example'] ?? null, $schema['maximum'] ?? null, $schema['default'] ?? null], static fn (mixed $one): bool => is_scalar($one)),
            'words' => array_values(array_filter((array) ($schema['enum'] ?? []), is_string(...))),
        ];
    }

    /** @param  array<string, mixed>  $schema  @return array<string, array{required: bool, kind: ?string, example: mixed, words: list<string>}> */
    private function bodyOf(array $schema): array
    {
        $body = [];

        foreach (array_slice((array) ($schema['properties'] ?? []), 0, 60, true) as $name => $one) {
            $body[(string) $name] = $this->taken(['required' => in_array($name, (array) ($schema['required'] ?? []), true)], $this->looked($one));
        }

        return $body;
    }

    /** @param  array<string, mixed>  $one  @return array{0: ?string, 1: array<string, Leaf>, 2: array<string, string>} where the rows are, the places of one, and what stands beside them */
    private function answer(array $one): array
    {
        $answers = (array) ($one['responses'] ?? []);
        $good = $this->looked($answers['200'] ?? $answers[200] ?? $answers['default'] ?? []);
        $content = (array) ($good['content'] ?? []);
        $json = array_find_key($content, static fn (mixed $_, int|string $type): bool => str_contains((string) $type, 'json'));
        $schema = $this->looked($json === null ? ($good['schema'] ?? []) : ($content[$json]['schema'] ?? []));
        $schema = $schema === [] ? [] : $this->whole($schema);
        $example = $json === null ? ($good['examples']['application/json'] ?? null) : ($content[$json]['example'] ?? null);

        if ($schema === [] && is_array($example)) {
            $rows = Leaves::rowsIn($example);

            return $rows === null ? [null, [], []] : [$rows, Leaves::of($rows === '' ? $example : (array) (Place::read($rows)->in($example)[1] ?? [])), array_map(static fn (Leaf $leaf): string => $leaf->kind, Leaves::of([array_filter($example, static fn (mixed $value): bool => ! is_array($value) || ! array_is_list($value))]))];
        }

        if (($schema['type'] ?? null) === 'array') {
            return ['', $this->leaves($schema['items'] ?? []), []];
        }

        [$rows, $around] = [null, []];

        foreach (['' => $schema, ...array_filter(array_map($this->whole(...), array_map($this->looked(...), (array) ($schema['properties'] ?? []))), static fn (array $its): bool => isset($its['properties']))] as $within => $its) {
            foreach ((array) ($its['properties'] ?? []) as $name => $property) {
                $property = $this->whole($this->looked($property));
                $place = ltrim($within.'.'.Leaves::named((string) $name), '.');

                if (self::typeOf($property) === 'array') {
                    $item = $this->whole($this->looked($property['items'] ?? []));
                    $rows ??= isset($item['properties']) ? [$place, $property['items'] ?? []] : null;
                } elseif (! isset($property['properties'])) {
                    $around[$place] = self::kindOf($property) ?? 'text';
                }
            }

            if ($within === '' && $rows !== null) {
                // What is beside them may still stand one step in: `meta.total`.
                continue;
            }
        }

        return $rows === null ? [null, [], $around] : [$rows[0], $this->leaves($rows[1]), $around];
    }

    /** @return array<string, Leaf> */
    private function leaves(mixed $schema): array
    {
        $name = is_array($schema) && is_string($schema['$ref'] ?? null) ? $schema['$ref'] : null;

        if ($name !== null && isset($this->read[$name])) {
            return $this->read[$name];
        }

        $found = [];
        $this->walk($schema, '', 0, $found);
        $name === null || $this->read[$name] = $found;

        return $found;
    }

    /** @param  array<string, Leaf>  $found */
    private function walk(mixed $schema, string $at, int $depth, array &$found): void
    {
        // One that names itself, or a hundred that name each other, ends here.
        if ($depth > self::DEEPEST || count($found) >= Leaves::MOST || ++$this->steps > 400_000) {
            return;
        }

        $schema = $this->whole($this->looked($schema));

        if (isset($schema['properties'])) {
            foreach ((array) $schema['properties'] as $name => $one) {
                $this->walk($one, ltrim($at.'.'.Leaves::named((string) $name), '.'), $depth + 1, $found);
            }

            return;
        }

        if ($at === '') {
            return;
        }

        if (self::typeOf($schema) === 'array') {
            $found[$at] ??= new Leaf($at, 'list');
            $this->walk($schema['items'] ?? [], $at.'[*]', $depth + 1, $found);

            return;
        }

        if (str_ends_with($at, '[*]')) {
            return;
        }

        $example = $schema['example'] ?? null;
        $found[$at] ??= new Leaf($at, self::kindOf($schema) ?? 'text', is_scalar($example) ? mb_substr((string) $example, 0, 60) : null, array_values(array_slice(array_filter((array) ($schema['enum'] ?? []), is_string(...)), 0, 60)));
    }

    /** What is said in several parts put together: all of them, or the first of those it may be. @param array<string, mixed> $schema @return array<string, mixed> */
    private function whole(array $schema, int $depth = 0): array
    {
        if ($depth > self::DEEPEST) {
            return $schema;
        }

        foreach ((array) ($schema['allOf'] ?? []) as $part) {
            $part = $this->whole($this->looked($part), $depth + 1);
            $schema['properties'] = (array) ($schema['properties'] ?? []) + (array) ($part['properties'] ?? []);
            $schema += $part;
        }

        foreach (['oneOf', 'anyOf'] as $one) {
            $first = array_find((array) ($schema[$one] ?? []), static fn (mixed $its): bool => is_array($its) && ($its['type'] ?? null) !== 'null');
            $first === null || $schema += $this->whole($this->looked($first), $depth + 1);
        }

        if (($schema['properties'] ?? null) === []) {
            unset($schema['properties']);
        }

        return $schema;
    }

    /**
     * A part that is written once and named elsewhere. One that stands in a file or at another address is not fetched.
     *
     * @return array<string, mixed>
     */
    private function looked(mixed $one): array
    {
        for ($hops = 0; is_array($one) && is_string($one['$ref'] ?? null); $hops++) {
            if ($hops > 10 || ! str_starts_with($one['$ref'], '#/')) {
                $this->out->without('stands_elsewhere');

                return [];
            }

            $its = $this->told;

            foreach (explode('/', substr($one['$ref'], 2)) as $step) {
                $its = is_array($its) ? ($its[str_replace(['~1', '~0'], ['/', '~'], rawurldecode($step))] ?? null) : null;
            }

            $one = $its;
        }

        return is_array($one) ? $one : [];
    }

    /** @param  array<string, mixed>  $schema */
    private static function typeOf(array $schema): ?string
    {
        $type = $schema['type'] ?? null;
        $type = is_array($type) ? array_find($type, static fn (mixed $one): bool => $one !== 'null') : $type;

        return is_string($type) ? $type : (isset($schema['items']) ? 'array' : null);
    }

    /** @param  array<string, mixed>  $schema */
    private static function kindOf(array $schema): ?string
    {
        $format = (string) (self::plain($schema['format'] ?? null) ?? '');
        $example = $schema['example'] ?? null;

        return match (self::typeOf($schema)) {
            'boolean' => 'flag',
            'integer' => in_array($format, ['timestamp', 'unix-time', 'unixtime'], true) || Leaves::kindOf($example) === 'unix' ? 'unix' : (Leaves::kindOf($example) === 'ms' ? 'ms' : 'number'),
            'number' => 'amount',
            'string' => match (true) {
                $format === 'date-time' => 'moment', $format === 'date' => 'day', $format === 'uri', $format === 'url' => 'address', in_array($format, ['decimal', 'money'], true) => 'amount',
                is_string($example) && $example !== '' => Leaves::kindOf($example), default => 'text',
            },
            default => null,
        };
    }

    private static function plain(mixed $one): ?string
    {
        return is_scalar($one) && ! is_bool($one) && trim((string) $one) !== '' ? trim((string) preg_replace('/\s+/u', ' ', (string) $one)) : null;
    }
}
