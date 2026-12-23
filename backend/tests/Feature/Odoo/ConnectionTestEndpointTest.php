<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Providers\LiveOdooProvider;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hotfix regression: "Test the connection".
 *
 * The page posted no body, the endpoint requires `confirm: true`, and the owner saw
 * "The confirm field is required." These tests pin the contract and the live JSON-2 path,
 * with every Odoo request faked — nothing here leaves the process.
 */
final class ConnectionTestEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill(['base_url' => 'https://odoo.example.test', 'provider' => 'json2']);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();

        // The destination is approved for this account, which is what the owner does in the
        // Integration Center; `HostApprovalTest` covers what happens when it is not.
        $this->approveHost($this->connection);

        // Admin routes require 2FA; the security gate itself is not what is under test.
        $admin = $this->userWithEverything();
        $admin->forceFill(['two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
    }

    private function url(): string
    {
        return "/api/v1/admin/odoo/{$this->connection->id}/test";
    }

    #[Test]
    public function without_confirm_the_test_is_refused_and_odoo_is_not_called(): void
    {
        Http::fake();

        $this->postJson($this->url())
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');

        Http::assertNothingSent();
    }

    #[Test]
    public function with_confirm_true_the_live_json2_provider_is_used(): void
    {
        /*
         * A server that answers everything the capability ladder asks.
         *
         * `health_state` is written from {@see CapabilityLadder} now, not from one probe that did
         * not throw, so the fake has to answer the five calls it makes: two counts, a version, a
         * field map and a company read. A fake that answered `[]` to all of them described a
         * server with no fields and no companies — which is the owner's broken account, and the
         * assertion below would have been pinning the bug.
         */
        Http::fake([
            '*/web/webclient/version_info' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '19.0', 'server_serie' => '19.0']]),
            '*/json/2/res.company/search_count' => Http::response('2'),
            '*/json/2/res.partner/search_count' => Http::response('41'),
            '*/json/2/res.company/search_read' => Http::response([
                ['id' => 1, 'name' => 'Premier Trading'],
                ['id' => 2, 'name' => 'Premier Medical'],
            ]),
            '*/fields_get' => Http::response(['id' => ['type' => 'integer'], 'name' => ['type' => 'char']]),
            '*/json/2/*' => Http::response([]),
        ]);

        self::assertInstanceOf(LiveOdooProvider::class, app(OdooProvider::class));

        $this->postJson($this->url(), ['confirm' => true])
            ->assertOk()
            ->assertJsonPath('meta.result.ok', true);

        Http::assertSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://odoo.example.test/json/2/')
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $request->method() === 'POST');

        // Read-only: only allowlisted read methods ever reached the wire.
        Http::assertNotSent(fn (HttpRequest $request): bool => preg_match('#/(create|write|unlink|action_\w+)$#', $request->url()) === 1);

        $fresh = $this->connection->fresh();
        self::assertSame('healthy', $fresh->health_state);
        // And "healthy" now means the required capabilities were each verified by a call, with
        // the evidence kept on the row rather than thrown away with the request.
        self::assertNotNull($fresh->capabilities_checked_at);
        self::assertSame(
            CapabilityLadder::RUNGS,
            array_column($fresh->capability_ladder, 'capability'),
        );
        // The key stays encrypted at rest and never comes back in a response.
        self::assertNotSame(self::KEY, $fresh->getRawOriginal('api_key_encrypted'));
        self::assertSame(self::KEY, $fresh->plainApiKey());
    }

    #[Test]
    public function a_rejected_key_is_reported_as_a_failure_not_as_healthy(): void
    {
        Http::fake(['*' => Http::response(['error' => 'unauthorised'], 401)]);

        $response = $this->postJson($this->url(), ['confirm' => true])
            ->assertStatus(502)
            ->assertJsonPath('error', 'connection_failed');

        self::assertStringContainsString('rejected the API key', (string) $response->json('message'));
        self::assertStringNotContainsString(self::KEY, $response->getContent());

        $fresh = $this->connection->fresh();
        self::assertSame('failing', $fresh->health_state);
        self::assertNotNull($fresh->last_error);
    }
}
