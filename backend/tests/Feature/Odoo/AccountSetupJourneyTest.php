<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Sync\AccountCheck;
use App\Jobs\RunOdooSyncCycle;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\OdooConnection;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An account set up with nothing but the page's own addresses reaches its first synchronisation, and
 * one that cannot is told the setting that is wrong.
 *
 * Every other test of the setup writes the columns a step waits for. None of them was ever written by
 * the product itself, so a live account passed its test and was refused for ever, and all of those tests
 * were green. Here nothing is written by hand.
 */
final class AccountSetupJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'second-tenant.odoo.example';

    private const PASSWORD = 'the owner of an invented company';

    private const KEY = 'an-invented-key-0000000000000000000000';

    /** @var ?Closure(HttpRequest): mixed what the invented Odoo answers */
    private ?Closure $odoo = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        config(['odoo.resolve_dns' => false, 'odoo.allowed_hosts' => []]);

        $owner = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ODOO, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH], isOwner: true);
        $owner->forceFill(['password' => Hash::make(self::PASSWORD), 'two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($owner->fresh());

        Http::preventStrayRequests();
        Http::fake(fn (HttpRequest $request): mixed => ($this->odoo ?? self::inOrder())($request));
    }

    #[Test]
    public function an_account_set_up_on_the_page_reaches_its_first_synchronisation(): void
    {
        $id = $this->anAccountWithAKey();
        self::assertSame('connection_tested', $this->next($id));

        $this->tested($id)->assertOk()->assertJsonPath('meta.capabilities_verified', true)
            // Its user may read and no more, and is not told which modules are installed. Which version
            // this is, the server says to anybody.
            ->assertJsonPath('meta.server.series', '19.0');

        // What a synchronisation waits for was read behind the test, and by nobody's hand.
        self::assertSame('activated', $this->next($id));
        self::assertSame(['Invented Services', 'Invented Trading'], Company::withoutGlobalScopes()->where('odoo_connection_id', $id)->orderBy('name')->pluck('name')->all());

        $this->postJson("/api/v1/admin/odoo/$id/provider", ['provider' => 'json2', 'acknowledge_demo_data_replaced' => true])->assertOk();
        $this->patchJson("/api/v1/admin/odoo/$id", ['is_active' => true])->assertOk();
        self::assertSame('synchronised', $this->next($id));

        Bus::fake();
        $this->postJson('/api/v1/admin/sync/run', ['connection_id' => $id, 'mode' => 'initial', 'confirm' => true])->assertStatus(202);
        Bus::assertDispatched(RunOdooSyncCycle::class);

        Http::assertNotSent(static fn (HttpRequest $request): bool => ! str_starts_with($request->url(), 'https://'.self::HOST.'/')
            || preg_match('#/(create|write|unlink|action_\w+)$#', $request->url()) === 1);
    }

    #[Test]
    public function a_user_who_may_change_records_is_never_called_read_only(): void
    {
        $this->odoo = self::inOrder(static fn (string $model, string $operation): bool => $operation === 'read' || $model === 'res.partner');
        $id = $this->anAccountWithAKey();
        $this->tested($id)->assertOk()->assertJsonPath('meta.read_only_verified', false);

        $guide = $this->getJson("/api/v1/admin/odoo/$id/setup")->assertOk();
        $guide->assertJsonPath('data.next', 'read_only_verified');
        self::assertStringStartsWith('res.partner', $guide->json('meta.check.may_change.0'));

        // And nothing on the page gets round it.
        $this->postJson("/api/v1/admin/odoo/$id/provider", ['provider' => 'json2', 'acknowledge_demo_data_replaced' => true])->assertOk();
        $this->patchJson("/api/v1/admin/odoo/$id", ['is_active' => true])->assertOk();
        // The start of a reading alone: what a test asks about the user of the key still runs.
        Bus::fake([RunOdooSyncCycle::class]);
        $this->postJson('/api/v1/admin/sync/run', ['connection_id' => $id, 'mode' => 'initial', 'confirm' => true])
            ->assertStatus(422)->assertJsonPath('blocked_by_step', 'read_only_verified');
        Bus::assertNothingDispatched();

        // The right was taken away in Odoo, and the next test finds that out.
        $this->odoo = self::inOrder();
        $this->tested($id)->assertOk();
        self::assertSame('synchronised', $this->next($id));
    }

    /** @param  array<string, mixed>  $as */
    #[Test]
    #[DataProvider('refusals')]
    public function a_refusal_names_the_setting_that_is_wrong(array $as, Closure $answer, string $kind, ?string $setting, string $next = 'connection_tested'): void
    {
        $id = $this->anAccountWithAKey();
        OdooConnection::query()->whereKey($id)->update(['max_retries' => 0, ...$as]);
        $this->odoo = $answer;

        $answered = $this->tested($id)->assertStatus(502)
            ->assertJsonPath('error', 'connection_failed')
            ->assertJsonPath('meta.failure.category', $kind)
            ->assertJsonPath('meta.failure.setup_step', $setting);

        self::assertNotSame('', (string) $answered->json('message_ar'));
        self::assertStringNotContainsString(self::KEY, (string) $answered->getContent());
        self::assertSame('failing', OdooConnection::query()->findOrFail($id)->health_state);
        self::assertSame($next, $this->next($id));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: Closure, 2: string, 3: ?string, 4?: string}> */
    public static function refusals(): iterable
    {
        $to = static fn (string $where): Closure => static fn (): mixed => Http::response('', 303, ['Location' => $where]);
        $rpc = ['protocol' => 'jsonrpc', 'database_name' => 'nowhere', 'auth_login' => 'reader@example.test'];
        $xml = ['protocol' => 'xmlrpc'] + $rpc;
        $says = static fn (array $body): Closure => static fn (): mixed => Http::response(['jsonrpc' => '2.0', 'id' => 1] + $body);
        $wrote = static fn (string $inside): Closure => static fn (): mixed => Http::response('<?xml version="1.0"?><methodResponse>'.$inside.'</methodResponse>', 200, ['Content-Type' => 'text/xml']);
        $page = static fn (): mixed => Http::response('<html>Back soon</html>');

        yield '303 to the login page' => [[], $to('/web/login?redirect=%2F'), 'redirect_to_login', 'credential'];
        yield '303 to the list of databases' => [[], $to('/web/database/selector'), 'redirect_to_database_selector', 'database_name'];
        yield '303 to another host' => [[], $to('https://sign-on.example.test/?token=x'), 'redirect_to_another_host', 'host_authorized'];
        yield '303 to nowhere' => [[], static fn (): mixed => Http::response('', 303), 'redirect_without_a_destination', 'host_authorized'];
        yield 'a key that is not accepted' => [[], static fn (): mixed => Http::response(['message' => 'Access Denied'], 401), 'auth', 'credential'];
        yield 'nothing at this address' => [[], static fn (): mixed => Http::response('<html>Not Found</html>', 404), 'endpoint_missing', 'database_name'];
        yield 'a page in front of Odoo' => [[], $page, 'server_unavailable', null];
        yield 'an Odoo that has no JSON-2' => [[], static fn (HttpRequest $request): mixed => str_ends_with($request->url(), '/web/webclient/version_info')
            ? Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '17.0', 'server_version_info' => [17, 0, 0, 'final', 0, ''], 'server_serie' => '17.0']])
            // What such an Odoo has instead signs in with a login, and that is asked for next.
            : Http::response('<html>Not Found</html>', 404), 'protocol_not_there', null, 'credential'];

        yield 'JSON-RPC, no database of that name' => [$rpc, $says(['error' => ['code' => 200, 'message' => 'Odoo Server Error', 'data' => ['name' => 'psycopg2.OperationalError', 'message' => "FATAL:  database \"nowhere\" does not exist\n"]]]), 'database_unknown', 'database_name'];
        yield 'JSON-RPC, a refused sign-in' => [$rpc, $says(['result' => false]), 'auth', 'credential'];
        // Not a refused sign-in. A login that is right would be corrected while the server is down.
        yield 'JSON-RPC, a page in front of Odoo' => [$rpc, $page, 'server_unavailable', null];
        yield 'XML-RPC, no database of that name' => [$xml, $wrote('<fault><value><struct><member><name>faultCode</name><value><int>1</int></value></member><member><name>faultString</name><value><string>psycopg2.OperationalError: FATAL:  database "nowhere" does not exist</string></value></member></struct></value></fault>'), 'database_unknown', 'database_name'];
        yield 'XML-RPC, a refused sign-in' => [$xml, $wrote('<params><param><value><boolean>0</boolean></value></param></params>'), 'auth', 'credential'];
        yield 'XML-RPC, a page in front of Odoo' => [$xml, $page, 'server_unavailable', null];
    }

    /** @param  list<string>  $leadsTo */
    #[Test]
    #[DataProvider('addressesNeverOpened')]
    public function an_address_that_is_not_opened_is_told_by_what_is_wrong_with_it(bool $approved, array $leadsTo, string $kind, ?string $setting): void
    {
        $id = $this->anAccountWithAKey();
        if (! $approved) {
            $this->deleteJson("/api/v1/admin/odoo/$id/host-approval", ['host' => self::HOST])->assertOk();
        }
        $this->app->bind(HostGuard::class, static fn (): HostGuard => new HostGuard([self::HOST], [443], true, static fn (): array => $leadsTo));

        $this->tested($id)->assertStatus(502)
            ->assertJsonPath('meta.failure.category', $kind)
            ->assertJsonPath('meta.failure.setup_step', $setting);
        Http::assertNothingSent();
    }

    /** @return iterable<string, array{bool, list<string>, string, ?string}> */
    public static function addressesNeverOpened(): iterable
    {
        yield 'authorised, and not approved for this account' => [false, ['8.8.8.8'], 'host_not_approved', 'host_approved'];
        yield 'a name that leads nowhere' => [true, [], 'dns_failure', null];
        yield 'a name that leads into a private network' => [true, ['10.0.0.5'], 'address_not_public', null];
    }

    #[Test]
    public function a_server_that_is_down_takes_back_nothing_it_has_shown_and_a_refusal_does(): void
    {
        $id = $this->anAccountWithAKey();
        $this->tested($id)->assertOk();

        $this->odoo = static fn (): mixed => Http::response('Bad Gateway', 502);
        OdooConnection::query()->whereKey($id)->update(['max_retries' => 0]);
        $this->tested($id)->assertStatus(502);
        self::assertSame('activated', $this->next($id));

        $this->odoo = static fn (): mixed => Http::response(['message' => 'Access Denied'], 401);
        $this->tested($id)->assertStatus(502);
        self::assertSame('capabilities_verified', $this->next($id));
    }

    #[Test]
    public function the_demo_data_answers_for_no_server(): void
    {
        $id = $this->anAccount();

        $this->tested($id)->assertOk()
            ->assertJsonPath('meta.capabilities', null)
            ->assertJsonPath('meta.capabilities_verified', null)
            ->assertJsonPath('meta.server.series', null);

        Http::assertNothingSent();
        self::assertSame('credential', $this->next($id));
        self::assertNull(OdooConnection::query()->findOrFail($id)->capability_ladder);
    }

    /** Nobody knew the protocol, and the account was set up for the newest one, as every account is. */
    #[Test]
    public function an_older_odoo_is_found_once_its_login_is_given_and_reaches_its_first_synchronisation(): void
    {
        $this->odoo = self::seventeen();
        $id = $this->anAccountWithAKey();
        $answers = static fn (TestResponse $said): array => array_column($said->json('data.protocol_answers'), 'state', 'protocol');

        // Without what the older ones sign in with they are not asked, and what is missing is said.
        $said = $this->tested($id)->assertStatus(502)->assertJsonPath('meta.failure.category', 'protocol_not_there');
        self::assertSame(['json2' => 'not_there', 'jsonrpc' => 'not_asked', 'xmlrpc' => 'not_asked'], $answers($said));
        self::assertSame(['database_name', 'auth_login'], $said->json('data.protocol_answers.1.missing'));
        self::assertSame(['json2', '17.0'], [$this->account($id)->protocol, $this->account($id)->server_series]);
        self::assertSame('credential', $this->next($id));

        $this->postJson("/api/v1/admin/odoo/$id/protocol", ['auth_login' => 'reader@example.test'])->assertOk()
            ->assertJsonPath('data.protocol_answers', []);
        self::assertSame('database_name', $this->next($id));
        $this->patchJson("/api/v1/admin/odoo/$id", ['database_name' => 'books'])->assertOk();

        // Nobody chose the protocol, so the test finds the one this server has and goes on in it.
        $said = $this->tested($id)->assertOk()->assertJsonPath('meta.capabilities_verified', true);
        self::assertSame(['json2' => 'not_there', 'jsonrpc' => 'answers', 'xmlrpc' => 'refuses'], $answers($said));
        self::assertSame(['jsonrpc', 'automatic'], [$this->account($id)->protocol, $this->account($id)->protocol_mode]);
        self::assertStringContainsString('JSON-RPC', (string) $said->json('meta.note'));
        self::assertSame('jsonrpc', AuditLog::query()->where('action', 'odoo.connection_tested')->latest('id')->firstOrFail()->context['protocol_to']);

        // And its user was asked what it may do in the words this version has for it.
        self::assertNotNull($this->account($id)->verified_at);
        self::assertSame('activated', $this->next($id));
    }

    /** Whoever chose a protocol is told that it is not there. Nobody's choice is changed for them. */
    #[Test]
    public function a_protocol_that_was_chosen_is_left_as_it_was_chosen(): void
    {
        $this->odoo = self::seventeen();
        $id = $this->anAccountWithAKey();
        $this->patchJson("/api/v1/admin/odoo/$id", ['database_name' => 'books'])->assertOk();
        $this->postJson("/api/v1/admin/odoo/$id/protocol", ['protocol' => 'json2', 'protocol_mode' => 'manual', 'auth_login' => 'reader@example.test'])->assertOk();

        $this->tested($id)->assertStatus(502)->assertJsonPath('meta.failure.category', 'protocol_not_there');
        self::assertSame('json2', $this->account($id)->protocol);
    }

    #[Test]
    public function another_key_another_address_and_another_login_have_to_show_it_again(): void
    {
        $id = $this->anAccountWithAKey();
        $this->tested($id)->assertOk();
        self::assertSame('activated', $this->next($id));

        $this->withAKey($id);
        self::assertSame('connection_tested', $this->next($id));

        $this->tested($id)->assertOk();
        $this->patchJson("/api/v1/admin/odoo/$id", ['database_name' => 'another'])->assertOk();
        self::assertSame('connection_tested', $this->next($id));

        OdooConnection::query()->whereKey($id)->update(['protocol' => 'jsonrpc', 'protocol_mode' => 'manual', 'auth_login' => 'reader@example.test', 'capability_ladder' => json_encode([['capability' => 'server_reachable', 'state' => 'passed']]), 'verified_at' => now()]);
        $this->postJson("/api/v1/admin/odoo/$id/protocol", ['auth_login' => 'somebody.else@example.test'])->assertOk()->assertJsonPath('meta.must_be_tested_again', true);
        self::assertNull(OdooConnection::query()->findOrFail($id)->capability_ladder);
        self::assertNull(OdooConnection::query()->findOrFail($id)->verified_at);
    }

    #[Test]
    public function testing_one_account_leaves_the_other_as_it_was(): void
    {
        [$first] = $this->seedCompanies();
        $before = $this->readyToSynchronise($first)->fresh()->getAttributes();
        $companies = Company::withoutGlobalScopes()->where('odoo_connection_id', $first->id)->orderBy('id')->get()->toArray();

        $id = $this->anAccountWithAKey();
        $this->tested($id)->assertOk();

        self::assertSame($before, OdooConnection::query()->findOrFail($first->id)->getAttributes());
        self::assertSame($companies, Company::withoutGlobalScopes()->where('odoo_connection_id', $first->id)->orderBy('id')->get()->toArray());
    }

    #[Test]
    public function the_command_line_is_about_the_account_it_was_given(): void
    {
        $this->seedCompanies();
        $id = $this->anAccount();

        $this->artisan('odoo:install-key', ['--connection' => (string) $id, '--expires' => now()->addMonths(2)->toDateString()])
            ->expectsQuestion('Paste the API key (input is hidden)', self::KEY)
            ->assertSuccessful();
        self::assertSame(self::KEY, OdooConnection::query()->findOrFail($id)->plainApiKey());

        $this->artisan('odoo:test-connection', ['--connection' => (string) $id])->expectsOutputToContain('Connected.')->assertSuccessful();
        self::assertSame(AccountCheck::DONE, AccountCheck::progress(OdooConnection::query()->findOrFail($id)));

        $this->artisan('odoo:status', ['--connection' => (string) $id])->expectsOutputToContain('Second account')->assertSuccessful();
        $this->artisan('odoo:status', ['--connection' => 'nobody has this name'])->assertFailed();
    }

    // ── The page's own addresses ───────────────────────────────────────────────────────

    private function anAccount(): int
    {
        $this->postJson('/api/v1/admin/odoo/hosts', ['host' => self::HOST])->assertSuccessful();
        $id = (int) $this->postJson('/api/v1/admin/odoo', ['name' => 'Second account', 'base_url' => 'https://'.self::HOST])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/odoo/$id/host-approval", ['host' => self::HOST])->assertOk();

        return $id;
    }

    private function anAccountWithAKey(): int
    {
        $this->withAKey($id = $this->anAccount());

        return $id;
    }

    private function withAKey(int $id): void
    {
        $this->putJson("/api/v1/admin/odoo/$id/key", [
            'api_key' => self::KEY, 'expires_at' => now()->addMonths(2)->toDateString(), 'current_password' => self::PASSWORD,
        ])->assertOk();
    }

    private function tested(int $id): TestResponse
    {
        // A key that was refused a moment ago must not keep the next test from asking.
        Cache::flush();

        return $this->postJson("/api/v1/admin/odoo/$id/test", ['confirm' => true]);
    }

    private function account(int $id): OdooConnection
    {
        return OdooConnection::query()->findOrFail($id);
    }

    private function next(int $id): ?string
    {
        return $this->getJson("/api/v1/admin/odoo/$id/setup")->assertOk()->json('data.next');
    }

    /**
     * An invented Odoo 19 in good order.
     *
     * @param  ?Closure(string, string): bool  $may  what the user of the key may do with which model
     */
    private static function inOrder(?Closure $may = null): Closure
    {
        $may ??= static fn (string $model, string $operation): bool => $operation === 'read';

        return static function (HttpRequest $request) use ($may): mixed {
            [$model, $method] = array_slice(explode('/', (string) parse_url($request->url(), PHP_URL_PATH)), -2);

            // For the Settings group alone, and the user of an account is not in it.
            if ($model === 'ir.module.module') {
                return Http::response(['name' => 'odoo.exceptions.AccessError', 'message' => 'You are not allowed to access this record.'], 403);
            }

            return Http::response(match (true) {
                $method === 'version_info' => ['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '19.0+e', 'server_version_info' => [19, 0, 0, 'final', 0, 'e'], 'server_serie' => '19.0']],
                $method === 'has_access' => json_encode($may($model, (string) ($request->data()['operation'] ?? ''))),
                $method === 'search_count' => $model === 'res.company' ? '2' : '41',
                $method === 'fields_get' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'currency_id' => ['type' => 'many2one'], 'write_date' => ['type' => 'datetime']],
                $model === 'res.company' => [
                    ['id' => 1, 'name' => 'Invented Trading', 'currency_id' => [2, 'AED']],
                    ['id' => 2, 'name' => 'Invented Services', 'currency_id' => [2, 'AED']],
                ],
                default => [],
            });
        };
    }

    /** An invented Odoo 17 in good order: no JSON-2, and something in front of it that lets no XML through. */
    private static function seventeen(): Closure
    {
        return static function (HttpRequest $request): mixed {
            $says = static fn (array $body): mixed => Http::response(['jsonrpc' => '2.0', 'id' => 1] + $body);
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/web/webclient/version_info') {
                return $says(['result' => ['server_version' => '17.0', 'server_version_info' => [17, 0, 0, 'final', 0, ''], 'server_serie' => '17.0']]);
            }
            if ($path !== '/jsonrpc') {
                return Http::response('<html>Not Found</html>', 404);
            }

            ['service' => $service, 'args' => $args] = $request->data()['params'];
            if ($service === 'common') {
                return $says(['result' => $args[0] === 'books' && $args[1] === 'reader@example.test' ? 7 : false]);
            }

            [, , , $model, $method, $given] = $args;

            return match ($method) {
                // It came with 18.
                'has_access' => $says(['error' => ['code' => 200, 'message' => 'Odoo Server Error', 'data' => ['name' => 'builtins.AttributeError', 'message' => "The method 'has_access' does not exist on the model '$model'"]]]),
                'check_access_rights' => $says(['result' => $given === ['read']]),
                'search_count' => $says(['result' => 2]),
                'fields_get' => $says(['result' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'char'], 'currency_id' => ['type' => 'many2one'], 'write_date' => ['type' => 'datetime']]]),
                default => $says(['result' => $model === 'res.company' ? [['id' => 1, 'name' => 'Invented Trading', 'currency_id' => [2, 'AED']]] : []]),
            };
        };
    }
}
