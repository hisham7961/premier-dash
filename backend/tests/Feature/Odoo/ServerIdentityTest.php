<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\ServerIdentity;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What each Odoo server is, and what this platform is honest about having tested.
 *
 * V3 §10 asks for a version-aware architecture and, in the same breath, says: "Do not claim
 * support for an untested version." One series is verified here — Odoo 19 over JSON-2, which
 * `Odoo19SyncCompatibilityTest` exercises end to end — because Odoo introduced the
 * `/json/2/<model>/<method>` endpoint in 19 and it does not exist on 18 or earlier. Pointing
 * this platform at an Odoo 16 server and switching to live would 404 on every read, after a
 * connection test that looked fine.
 *
 * So the series is read, recorded, stated in both languages, and going live on an unverified
 * one takes a second explicit acknowledgement. It is not refused: it is the owner's server.
 */
final class ServerIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    #[Test]
    #[DataProvider('versionStrings')]
    public function the_series_is_read_from_whatever_shape_odoo_reported(mixed $raw, ?string $series, ?int $major): void
    {
        self::assertSame(
            ['series' => $series, 'major' => $major],
            ServerIdentity::readSeries(['server_version' => $raw]),
        );
    }

    /**
     * @return array<string, array{mixed, ?string, ?int}>
     */
    public static function versionStrings(): array
    {
        return [
            'plain series' => ['19.0', '19.0', 19],
            'enterprise marker' => ['19.0+e', '19.0', 19],
            'base module latest_version' => ['19.0.1.3', '19.0', 19],
            'nightly build' => ['17.0-20260101', '17.0', 17],
            // What a release between two numbered ones calls itself, in Odoo's own release.py.
            'saas release' => ['saas~20.1+e', '20.1', 20],
            'saas release as the base module writes it' => ['saas~20.1.1.3', '20.1', 20],
            'older major' => ['14.0', '14.0', 14],
            'nothing' => [null, null, null],
            'empty' => ['', null, null],
            // Never guessed from something that is not a version. "Missing" and "16" are
            // different answers and the platform must not turn one into the other.
            'prose' => ['unknown', null, null],
            'another program' => ['v19.0', null, null],
            'too long to be one' => ['19.123', null, null],
            'not a string' => [['19.0'], null, null],
        ];
    }

    #[Test]
    public function the_demo_connection_is_not_described_as_a_server(): void
    {
        [$connection] = $this->seedCompanies();

        $identity = ServerIdentity::of($connection);

        self::assertSame('demo', $identity->support());
        self::assertFalse($identity->isVerified());
        self::assertStringContainsString('demo dataset', $identity->describe()['en']);
        self::assertStringContainsString('بيانات تجريبية', $identity->describe()['ar']);
    }

    #[Test]
    public function a_server_that_would_not_say_its_version_is_unknown_not_unverified(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['provider' => 'json2'])->save();

        $identity = ServerIdentity::of($connection);

        self::assertSame(
            'unknown',
            $identity->support(),
            'a server that will not say what it is may be any version; that is not the same as a version nothing has tested',
        );
        // It is said to anybody who asks, so the sentence sends nobody to the rights of the Odoo user.
        self::assertStringContainsString('without a sign-in', $identity->describe()['en']);
        self::assertStringContainsString('دون تسجيل دخول', $identity->describe()['ar']);
    }

    #[Test]
    public function nineteen_over_json_two_is_the_verified_series(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['provider' => 'json2', 'server_series' => '19.0', 'server_major' => 19])->save();

        self::assertSame('verified', ServerIdentity::of($connection)->support());
        self::assertSame(['json2' => ['19.0']], ServerIdentity::VERIFIED);
    }

    #[Test]
    public function what_was_tried_over_one_protocol_says_nothing_about_another(): void
    {
        [$connection] = $this->seedCompanies();

        foreach (['jsonrpc', 'xmlrpc'] as $protocol) {
            $connection->forceFill(['provider' => 'json2', 'protocol' => $protocol, 'server_series' => '19.0', 'server_major' => 19])->save();
            $identity = ServerIdentity::of($connection);

            self::assertSame('unverified', $identity->support());
            // It is not told that the endpoint is missing: it is another endpoint, and it is there.
            self::assertStringNotContainsString('does not exist', $identity->describe()['en']);
        }
    }

    #[Test]
    public function an_earlier_series_is_unverified_and_the_sentence_says_why(): void
    {
        [$connection] = $this->seedCompanies();
        $connection->forceFill(['provider' => 'json2', 'server_series' => '16.0', 'server_major' => 16])->save();

        $identity = ServerIdentity::of($connection);
        self::assertSame('unverified', $identity->support());

        $says = $identity->describe();
        self::assertStringContainsString('16.0', $says['en']);
        self::assertStringContainsString('JSON-2', $says['en']);
        self::assertStringContainsString('19', $says['en']);
        self::assertStringContainsString('16.0', $says['ar']);
        self::assertStringContainsString('JSON-2', $says['ar']);
    }

    #[Test]
    public function the_hosting_suggestion_is_a_suggestion(): void
    {
        self::assertSame('odoo_online', ServerIdentity::suggestHosting('https://example-tenant.odoo.com'));
        self::assertSame('odoo_sh', ServerIdentity::suggestHosting('https://your-company.odoo.sh'));
        self::assertNull(
            ServerIdentity::suggestHosting('https://erp.your-company.example'),
            'a custom domain may be self-hosted or Odoo Online behind a CNAME; the platform does not guess',
        );
    }

    // ── Through the endpoints ─────────────────────────────────────────────────────────

    #[Test]
    public function a_connection_test_records_what_the_server_said_it_is(): void
    {
        $connection = $this->liveConnection();

        $connection->forceFill(['configured_series' => '17.0'])->save();

        Http::fake([
            '*/web/webclient/version_info' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => [
                'server_version' => '19.0+e', 'server_version_info' => [19, 0, 0, 'final', 0, 'e'], 'server_serie' => '19.0', 'protocol_version' => 1,
            ]]),
            '*/json/2/res.company/search_count' => Http::response('2'),
            // The list of modules is for the Settings group, and the user of an account is not in it.
            '*/json/2/ir.module.module/search_read' => Http::response(['error' => 'AccessError'], 403),
            '*/json/2/*' => Http::response([]),
        ]);

        $response = $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/test", ['confirm' => true])
            ->assertOk();

        $connection->refresh();
        self::assertSame('19.0', $connection->server_series);
        self::assertSame(19, $connection->server_major);
        self::assertNotNull($connection->server_detected_at);
        self::assertSame('17.0', $connection->configured_series, 'what was typed stays what was typed');
        self::assertSame('enterprise', $response->json('data.server.edition_said'));

        self::assertSame('verified', $response->json('data.server.support'));
        self::assertSame(['hosting_type', 'edition'], $response->json('data.server.declared'));
    }

    /** @param  array<string, mixed>  $doors  what the server answers where, by the end of the address */
    #[Test]
    #[DataProvider('doors')]
    public function the_version_is_asked_wherever_odoo_says_it_and_nothing_of_the_account_goes_along(array $doors, ?string $series): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['database_name' => 'the-books', 'auth_login' => 'reader@example.test'])->save();

        Http::fake(static function (Request $request) use ($doors): mixed {
            foreach ($doors as $end => $answer) {
                if (str_ends_with($request->url(), $end)) {
                    return is_string($answer) ? Http::response($answer, 200, ['Content-Type' => 'text/xml']) : Http::response($answer);
                }
            }

            return Http::response('<html>Not Found</html>', 404);
        });

        $version = app(ProviderFactory::class)->clientFor($connection->fresh())->serverVersion();

        self::assertSame($series, $version === null ? null : ServerIdentity::readSeries($version)['series']);
        self::assertNotEmpty(Http::recorded());

        foreach (Http::recorded() as [$request]) {
            $sent = $request->url().$request->body().json_encode($request->headers());

            foreach ([self::KEY, 'the-books', 'reader@example.test', 'Authorization'] as $ofTheAccount) {
                self::assertStringNotContainsStringIgnoringCase($ofTheAccount, $sent);
            }
        }
    }

    /** @return iterable<string, array{array<string, mixed>, ?string}> */
    public static function doors(): iterable
    {
        $twenty = ['server_version' => 'saas~20.1+e', 'server_version_info' => ['saas~20', 1, 0, 'final', 0, 'e'], 'server_serie' => 'saas~20.1'];

        yield 'where every release says it' => [['/web/webclient/version_info' => ['jsonrpc' => '2.0', 'id' => 1, 'result' => $twenty]], '20.1'];
        yield 'where 19 and later say it' => [['/web/version' => ['version_info' => $twenty['server_version_info'], 'version' => $twenty['server_version']]], '20.1'];
        yield 'over JSON-RPC, with the pages closed' => [['/jsonrpc' => ['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '17.0', 'server_serie' => '17.0']]], '17.0'];
        yield 'over XML-RPC, with everything else closed' => [['/xmlrpc/2/common' => '<?xml version="1.0"?><methodResponse><params><param><value><struct><member><name>server_serie</name><value><string>14.0</string></value></member></struct></value></param></params></methodResponse>'], '14.0'];
        yield 'another program' => [['/web/version' => ['version' => '2.4.1-beta', 'name' => 'something else']], null];
        yield 'nowhere' => [[], null];
    }

    #[Test]
    public function a_probe_that_could_not_read_the_version_writes_nothing(): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['server_series' => '19.0', 'server_major' => 19])->save();

        // Something in front of the server holds the question back, and Odoo restricts
        // ir.module.module to the system group, so a correctly minimal integration user is refused.
        // That must not overwrite what is already known, and must not be read as "this is not Odoo 19
        // any more".
        Http::fake([
            '*/web/*' => Http::response('<html>Not Found</html>', 404),
            '*/jsonrpc' => Http::response('<html>Not Found</html>', 404),
            '*/xmlrpc/*' => Http::response('<html>Not Found</html>', 404),
            '*/json/2/res.company/search_count' => Http::response('2'),
            '*/json/2/ir.module.module/search_read' => Http::response(['error' => 'AccessError'], 403),
            '*/json/2/*' => Http::response([]),
        ]);

        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/test", ['confirm' => true])
            ->assertOk();

        self::assertSame('19.0', $connection->fresh()->server_series, 'a probe that answered nothing overwrites nothing');
    }

    #[Test]
    public function going_live_on_an_unverified_series_is_stated_before_it_happens(): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['provider' => 'mock', 'server_series' => '16.0', 'server_major' => 16])->save();

        $response = $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/provider", [
                'provider' => 'json2',
                'acknowledge_demo_data_replaced' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'version_not_verified');

        self::assertStringContainsString('16.0', $response->json('message'));
        self::assertSame('acknowledge_unverified_version', $response->json('meta.acknowledge_with'));
        self::assertNotEmpty($response->json('meta.says.ar'));

        self::assertSame('mock', $connection->fresh()->provider, 'the switch must not have happened');
    }

    #[Test]
    public function the_owner_may_go_ahead_once_they_have_said_so(): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['provider' => 'mock', 'server_series' => '16.0', 'server_major' => 16])->save();

        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/provider", [
                'provider' => 'json2',
                'acknowledge_demo_data_replaced' => true,
                'acknowledge_unverified_version' => true,
            ])
            ->assertOk();

        self::assertSame('json2', $connection->fresh()->provider, 'it is the owner\'s server; this is their call to make');
        $this->assertDatabaseHas('audit_logs', ['action' => 'odoo.provider_switched']);
    }

    #[Test]
    public function the_verified_series_needs_no_second_acknowledgement(): void
    {
        $connection = $this->liveConnection();
        $connection->forceFill(['provider' => 'mock', 'server_series' => '19.0', 'server_major' => 19])->save();

        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/provider", [
                'provider' => 'json2',
                'acknowledge_demo_data_replaced' => true,
            ])
            ->assertOk();

        self::assertSame('json2', $connection->fresh()->provider);
    }

    #[Test]
    public function an_unknown_series_does_not_block_the_switch(): void
    {
        // A server that has not said which version it is may be any of them. Treating that as
        // "unverified" would stop an installation whose proxy holds the question back from ever
        // going live.
        $connection = $this->liveConnection();
        $connection->forceFill(['provider' => 'mock', 'server_series' => null, 'server_major' => null])->save();

        $this->actingAs($this->admin())
            ->postJson("/api/v1/admin/odoo/{$connection->id}/provider", [
                'provider' => 'json2',
                'acknowledge_demo_data_replaced' => true,
            ])
            ->assertOk();

        self::assertSame('json2', $connection->fresh()->provider);
    }

    #[Test]
    public function hosting_and_edition_are_declared_and_labelled_as_declared(): void
    {
        config(['odoo.allowed_hosts' => ['second.odoo.example'], 'odoo.resolve_dns' => false]);

        $response = $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/odoo', [
                'name' => 'Second account',
                'base_url' => 'https://second.odoo.example',
                'hosting_type' => 'self_hosted',
                'edition' => 'community',
                'source_identity' => 'premier-kw-prod',
            ])
            ->assertCreated();

        self::assertSame('self_hosted', $response->json('data.server.hosting_type'));
        self::assertSame('community', $response->json('data.server.edition'));
        self::assertSame(['hosting_type', 'edition'], $response->json('data.server.declared'));
        self::assertSame('premier-kw-prod', $response->json('data.source_identity'));
        self::assertNull($response->json('data.server.series'), 'nothing has asked the server yet');
    }

    #[Test]
    public function an_edition_outside_the_two_is_refused(): void
    {
        config(['odoo.allowed_hosts' => ['third.odoo.example'], 'odoo.resolve_dns' => false]);

        $this->actingAs($this->admin())
            ->postJson('/api/v1/admin/odoo', [
                'name' => 'Third account',
                'base_url' => 'https://third.odoo.example',
                'edition' => 'ultimate',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('edition');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function liveConnection(): OdooConnection
    {
        [$connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $connection->forceFill(['base_url' => 'https://odoo.example.test', 'provider' => 'json2']);

        // The destination is approved for this account, which is what the owner does in the
        // Integration Center; `HostApprovalTest` covers what happens when it is not.
        $this->approveHost($connection);
        $connection->setApiKey(self::KEY);
        $connection->save();

        return $connection;
    }

    private function admin(): User
    {
        $this->seedPermissions();

        $admin = $this->userWith([Permissions::ADMIN_MANAGE_ODOO], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }
}
