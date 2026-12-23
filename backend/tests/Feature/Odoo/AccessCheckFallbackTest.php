<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Providers\LiveOdooProvider;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Cannot be asked" is not "definitely not allowed".
 *
 * The access-check chain had three rungs and every one of them turned a refusal it could not
 * interpret into `false`. The middle rung was the worst: `check_access` is `@api.private` on
 * Odoo 18 and 19, so a remote call to it is refused whatever the access rights are, and
 * `OdooClient` maps that 403 to the same `OdooPermissionException` as a genuine "no". So for
 * every model that reached it the chain answered "write: no, create: no, unlink: no" without
 * ever having put the question — and `OdooVerifyReadonly` prints that as the verdict
 * "read-only" and counts it towards PASSED.
 *
 * That is a false reassurance about the one thing that command exists to check: a write-capable
 * API key would have been reported as read-only.
 */
final class AccessCheckFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill(['base_url' => 'https://odoo.example.test', 'provider' => 'json2', 'max_retries' => 0]);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();
        $this->approveHost($this->connection);
    }

    private function provider(): LiveOdooProvider
    {
        $connection = $this->connection->fresh();

        return new LiveOdooProvider(
            new OdooClient(
                app(HttpFactory::class),
                $connection,
                new CircuitBreaker(app('cache')->store(), 'access-check-test'),
                HostGuard::fromConfig(),
            ),
            $connection,
        );
    }

    /** @return list<string> the method names that reached the wire, in order */
    private function methodsCalled(): array
    {
        $called = [];

        foreach (Http::recorded() as [$request]) {
            /** @var HttpRequest $request */
            $called[] = basename(parse_url($request->url(), PHP_URL_PATH) ?: '');
        }

        return $called;
    }

    #[Test]
    public function check_access_is_not_on_the_allowlist_so_the_chain_cannot_use_it(): void
    {
        // The rung is removed at the root: a method that cannot be called remotely has no
        // business on a remote allowlist.
        self::assertNotContains('check_access', MethodAllowlist::READ_ONLY);
    }

    #[Test]
    public function the_fallback_skips_a_method_odoo_19_refuses_remotely(): void
    {
        Http::fake([
            '*/has_access' => Http::response([
                'name' => 'psycopg2.OperationalError',
                'message' => 'server closed the connection unexpectedly',
            ], 500),
            '*/check_access_rights' => Http::response('false', 200),
            '*' => Http::response([], 200),
        ]);

        self::assertFalse($this->provider()->checkAccessRights('sale.order', 'write'));

        $called = $this->methodsCalled();

        self::assertContains('has_access', $called);
        self::assertContains('check_access_rights', $called);
        self::assertNotContains('check_access', $called, 'the private-method rung is still in the chain');
    }

    #[Test]
    public function a_method_that_cannot_be_asked_reports_unknown_not_false(): void
    {
        // A private-method refusal: Odoo's own 403, serialised, about the METHOD.
        Http::fake(['*' => Http::response([
            'name' => 'odoo.exceptions.AccessError',
            'message' => 'Private methods (such as _read) cannot be called remotely.',
        ], 403)]);

        self::assertNull(
            $this->provider()->checkAccessRights('sale.order', 'write'),
            'a refusal about the method was reported as a definite "not allowed"',
        );
    }

    #[Test]
    public function a_missing_method_reports_unknown_not_false(): void
    {
        // The pre-18 name on a 19 server: the endpoint simply is not there.
        Http::fake(['*' => Http::response([
            'name' => 'werkzeug.exceptions.NotFound',
            'message' => 'Not Found',
        ], 404)]);

        self::assertNull($this->provider()->checkAccessRights('sale.order', 'unlink'));
    }

    #[Test]
    public function a_refusal_about_companies_reports_unknown_not_false(): void
    {
        // It says nothing about write access on the model, which is the question asked.
        Http::fake(['*' => Http::response([
            'name' => 'odoo.exceptions.AccessError',
            'message' => 'Access to unauthorized or invalid companies.',
        ], 403)]);

        self::assertNull($this->provider()->checkAccessRights('sale.order', 'create'));
    }

    #[Test]
    public function a_real_refusal_is_still_a_definite_no(): void
    {
        // The arm the fix must not take away: Odoo answering the question, in the negative.
        Http::fake(['*/has_access' => Http::response('false', 200), '*' => Http::response([], 200)]);

        self::assertFalse($this->provider()->checkAccessRights('sale.order', 'write'));
    }

    #[Test]
    public function a_granted_right_is_still_reported_as_granted(): void
    {
        Http::fake(['*/has_access' => Http::response('true', 200), '*' => Http::response([], 200)]);

        self::assertTrue($this->provider()->checkAccessRights('sale.order', 'read'));
    }

    /**
     * Odoo 20 has no `check_access_rights`, and `execute_kw` takes the records of `has_access` before
     * its operation. Asked without them it answers with an error, and an account read over one of the
     * two older protocols could never show that its user may only read.
     */
    #[Test]
    #[DataProvider('olderProtocols')]
    public function an_odoo_20_is_asked_over_the_older_protocols_in_the_form_it_takes(string $protocol): void
    {
        $this->connection->forceFill(['protocol' => $protocol, 'database_name' => 'books', 'auth_login' => 'reader@example.test'])->save();

        $rpc = static fn (array $says): mixed => Http::response(['jsonrpc' => '2.0', 'id' => 1] + $says);
        $xml = static fn (string $says): mixed => Http::response('<?xml version="1.0"?><methodResponse>'.$says.'</methodResponse>', 200, ['Content-Type' => 'text/xml']);
        // No records first, and then the operation.
        $asked = static fn (string $operation): string => '<value><string>has_access</string></value></param><param><value><array><data>'
            .'<value><array><data></data></array></value><value><string>'.$operation.'</string></value></data></array></value></param>';

        Http::fake(static fn (HttpRequest $request): mixed => match (true) {
            str_ends_with($request->url(), '/jsonrpc') => match (true) {
                $request->data()['params']['service'] === 'common' => $rpc(['result' => 7]),
                array_slice($request->data()['params']['args'], 4, 2) === ['has_access', [[], 'read']] => $rpc(['result' => true]),
                array_slice($request->data()['params']['args'], 4, 2) === ['has_access', [[], 'write']] => $rpc(['result' => false]),
                default => $rpc(['error' => ['code' => 200, 'message' => 'Odoo Server Error', 'data' => ['name' => 'builtins.TypeError', 'message' => 'missing 1 required positional argument']]]),
            },
            str_ends_with($request->url(), '/xmlrpc/2/common') => $xml('<params><param><value><int>7</int></value></param></params>'),
            str_contains($request->body(), $asked('read')) => $xml('<params><param><value><boolean>1</boolean></value></param></params>'),
            str_contains($request->body(), $asked('write')) => $xml('<params><param><value><boolean>0</boolean></value></param></params>'),
            default => $xml('<fault><value><struct><member><name>faultCode</name><value><int>1</int></value></member><member><name>faultString</name><value><string>TypeError</string></value></member></struct></value></fault>'),
        });

        $provider = app(ProviderFactory::class)->for($this->connection->fresh());

        self::assertTrue($provider->checkAccessRights('sale.order', 'read'));
        self::assertFalse($provider->checkAccessRights('sale.order', 'write'));
    }

    /** @return iterable<string, array{string}> */
    public static function olderProtocols(): iterable
    {
        yield 'JSON-RPC' => [OdooProtocol::JSONRPC];
        yield 'XML-RPC' => [OdooProtocol::XMLRPC];
    }
}
