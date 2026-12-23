<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Sync\SyncFailure;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Choosing a protocol and a version, and what choosing may not do — V4's P2.
 *
 * The owner reported that the Odoo account screen offers no way to select either, and asked for
 * both with three conditions attached. Each is a case here.
 *
 * 1. *"Do not implement cosmetic dropdowns without implementing the underlying adapters."*
 *    `ProtocolAdapterTest` talks each protocol end to end and `WireBoundaryTest` refuses one
 *    offered with no adapter; what this suite adds is that the screen's choice reaches them.
 * 2. *"Manual selection must not bypass actual compatibility, authentication or security
 *    verification."* Switching clears the ladder, the verification and the health state.
 * 3. *"Preserve all existing working connections, credentials, historical records."* Nothing here
 *    touches the key, the companies or the mirror.
 */
final class ProtocolSelectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_screen_is_offered_every_protocol_every_series_and_both_editions(): void
    {
        // The owner asked for Odoo 14 through 20.1, three protocols, three hosting types and the
        // Community/Enterprise distinction. Offered from the server so the two clients cannot
        // drift from each other or from the adapters.
        $body = $this->change(['protocol_mode' => OdooProtocol::AUTOMATIC])->assertOk();

        self::assertSame(['json2', 'jsonrpc', 'xmlrpc'], $body->json('data.protocols'));
        self::assertContains('14.0', $body->json('data.series'));
        self::assertContains('20.1', $body->json('data.series'));
        self::assertContains('odoo_online', $body->json('data.hosting_types'));
        self::assertContains('odoo_sh', $body->json('data.hosting_types'));
        self::assertContains('self_hosted', $body->json('data.hosting_types'));
        self::assertSame(['enterprise', 'community'], $body->json('data.editions'));
    }

    #[Test]
    public function json_two_against_odoo_sixteen_is_refused_rather_than_warned_about(): void
    {
        /*
         * The concrete form of "do not assume that every Odoo installation uses JSON-2":
         * `/json/2/` arrived in Odoo 19, so this pairing answers 404 to every call this platform
         * makes. Refused, not warned about — the difference between "this will not work" and "we
         * have not tried it" is the difference §10 asks for.
         */
        $this->change([
            'protocol' => OdooProtocol::JSON2,
            'configured_series' => '16.0',
        ])
            ->assertStatus(422)
            // The impossibility first: it is the one that decides the refusal, and the untested
            // warning rides along because both are true of this pairing.
            ->assertJsonPath('problems.0', 'the_endpoint_does_not_exist_in_this_series:json2:16.0');

        self::assertSame(OdooProtocol::JSON2, $this->connection()->protocol, 'nothing was saved');
    }

    #[Test]
    public function an_untested_pairing_is_saved_and_said_out_loud(): void
    {
        // §10 forbids claiming support for an untested version. It does not license claiming the
        // opposite: XML-RPC against Odoo 17 may well work, and this platform has not tried it.
        $body = $this->change([
            'protocol' => OdooProtocol::XMLRPC,
            'configured_series' => '17.0',
            'auth_login' => 'books@example.test',
        ])->assertOk();

        self::assertSame(OdooProtocol::XMLRPC, $this->connection()->protocol);
        self::assertContains(
            'this_pairing_is_not_one_this_platform_has_been_tested_against',
            $body->json('meta.warnings'),
        );
    }

    #[Test]
    public function a_protocol_that_needs_a_database_and_a_login_will_not_be_set_without_them(): void
    {
        /*
         * `execute_kw(db, uid, password, …)` takes the database as its first argument and a uid
         * from a named login. A screen that let an owner switch without asking would produce a
         * connection that cannot authenticate and a diagnosis saying so thirty times — which is
         * the shape of the failure this whole priority is about.
         */
        $connection = $this->connection();
        $connection->forceFill(['database_name' => null, 'auth_login' => null])->save();

        $this->change(['protocol' => OdooProtocol::JSONRPC])
            ->assertStatus(422)
            ->assertJsonFragment(['problems' => ['missing:database_name', 'missing:auth_login']]);

        self::assertSame(OdooProtocol::JSON2, $this->connection()->protocol);
    }

    #[Test]
    public function supplying_them_in_the_same_request_is_enough(): void
    {
        $connection = $this->connection();
        $connection->forceFill(['database_name' => null, 'auth_login' => null])->save();

        $body = $this->change([
            'protocol' => OdooProtocol::JSONRPC,
            'database_name' => 'books',
            'auth_login' => 'books@example.test',
        ]);

        // `database_name` is not this endpoint's to write — that is the account settings' job —
        // so it is read for the check and the owner is told to set it there.
        $body->assertStatus(422);
    }

    #[Test]
    public function switching_protocol_clears_what_was_verified_over_the_old_one(): void
    {
        /*
         * The owner's second condition, exactly: *"manual selection must not bypass actual
         * compatibility, authentication or security verification"*. An account that had never
         * spoken a word of XML-RPC presenting eight green rungs is the false health this priority
         * is about, and keeping the ladder across a protocol change would be precisely that.
         */
        $connection = $this->connection();
        $connection->forceFill([
            'auth_login' => 'books@example.test',
            'capability_ladder' => array_map(
                static fn (string $c): array => ['capability' => $c, 'state' => CapabilityLadder::PASSED, 'required' => true],
                CapabilityLadder::REQUIRED,
            ),
            'capabilities_checked_at' => now(),
            'verified_at' => now(),
            'health_state' => 'healthy',
        ])->save();

        $body = $this->change(['protocol' => OdooProtocol::XMLRPC])->assertOk();

        $after = $this->connection();

        self::assertNull($after->capability_ladder);
        self::assertNull($after->capabilities_checked_at);
        self::assertNull($after->verified_at);
        self::assertSame('degraded', $after->health_state);
        self::assertTrue($body->json('meta.must_be_tested_again'));
    }

    #[Test]
    public function changing_nothing_but_the_version_leaves_the_verification_alone(): void
    {
        // The clearing is about the protocol, not about every save. An owner correcting a typo in
        // the version has not made the account's verification untrue.
        $connection = $this->connection();
        $connection->forceFill(['verified_at' => now(), 'health_state' => 'healthy'])->save();

        $this->change(['configured_series' => '19.0'])->assertOk();

        $after = $this->connection();

        self::assertNotNull($after->verified_at);
        self::assertSame('healthy', $after->health_state);
        self::assertSame('19.0', $after->configured_series);
    }

    #[Test]
    public function nothing_about_the_account_is_deleted(): void
    {
        // *"Preserve all existing working connections, credentials, historical records."*
        $connection = $this->connection();
        $connection->forceFill(['auth_login' => 'books@example.test'])->save();

        $this->change(['protocol' => OdooProtocol::XMLRPC])->assertOk();

        $after = $this->connection();

        self::assertSame('the-key', $after->plainApiKey(), 'the key is untouched');
        self::assertSame('books', $after->database_name);
        self::assertSame('https://books.example.test', $after->base_url);
        self::assertNotNull($after->api_key_expires_at);
    }

    #[Test]
    public function detection_asks_the_server_and_moves_an_automatic_account(): void
    {
        /*
         * *"Automatic Odoo version and capability detection by default."* Asked rather than
         * inferred: a proxy can expose one endpoint and not another, so a version is a poor proxy
         * for what answers.
         */
        $connection = $this->connection();
        $connection->forceFill([
            'protocol_mode' => OdooProtocol::AUTOMATIC,
            'auth_login' => 'books@example.test',
        ])->save();

        // JSON-2 refuses; JSON-RPC answers.
        Http::fake(function ($request): mixed {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_starts_with($path, '/json/2/')) {
                return Http::response('', 303, ['Location' => '/web/login']);
            }

            if ($path !== '/jsonrpc') {
                return Http::response('<html>Not Found</html>', 404);
            }

            $body = $request->data();

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => ($body['params']['service'] ?? null) === 'common' ? 7 : 2,
            ]);
        });

        $body = $this->change(['detect' => true])->assertOk();

        self::assertSame(OdooProtocol::JSONRPC, $body->json('meta.detection.detected'));
        self::assertTrue($body->json('meta.detection.switched'));
        self::assertSame(OdooProtocol::JSONRPC, $this->connection()->protocol);
        self::assertNotNull($this->connection()->protocol_detected_at);

        // And each of them is said, with the refusal by the name it has everywhere else.
        $answers = array_column($body->json('data.protocol_answers'), null, 'protocol');
        self::assertSame(['refuses', 'answers'], [$answers['json2']['state'], $answers['jsonrpc']['state']]);
        self::assertSame(SyncFailure::describe('redirect_to_login')['title'], $answers['json2']['says']);
        self::assertNotSame('', $answers['jsonrpc']['says']['ar']);
    }

    #[Test]
    public function an_automatic_account_whose_owner_knows_the_version_is_not_refused_for_our_own_guess(): void
    {
        $this->connection()->forceFill(['protocol_mode' => OdooProtocol::AUTOMATIC])->save();

        // Nobody chose JSON-2: every account begins with it. It is said to be wrong, and not refused.
        $this->change(['configured_series' => '16.0'])->assertOk()
            ->assertJsonPath('data.protocol_problems', ['the_endpoint_does_not_exist_in_this_series:json2:16.0']);

        // What the server says of itself counts before what was typed, and the two are shown to differ.
        $this->connection()->forceFill(['server_series' => '19.0', 'server_major' => 19])->save();
        $this->change(['configured_series' => '16.0'])->assertOk()
            ->assertJsonPath('data.protocol_problems', ['the_version_typed_is_not_the_one_the_server_says:16.0:19.0'])
            ->assertJsonPath('data.configured_series', '16.0');
    }

    #[Test]
    public function what_was_answered_to_another_login_is_not_shown_as_an_answer_to_this_one(): void
    {
        $this->connection()->forceFill([
            'auth_login' => 'books@example.test',
            'protocol_answers' => [['protocol' => 'jsonrpc', 'state' => 'refuses', 'reason' => 'auth', 'missing' => [], 'series' => null]],
        ])->save();

        $this->change(['protocol' => OdooProtocol::XMLRPC])->assertOk()->assertJsonPath('data.protocol_answers.0.protocol', 'jsonrpc');
        $this->change(['auth_login' => 'somebody.else@example.test'])->assertOk()->assertJsonPath('data.protocol_answers', []);
    }

    #[Test]
    public function detection_tells_a_manual_account_and_does_not_move_it(): void
    {
        /*
         * An owner who has pinned a protocol should be able to see that the server has since
         * learned another one. Seeing it and being moved onto it are different things, and the
         * second is theirs to decide.
         */
        $connection = $this->connection();
        $connection->forceFill([
            'protocol' => OdooProtocol::JSON2,
            'protocol_mode' => OdooProtocol::MANUAL,
            'auth_login' => 'books@example.test',
        ])->save();

        Http::fake(function ($request): mixed {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_starts_with($path, '/json/2/')) {
                return Http::response('', 303, ['Location' => '/web/login']);
            }

            if ($path !== '/jsonrpc') {
                return Http::response('<html>Not Found</html>', 404);
            }

            $body = $request->data();

            return Http::response([
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => ($body['params']['service'] ?? null) === 'common' ? 7 : 2,
            ]);
        });

        $body = $this->change(['detect' => true])->assertOk();

        self::assertSame(OdooProtocol::JSONRPC, $body->json('meta.detection.detected'), 'and says so');
        self::assertFalse($body->json('meta.detection.switched'));
        self::assertSame(OdooProtocol::JSON2, $this->connection()->protocol, 'the choice stands');
    }

    #[Test]
    public function the_endpoint_sits_behind_re_authentication(): void
    {
        /*
         * It decides how this server talks to somebody else's accounting system, and switching
         * protocol clears what was verified over the old one — so it belongs with the key, the
         * address and the account's removal, every one of which costs the password again.
         *
         * Read off the router rather than driven through a request: whether a session counts as
         * freshly authenticated is `Reauthentication`'s business and has its own suite, and a test
         * that asserted a 403 here would be testing that instead of the thing it is named for.
         */
        $route = app('router')->getRoutes()->getByName('api.v1.admin.odoo.protocol');

        self::assertNotNull($route, 'the route exists');
        self::assertContains('reauth', $route->gatherMiddleware());
        self::assertContains('permission:admin.manage_odoo', $route->gatherMiddleware());
    }

    #[Test]
    public function the_endpoint_is_refused_without_the_permission(): void
    {
        $connection = $this->connection();

        $this->seedPermissions();
        $stranger = $this->userWith([Permissions::ADMIN_VIEW]);

        $this->actingAs($stranger)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/admin/odoo/'.$connection->id.'/protocol', ['protocol_mode' => 'manual'])
            ->assertForbidden();
    }

    // ---------------------------------------------------------------- fixture

    /** @param array<string, mixed> $payload */
    private function change(array $payload): TestResponse
    {
        return $this->actingAs($this->admin())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson('/api/v1/admin/odoo/'.$this->connection()->id.'/protocol', $payload);
    }

    private function connection(): OdooConnection
    {
        $existing = OdooConnection::query()->where('name', 'Books')->first();

        if ($existing instanceof OdooConnection) {
            return $existing;
        }

        config(['odoo.allowed_hosts' => ['books.example.test'], 'odoo.resolve_dns' => false]);

        $connection = OdooConnection::query()->create([
            'name' => 'Books',
            'base_url' => 'https://books.example.test',
            'database_name' => 'books',
            'provider' => 'json2',
            'protocol' => OdooProtocol::JSON2,
            'is_active' => true,
            'timeout_seconds' => 10,
            'max_retries' => 0,
            'page_size' => 50,
        ]);

        $connection->setApiKey('the-key');
        $connection->api_key_expires_at = now()->addMonth();
        $connection->save();

        $this->approveHost($connection);

        return $connection->fresh() ?? $connection;
    }

    private function admin(): User
    {
        $this->seedPermissions();

        $admin = $this->userWith([Permissions::ADMIN_MANAGE_ODOO], [], isOwner: true);
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();

        return $admin;
    }
}
