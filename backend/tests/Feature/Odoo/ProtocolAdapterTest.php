<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooAuthenticationException;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Wire\XmlRpcWire;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Three protocols, three real adapters — V4's P2.
 *
 * The owner's instruction is the sharpest sentence in the message: *"Do not implement cosmetic
 * dropdowns without implementing the underlying adapters."* So this suite talks each protocol end
 * to end against a faked Odoo — the URL it posts to, the shape it sends, the credentials it
 * carries, and above all what it does with a refusal.
 *
 * That last one is the point. A JSON-RPC error and an XML-RPC fault both arrive at **HTTP 200**,
 * which is the same trap that cost the owner a week on JSON-2: a reader that took
 * `$body['result'] ?? []` would turn an access error, a missing model and a wrong database into an
 * empty answer, and the connection would look healthy while reading nothing.
 */
final class ProtocolAdapterTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://books.example.test';

    /** @var list<array{url: string, body: mixed}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        /*
         * Before anything resolves the host guard. `HostGuard::fromConfig()` reads the allowlist
         * once, at the moment the container builds it, so setting this inside a fixture that runs
         * after a guard has already been resolved changes nothing — which is a real trap and is
         * why the working Odoo suite sets it here too.
         *
         * DNS checking off: this suite is about what goes on the wire, and resolving a `.test`
         * name would fail for a reason that has nothing to do with the protocol under test.
         */
        config(['odoo.allowed_hosts' => ['books.example.test'], 'odoo.resolve_dns' => false]);
    }

    #[Test]
    public function json_rpc_authenticates_once_and_carries_the_uid(): void
    {
        /*
         * `execute_kw(db, uid, password, …)` takes the database first and a numeric uid second,
         * and the uid comes from a round trip. One round trip per client: a client is built per
         * account per job, so one authentication serves a whole pass.
         */
        $this->fakeJsonRpc(uid: 7, result: 3);

        $count = $this->providerSpeaking(OdooProtocol::JSONRPC)->searchCount('res.company', []);

        self::assertSame(3, $count);
        self::assertCount(2, $this->calls, 'one authentication and one call');

        [$auth, $data] = $this->calls;

        self::assertSame(self::BASE.'/jsonrpc', $auth['url']);
        self::assertSame('common', $auth['body']['params']['service']);
        self::assertSame('authenticate', $auth['body']['params']['method']);
        self::assertSame(['books', 'books@example.test', 'the-key'], array_slice($auth['body']['params']['args'], 0, 3));

        self::assertSame('object', $data['body']['params']['service']);
        self::assertSame('execute_kw', $data['body']['params']['method']);
        self::assertSame(
            ['books', 7, 'the-key', 'res.company', 'search_count'],
            array_slice($data['body']['params']['args'], 0, 5),
        );
    }

    #[Test]
    public function json_rpc_never_puts_the_key_in_a_header(): void
    {
        // This protocol authenticates inside the body. A Bearer header beside it would put the key
        // in a second place for no benefit — Odoo ignores it, and a proxy's access log would not.
        $this->fakeJsonRpc(uid: 7, result: 0);

        $this->providerSpeaking(OdooProtocol::JSONRPC)->searchCount('res.company', []);

        Http::assertSent(static fn (HttpRequest $request): bool => ! $request->hasHeader('Authorization'));
    }

    #[Test]
    public function a_json_rpc_error_at_two_hundred_is_a_refusal_and_not_an_empty_answer(): void
    {
        /*
         * The whole reason this adapter is written rather than assumed. A JSON-RPC refusal is an
         * HTTP 200 carrying an `error` member, and `$body['result'] ?? []` would read it as
         * nothing — which is exactly how the owner's other account reported itself healthy while
         * reading no records at all.
         */
        $this->fakeJsonRpc(uid: 7, error: [
            'code' => 200,
            'message' => 'Odoo Server Error',
            'data' => ['name' => 'odoo.exceptions.AccessError', 'message' => 'Access Denied'],
        ]);

        $this->expectException(OdooPermissionException::class);
        $this->expectExceptionMessageMatches('/denied access/i');

        $this->providerSpeaking(OdooProtocol::JSONRPC)->searchCount('res.company', []);
    }

    #[Test]
    public function a_json_rpc_reply_with_neither_result_nor_error_is_refused(): void
    {
        // Something wearing the shape. Inventing an empty result for it is how a connection reads
        // nothing and reports no reason.
        $this->fakeJsonRpc(uid: 7, raw: ['jsonrpc' => '2.0', 'id' => 1]);

        $this->expectException(OdooException::class);
        $this->expectExceptionMessageMatches('/neither a result nor an error/');

        $this->providerSpeaking(OdooProtocol::JSONRPC)->searchCount('res.company', []);
    }

    #[Test]
    public function a_refused_login_says_what_to_correct(): void
    {
        /*
         * Odoo answers `false` for a credential it does not accept. `false` is a valid JSON-RPC
         * result, so the check is for a positive integer — `(int) false` is 0, and 0 is a real uid
         * in Odoo, so reading one as the other would authenticate a refused account as the
         * superuser.
         */
        $this->fakeJsonRpc(uid: false);

        $this->expectException(OdooAuthenticationException::class);
        $this->expectExceptionMessageMatches('/database name and the login/');

        $this->providerSpeaking(OdooProtocol::JSONRPC)->searchCount('res.company', []);
    }

    #[Test]
    public function xml_rpc_posts_xml_to_the_object_endpoint_and_authenticates_on_common(): void
    {
        $this->fakeXmlRpc(uid: 7, result: 3);

        $count = $this->providerSpeaking(OdooProtocol::XMLRPC)->searchCount('res.company', []);

        self::assertSame(3, $count);
        self::assertCount(2, $this->calls);

        [$auth, $data] = $this->calls;

        // Two different paths on one host, which is why the client asks the host guard about the
        // second rather than reusing the answer it got for the first.
        self::assertSame(self::BASE.'/xmlrpc/2/common', $auth['url']);
        self::assertSame(self::BASE.'/xmlrpc/2/object', $data['url']);

        self::assertStringContainsString('<methodName>authenticate</methodName>', (string) $auth['body']);
        self::assertStringContainsString('<methodName>execute_kw</methodName>', (string) $data['body']);
        self::assertStringContainsString('<string>res.company</string>', (string) $data['body']);
        self::assertStringContainsString('<int>7</int>', (string) $data['body'], 'the uid it authenticated as');
    }

    #[Test]
    public function an_xml_rpc_fault_at_two_hundred_is_a_refusal(): void
    {
        // The same trap as JSON-RPC's, in angle brackets.
        $this->fakeXmlRpc(uid: 7, fault: 'Access Denied');

        $this->expectException(OdooPermissionException::class);

        $this->providerSpeaking(OdooProtocol::XMLRPC)->searchCount('res.company', []);
    }

    #[Test]
    public function a_maintenance_page_is_not_an_xml_rpc_reply(): void
    {
        // It parses perfectly well as XML, so "it parsed" is not "it answered". Authentication
        // succeeds first, so what is under test is the reading of the data reply and not a
        // credential.
        $this->calls = [];

        Http::fake(function (HttpRequest $request): mixed {
            $this->calls[] = ['url' => $request->url(), 'body' => $request->body()];

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/common')
                ? Http::response(self::xmlResponse(7), 200, ['Content-Type' => 'text/xml'])
                : Http::response('<html><body>Down for maintenance</body></html>', 200);
        });

        $this->expectException(OdooException::class);
        $this->expectExceptionMessageMatches('/not XML-RPC/');

        $this->providerSpeaking(OdooProtocol::XMLRPC)->searchCount('res.company', []);
    }

    #[Test]
    public function a_model_is_asked_for_under_the_name_this_odoo_has_for_it(): void
    {
        // Batches of goods are `stock.production.lot` up to 15.0. Nothing above the provider knows that.
        $connection = $this->connectionSpeaking(OdooProtocol::JSONRPC);
        OdooCapability::query()->create([
            'odoo_connection_id' => $connection->id, 'model' => 'stock.lot', 'odoo_name' => 'stock.production.lot',
            'available' => true, 'readable' => true, 'fields' => ['id' => [], 'name' => []], 'missing_fields' => [], 'probed_at' => now(),
        ]);
        $this->fakeJsonRpc(uid: 7, result: 3);

        self::assertSame(3, app(ProviderFactory::class)->for($connection)->searchCount('stock.lot', []));
        self::assertSame(['stock.production.lot', 'search_count'], array_slice($this->calls[1]['body']['params']['args'], 3, 2));
    }

    #[Test]
    public function every_protocol_still_passes_the_read_only_allowlist(): void
    {
        /*
         * A wire decides the URL, the headers and the body. It does not decide what may be asked.
         * Adding a protocol must not mean re-establishing every guarantee, so the method allowlist
         * is asserted here for each of the three rather than once for the one that had it.
         */
        foreach ([OdooProtocol::JSON2, OdooProtocol::JSONRPC, OdooProtocol::XMLRPC] as $protocol) {
            Http::fake();

            $connection = $this->connectionSpeaking($protocol);
            $client = app(ProviderFactory::class)->clientFor($connection);

            $refused = null;

            try {
                $client->call('res.partner', 'unlink', ['ids' => [1]]);
            } catch (\Throwable $e) {
                $refused = $e;
            }

            self::assertNotNull($refused, $protocol.' allowed a mutating method');
            Http::assertNothingSent();
        }
    }

    // ---------------------------------------------------------------- fixture

    private function providerSpeaking(string $protocol): OdooProvider
    {
        return app(ProviderFactory::class)->for($this->connectionSpeaking($protocol));
    }

    private function connectionSpeaking(string $protocol): OdooConnection
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Books',
            'base_url' => self::BASE,
            'database_name' => 'books',
            'auth_login' => 'books@example.test',
            'provider' => 'json2',
            'protocol' => $protocol,
            'is_active' => true,
            'timeout_seconds' => 10,
            'max_retries' => 0,
            'page_size' => 50,
        ]);

        $connection->setApiKey('the-key');
        $connection->save();

        // After the key: `setApiKey()` clears `verified_at` deliberately, so the order a real
        // setup follows is the order this fixture follows.
        $connection = $this->readyToSynchronise($connection->refresh());
        $this->approveHost($connection);

        return $connection->fresh() ?? $connection;
    }

    /** A faked `/jsonrpc` that authenticates and then answers. */
    private function fakeJsonRpc(mixed $uid, mixed $result = null, ?array $error = null, ?array $raw = null): void
    {
        $this->calls = [];

        Http::fake(function (HttpRequest $request) use ($uid, $result, $error, $raw): mixed {
            $body = $request->data();
            $this->calls[] = ['url' => $request->url(), 'body' => $body];

            if (($body['params']['service'] ?? null) === 'common') {
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => $uid]);
            }

            if ($raw !== null) {
                return Http::response($raw);
            }

            if ($error !== null) {
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'error' => $error]);
            }

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]);
        });
    }

    /** A faked `/xmlrpc/2/*` that authenticates and then answers. */
    private function fakeXmlRpc(mixed $uid, mixed $result = null, ?string $fault = null): void
    {
        $this->calls = [];

        Http::fake(function (HttpRequest $request) use ($uid, $result, $fault): mixed {
            $this->calls[] = ['url' => $request->url(), 'body' => $request->body()];

            if (str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/common')) {
                return Http::response(self::xmlResponse($uid), 200, ['Content-Type' => 'text/xml']);
            }

            if ($fault !== null) {
                return Http::response(self::xmlFault($fault), 200, ['Content-Type' => 'text/xml']);
            }

            return Http::response(self::xmlResponse($result), 200, ['Content-Type' => 'text/xml']);
        });
    }

    private static function xmlResponse(mixed $value): string
    {
        $encoded = str_replace(
            ['<methodCall>', '</methodCall>', '<methodName>x</methodName>'],
            '',
            XmlRpcWire::request('x', [$value]),
        );

        return '<?xml version="1.0"?><methodResponse>'
            .substr($encoded, strpos($encoded, '<params>') ?: 0)
            .'</methodResponse>';
    }

    private static function xmlFault(string $message): string
    {
        return '<?xml version="1.0"?><methodResponse><fault><value><struct>'
            .'<member><name>faultCode</name><value><int>3</int></value></member>'
            .'<member><name>faultString</name><value><string>'.$message.'</string></value></member>'
            .'</struct></value></fault></methodResponse>';
    }
}
