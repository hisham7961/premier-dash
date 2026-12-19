<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Providers\Json2OdooProvider;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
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

    private function provider(): Json2OdooProvider
    {
        $connection = $this->connection->fresh();

        return new Json2OdooProvider(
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
}
