<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * The document's success responses, held against the application rather than against itself.
 *
 * `premier:openapi --check` regenerates the document and compares it to the committed file, so
 * it proves the file is not stale and nothing else. It cannot see a generator that is
 * confidently wrong, and the generator was: it derived the success status from the HTTP verb —
 * `($method === 'POST' ? '201' : '200')` — and gave one untyped `Envelope`, with
 * `required: ["data"]`, to all 244 success responses.
 *
 * Measured on the committed document before this was fixed: 244 success responses, every one
 * of them the same schema, split 184 × 200 and 60 × 201, against 74 POST routes and 24 places
 * in the API controllers that answer 201. So the majority of the published 201s named a code
 * the server never sends, four codes were absent altogether (202 from a queued export, 202 and
 * 409 from a cancellation, 204 from a deletion), and roughly twenty endpoints were declared to
 * return a `data` key they do not have.
 *
 * Nothing in the shipped product broke, because both first-party clients are hand-written and
 * read the API rather than the document. The cost falls on whoever next generates a client, or
 * reads the contract to verify a claim — including a later review round.
 *
 * ## How this reads the application
 *
 * Two ways, because neither alone is enough.
 *
 * **Statically**, over every route: the controller method a route points at is read, every
 * literal `2xx`/`409` status in it collected, and each one must be declared in the document
 * for that operation. A POST cannot be generically exercised — it answers 422 without a valid
 * body — so this is the half that covers all 244.
 *
 * **Live**, over the cases where a status and a body can actually be observed: the four
 * endpoints whose shape the generator was most wrong about are driven through the real
 * middleware stack, and the status and the presence or absence of `data` are asserted against
 * what the document declares for them.
 */
final class OpenApiResponseContractTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed>|null */
    private static ?array $document = null;

    /**
     * Statuses a controller can name that this test is not about.
     *
     * Only the success half and 409 are declared per operation; the rest are shared response
     * components attached by rule (401 unless public, 403 where a permission is required, 404
     * where the route is parameterised, 422 on a write, 429 always), and those rules are
     * covered by `OpenApiDocumentTest`.
     */
    private const DECLARED_RANGE = '/^(20\d|409)$/';

    /**
     * Literal statuses in a controller that are not this operation's own answer.
     *
     * `devices.store` answers `$device->wasRecentlyCreated ? 201 : 200` — the ternary form,
     * which the scan reads as two literals and the document declares as two codes, so it needs
     * no exemption. The constant is here so that adding one has to be deliberate.
     *
     * @var array<string, list<string>>
     */
    private const NOT_THIS_OPERATIONS = [
        // They word a refusal with the same method as explaining a finding, which is bound to what its
        // reader saw. These two are bound to nothing that could have changed.
        'api.v1.legal.closing.reviewer.assign' => ['409'],
        'api.v1.legal.closing.findings.withdraw' => ['409'],
        // An office of the workforce refuses by one method. Whoever only reads hands in nothing that could have changed since.
        'api.v1.workforce.offices.deployments.show' => ['409'],
        'api.v1.workforce.offices.deployments.foreseen' => ['409'],
        'api.v1.workforce.offices.deployments.moves' => ['409'],
        'api.v1.workforce.offices.versions.show' => ['409'],
        'api.v1.workforce.offices.people.show' => ['409'],
    ];

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        if (self::$document === null) {
            $path = base_path('../docs/openapi.json');
            self::assertFileExists($path);

            /** @var array<string, mixed> $decoded */
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::$document = $decoded;
        }

        return self::$document;
    }

    /**
     * The operation object the document publishes for a route.
     *
     * @return array<string, mixed>
     */
    private function operationFor(string $uri, string $method): array
    {
        $path = '/'.ltrim(preg_replace('/\{(\w+)\??\}/', '{$1}', $uri) ?? $uri, '/');
        $paths = $this->document()['paths'];

        self::assertArrayHasKey($path, $paths, $path.' is not in docs/openapi.json');
        self::assertArrayHasKey(mb_strtolower($method), $paths[$path], $method.' '.$path.' is not in docs/openapi.json');

        return $paths[$path][mb_strtolower($method)];
    }

    /**
     * The status codes an operation declares, as strings.
     *
     * `json_decode(..., true)` turns an object key of "200" into the integer 200, because PHP
     * arrays coerce a numeric string key. Comparing those against '200' with a strict
     * `in_array` finds nothing — a test that would have passed over any document at all.
     *
     * @return list<string>
     */
    private function declaredStatuses(string $uri, string $method): array
    {
        return array_map(strval(...), array_keys($this->operationFor($uri, $method)['responses']));
    }

    #[Test]
    public function every_status_a_controller_answers_with_is_one_the_document_declares(): void
    {
        $undeclared = [];
        $examined = 0;

        foreach (Router::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $action = $route->getActionName();

            if (! str_contains($action, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action);

            if (! class_exists($class) || ! method_exists($class, $method)) {
                continue;
            }

            $examined++;
            $name = (string) $route->getName();
            $answers = array_unique([
                ...$this->statusesIn($class, $method, $name),
                ...array_intersect($this->statusesBehind($class, $method, $name), ['409']),
            ]);

            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $verb) {
                $declared = $this->declaredStatuses($route->uri(), $verb);

                foreach ($answers as $status) {
                    if (! in_array($status, $declared, true)) {
                        $undeclared[] = sprintf(
                            '%s %s answers %s and the document does not declare it (declares %s)',
                            $verb,
                            $route->uri(),
                            $status,
                            implode(', ', $declared),
                        );
                    }
                }
            }
        }

        // Not vacuous: there are 244 operations under api/v1 and a scan that found a handful
        // has stopped resolving controllers.
        self::assertGreaterThan(150, $examined, 'the route scan examined too few routes');
        self::assertSame([], array_filter(array_keys(self::NOT_THIS_OPERATIONS), static fn (string $name): bool => ! Router::has($name)), 'an exemption for an address that is not there');

        sort($undeclared);

        self::assertSame([], $undeclared, implode("\n", $undeclared));
    }

    #[Test]
    public function a_declared_created_or_accepted_status_is_one_the_controller_really_sends(): void
    {
        // The other direction, and the one the verb heuristic failed: 60 operations were
        // published as 201 and the server answers 200 on most of them. A 201, 202 or 204 in
        // the document has to be a status the controller literally names.
        $invented = [];

        foreach (Router::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $action = $route->getActionName();

            if (! str_contains($action, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action);

            if (! class_exists($class) || ! method_exists($class, $method)) {
                continue;
            }

            $answers = $this->statusesBehind($class, $method, (string) $route->getName());

            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $verb) {
                foreach ($this->declaredStatuses($route->uri(), $verb) as $code) {
                    if (! in_array($code, ['201', '202', '204'], true)) {
                        continue;
                    }

                    if (! in_array($code, $answers, true)) {
                        $invented[] = sprintf('%s %s is documented %s and the controller never sends it', $verb, $route->uri(), $code);
                    }
                }
            }
        }

        sort($invented);

        self::assertSame([], $invented, implode("\n", $invented));
    }

    #[Test]
    public function an_endpoint_with_no_data_key_is_not_documented_as_the_envelope(): void
    {
        // The body half, driven live. `Envelope` declares `required: ["data"]`, so a client
        // generated from it expects a key these four do not have. Each was published as the
        // envelope before this fix.
        $user = $this->userWithEverything();

        foreach ([
            ['get', '/api/v1/auth/me', 'api/v1/auth/me', 'GET', 200],
            ['post', '/api/v1/auth/logout', 'api/v1/auth/logout', 'POST', 200],
        ] as [$verb, $url, $uri, $method, $expected]) {
            $this->app['auth']->forgetGuards();

            $response = $this->actingAs($user)->{$verb.'Json'}($url);

            $response->assertStatus($expected);

            $operation = $this->operationFor($uri, $method);

            self::assertContains(
                (string) $expected,
                $this->declaredStatuses($uri, $method),
                $method.' '.$uri.' answered '.$expected.' and the document does not declare it',
            );

            self::assertArrayHasKey(
                (string) $expected,
                $operation['responses'],
                $method.' '.$uri.' answered '.$expected.' and the document does not declare it',
            );

            $schema = $operation['responses'][(string) $expected]['content']['application/json']['schema']['$ref'] ?? null;

            self::assertNotSame(
                '#/components/schemas/Envelope',
                $schema,
                $method.' '.$uri.' answers a flat object with no `data` key and is documented as the envelope',
            );

            self::assertArrayNotHasKey(
                'data',
                (array) $response->json(),
                'this case is only meaningful while the endpoint really has no `data` key',
            );
        }
    }

    #[Test]
    public function the_sign_out_endpoint_answers_200_and_is_documented_as_200(): void
    {
        // The single clearest instance: documented 201 because it is a POST, and
        // `SessionController::logout()` returns `response()->json(['message' => …])`, which is
        // 200. A generated client treated every successful sign-out as a failure.
        $user = $this->userWithEverything();

        $this->actingAs($user)->postJson('/api/v1/auth/logout')->assertOk();

        $declared = $this->declaredStatuses('api/v1/auth/logout', 'POST');

        self::assertContains('200', $declared);
        self::assertNotContains('201', $declared, 'logout does not create anything');
    }

    #[Test]
    public function a_deletion_that_answers_204_declares_204_and_no_body(): void
    {
        $operation = $this->operationFor('api/v1/insights/decisions/{decision}', 'DELETE');

        self::assertArrayHasKey('204', $operation['responses']);
        self::assertArrayNotHasKey('200', $operation['responses'], 'InsightController returns 204, not 200');
        self::assertArrayNotHasKey(
            'content',
            $operation['responses']['204'],
            'a 204 has no body; declaring one asserts a payload that cannot arrive',
        );
    }

    #[Test]
    public function the_queued_export_declares_both_the_codes_it_answers(): void
    {
        // `ExportController::store()` answers 201 when the worker finished inside the brief
        // wait and 202 when it did not, and cancellation answers 202 or 409. The document
        // listed 201 alone for the first and neither code for the second, while the
        // generator's own hand-written prose for the same operation described 202 correctly.
        $store = $this->declaredStatuses('api/v1/exports', 'POST');

        self::assertContains('201', $store);
        self::assertContains('202', $store);

        $cancel = $this->declaredStatuses('api/v1/exports/{export}/cancel', 'POST');

        self::assertContains('202', $cancel);
        self::assertContains('409', $cancel);
        self::assertNotContains('201', $cancel, 'a cancellation creates nothing');
    }

    #[Test]
    public function a_download_is_documented_as_a_file_and_not_as_json(): void
    {
        foreach ([
            'api/v1/exports/download/{token}',
            'api/v1/ai/conversations/attachments/{attachment}/download',
            'api/v1/admin/reconciliation/export',
        ] as $uri) {
            $success = $this->operationFor($uri, 'GET')['responses']['200'];

            self::assertArrayHasKey(
                'application/octet-stream',
                $success['content'],
                $uri.' streams a file and is documented as JSON',
            );
        }
    }

    /**
     * Every literal success status a controller method names in its own source.
     *
     * @return list<string>
     */
    private function statusesIn(string $class, string $method, string $routeName): array
    {
        $alone = [];

        return self::named(self::sourceOf($class, $method, $alone, follow: false), $routeName);
    }

    /**
     * The same, with those of every method of the class it hands the work to:
     * `return $this->keep($request, $entity, null)`.
     *
     * A method several addresses share may answer one of them what it never answers another, so this
     * says what is possible and not what happens. A conflict is the exception: it depends on what is
     * stored and not on which address asked. A status another class puts on the answer is not found,
     * which is why the live cases above exist.
     *
     * @return list<string>
     */
    private function statusesBehind(string $class, string $method, string $routeName): array
    {
        return self::named(self::sourceOf($class, $method), $routeName);
    }

    /** @return list<string> */
    private static function named(string $source, string $routeName): array
    {
        $found = [];

        // `response()->json($body, 201)`, `response($body, 202)`, and the ternary form
        // `… ? 201 : 200` — `devices.store` answers 201 the first time a token is seen and
        // 200 when it was already registered, so a trailing `:` has to count as well as a
        // trailing `,` or `)`. Without it the ternary's first arm is invisible and the
        // document's 201 reads as invented.
        // Lookbehind and lookahead rather than consuming the delimiters: in
        // `? 201 : 202,` the colon is the closing delimiter of the first match and the opening
        // one of the second, and a pattern that eats it can only ever find one of the two.
        // `->setStatusCode(201)` on an answer another method put together counts as well, and so
        // does an arm of a `match`, and what a method answers unless it is told otherwise:
        // `int $status = 201`.
        if (preg_match_all('/(?:(?<=[,?:])|(?<==>)|(?<=setStatusCode\()|(?<=\$status =))\s*(2\d\d|409)\s*(?=[,):])/', $source, $matches) > 0) {
            $found = $matches[1];
        }

        if (str_contains($source, 'noContent()')) {
            $found[] = '204';
        }

        $found = array_values(array_unique(array_filter(
            $found,
            static fn (string $code): bool => preg_match(self::DECLARED_RANGE, $code) === 1,
        )));

        return array_values(array_diff($found, self::NOT_THIS_OPERATIONS[$routeName] ?? []));
    }

    /** @param  list<string>  $read  the methods read so far, so that two that call each other end */
    private static function sourceOf(string $class, string $method, array &$read = [], bool $follow = true): string
    {
        $read[] = $method;
        $reflection = new ReflectionMethod($class, $method);
        $lines = file((string) $reflection->getFileName()) ?: [];
        $source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

        preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $source, $called);

        foreach ($follow ? array_unique($called[1]) : [] as $name) {
            if (! in_array($name, $read, true) && method_exists($class, $name) && str_starts_with((string) (new ReflectionMethod($class, $name))->getFileName(), app_path())) {
                $source .= self::sourceOf($class, $name, $read);
            }
        }

        // What puts an answer together for several controllers is handed to the method, and speaks for it.
        foreach ($follow ? $reflection->getParameters() : [] as $given) {
            $helper = $given->getType() instanceof ReflectionNamedType ? $given->getType()->getName() : '';

            if (str_starts_with($helper, 'App\\Http\\Support\\') && preg_match_all('/\$'.$given->getName().'->(\w+)\(/', $source, $asked) > 0) {
                foreach (array_unique($asked[1]) as $name) {
                    $source .= method_exists($helper, $name) ? self::sourceOf($helper, $name, follow: false) : '';
                }
            }
        }

        return $source;
    }
}
