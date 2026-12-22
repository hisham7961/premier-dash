<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Access\FederatedSignIn;
use App\Domain\Platform\IntegrationProvider;
use App\Models\FederatedIdentity;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Google and Apple sign-in — V4-OPS.
 *
 * This endpoint is unauthenticated and resolves to a session, so every test here asks one
 * question: *can somebody who does not hold this account get in?* The signing key below is
 * generated in the test, so a token this suite mints is genuinely signed and genuinely
 * verifiable — a suite that stubbed the verifier would prove that the controller calls it and
 * nothing about whether it works.
 */
class FederatedSignInTest extends TestCase
{
    use RefreshDatabase;

    /** @var \OpenSSLAsymmetricKey */
    private $privateKey;

    private string $clientId = 'premier-dash-test.apps.googleusercontent.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->privateKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        /*
         * `enabled_by` and `enabled_at` are not decoration: the database refuses an enabled
         * integration that records neither, because "somebody turned this on" is the question an
         * owner asks of a row that is sending data outside. The first draft of this fixture left
         * them out and all eighteen tests failed on the CHECK — the constraint was right.
         */
        $owner = $this->userWith(['admin.view']);

        $integration = PlatformIntegration::query()->create([
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'public_config' => ['client_id' => $this->clientId, 'redirect_uri' => 'https://dash.test/callback'],
            'is_enabled' => true,
            'enabled_by' => $owner->id,
            'enabled_at' => now(),
        ]);

        /*
         * The client secret is not used to verify an ID token — that needs only the client ID and
         * the provider's public keys — but the provider declaration marks it required, so an
         * integration without one is not `isConfigured()` and therefore not `isLive()`. Keeping
         * that as the gate is right: it means a half-filled form signs nobody in, and
         * `test_a_disabled_integration_verifies_nothing` is the same guarantee from the other end.
         */
        $integration->putSecret('a-test-client-secret', $owner);

        // `putSecret` fills the shadow fields and leaves the write to its caller — which is right
        // for a vault that wants one save per form submission, and was why the first draft of this
        // fixture produced `hasSecret() === false`, `isLive() === false` and a 422 on every happy
        // path while every refusal "passed" for the wrong reason.
        $integration->save();

        // The provider's published key set, served from the real URL the verifier fetches.
        Http::fake([
            'https://www.googleapis.com/oauth2/v3/certs' => Http::response(['keys' => [$this->jwk()]]),
            'https://appleid.apple.com/auth/keys' => Http::response(['keys' => [$this->jwk()]]),
        ]);

        Cache::flush();
    }

    // ── The link is the only way in ──────────────────────────────────────────────────

    public function test_a_genuine_token_for_an_unlinked_account_does_not_sign_anybody_in(): void
    {
        /*
         * The central guarantee. The token below is correctly signed, unexpired, and names a
         * real user's email address — and it must still be refused, because no row links that
         * Google subject to that account. Anyone can obtain a Google account bearing any
         * address at a domain they control; if this test fails, that is a full takeover.
         */
        $user = $this->userWith(['dashboard.view']);
        $user->forceFill(['email' => 'fatima@company.test'])->save();

        $response = $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'an-attacker', 'email' => 'fatima@company.test']),
            'device_name' => 'Test device',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('error', 'federated_sign_in_failed');
        $this->assertNull($response->json('token'));
    }

    public function test_an_unlinked_subject_does_not_create_an_account(): void
    {
        $before = User::query()->count();

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'nobody-here', 'email' => 'new.person@company.test']),
            'device_name' => 'Test device',
        ])->assertStatus(422);

        $this->assertSame($before, User::query()->count());
    }

    public function test_a_linked_account_signs_in(): void
    {
        $user = $this->linkedUser('google-subject-1');

        $response = $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-1']),
            'device_name' => 'Test device',
        ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('token'));
        $this->assertSame($user->id, $response->json('user.id'));
    }

    // ── The second factor is not bypassed ────────────────────────────────────────────

    public function test_an_account_with_a_second_factor_gets_a_challenge_and_not_a_token(): void
    {
        /*
         * The owner's instruction applied to its nearest neighbour: Google has asserted that
         * somebody holds a Google account, and has asserted nothing about the phone in this
         * user's pocket. A second factor exists for the case where a first factor was taken.
         */
        $user = $this->linkedUser('google-subject-2');
        $user->forceFill([
            'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $response = $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-2']),
            'device_name' => 'Test device',
        ]);

        $response->assertOk();
        $response->assertJsonPath('two_factor_required', true);
        $this->assertNotEmpty($response->json('challenge_token'));

        // The thing that must not be there.
        $this->assertNull($response->json('token'));
    }

    // ── Forgery ──────────────────────────────────────────────────────────────────────

    public function test_an_unsigned_token_is_refused(): void
    {
        // The algorithm-confusion attack: take a valid token, set `alg` to none, drop the
        // signature. A verifier that reads `alg` and obeys it accepts this.
        $this->linkedUser('google-subject-3');

        $header = $this->segment(['alg' => 'none', 'typ' => 'JWT']);
        $payload = $this->segment($this->claims(['sub' => 'google-subject-3']));

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => "{$header}.{$payload}.",
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_a_token_signed_by_the_wrong_key_is_refused(): void
    {
        $this->linkedUser('google-subject-4');

        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-4'], key: $other),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_a_token_minted_for_another_application_is_refused(): void
    {
        /*
         * Google issues valid ID tokens to millions of OAuth clients. A correctly-signed token
         * for somebody else's app is not a sign-in here, so `aud` must equal this
         * installation's own client ID.
         */
        $this->linkedUser('google-subject-5');

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token([
                'sub' => 'google-subject-5',
                'aud' => 'someone-elses-app.apps.googleusercontent.com',
            ]),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_an_expired_token_is_refused(): void
    {
        $this->linkedUser('google-subject-6');

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-6', 'exp' => time() - 3600]),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_a_token_from_the_wrong_issuer_is_refused(): void
    {
        $this->linkedUser('google-subject-7');

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-7', 'iss' => 'https://accounts.evil.test']),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    // ── The other gates still apply ──────────────────────────────────────────────────

    public function test_a_deactivated_account_cannot_sign_in_through_a_provider(): void
    {
        $user = $this->linkedUser('google-subject-8');
        $user->forceFill(['is_active' => false])->save();

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-8']),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_a_locked_out_account_cannot_sign_in_through_a_provider(): void
    {
        // Otherwise the lockout a password attacker hits is waited out by switching endpoints.
        $user = $this->linkedUser('google-subject-9');
        $user->forceFill(['locked_until' => now()->addMinutes(10)])->save();

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-9']),
            'device_name' => 'Test device',
        ])->assertStatus(423);
    }

    public function test_a_disabled_integration_verifies_nothing(): void
    {
        // Turning the button off in the dashboard must close the route, not leave it working.
        $this->linkedUser('google-subject-10');

        PlatformIntegration::query()
            ->where('provider', IntegrationProvider::GOOGLE_SIGN_IN)
            ->update(['is_enabled' => false]);

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-10']),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_the_hosted_domain_restriction_refuses_an_account_without_it(): void
    {
        // An absent `hd` is what a personal Google account sends, so it must FAIL a configured
        // restriction rather than pass it.
        $this->linkedUser('google-subject-11');

        PlatformIntegration::query()
            ->where('provider', IntegrationProvider::GOOGLE_SIGN_IN)
            ->update(['public_config' => [
                'client_id' => $this->clientId,
                'redirect_uri' => 'https://dash.test/callback',
                'hosted_domain' => 'company.test',
            ]]);

        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'google-subject-11']),
            'device_name' => 'Test device',
        ])->assertStatus(422);
    }

    public function test_sentry_is_not_a_sign_in_provider(): void
    {
        $this->postJson('/api/v1/auth/login/federated', [
            'provider' => IntegrationProvider::SENTRY,
            'id_token' => $this->token(['sub' => 'whoever']),
            'device_name' => 'Test device',
        ])->assertStatus(422)->assertJsonValidationErrorFor('provider');
    }

    // ── Linking ─────────────────────────────────────────────────────────────────────

    public function test_linking_requires_the_password_again(): void
    {
        /*
         * Somebody at an unlocked laptop could otherwise attach their own Google account and
         * keep access for ever, having changed no password and tripped no lockout.
         *
         * Driven with a real Sanctum token rather than `actingAs`, and that is not a detail.
         * `Reauthentication::isFresh(null)` answers TRUE, and `actingAs` leaves
         * `currentAccessToken()` null — so the first draft of this test passed the middleware,
         * reached the controller and asserted 403 against a 422 from validation. A test that
         * cannot fail when the protection is removed is worse than no test, because it reports
         * the protection as covered.
         */
        $user = $this->userWith(['dashboard.view']);

        $this->asToken($this->tokenFor($user, confirmed: false), 'post', '/api/v1/auth/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'a-new-subject']),
        ])->assertStatus(403)->assertJsonPath('error', 'reauth_required');

        $this->assertDatabaseCount('federated_identities', 0);
    }

    public function test_linking_succeeds_once_the_password_has_been_confirmed(): void
    {
        // The other side of the gate: without this, the test above would also pass if linking
        // were broken outright.
        $user = $this->userWith(['dashboard.view']);

        $this->asToken($this->tokenFor($user, confirmed: true), 'post', '/api/v1/auth/federated', [
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'id_token' => $this->token(['sub' => 'a-new-subject']),
        ])->assertStatus(201);

        $this->assertDatabaseHas('federated_identities', [
            'user_id' => $user->id,
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'subject' => 'a-new-subject',
        ]);
    }

    public function test_one_provider_account_cannot_be_linked_to_two_dashboard_accounts(): void
    {
        $this->linkedUser('shared-subject');

        $other = $this->userWith(['dashboard.view']);
        $other->forceFill(['password' => Hash::make('correct-horse')])->save();

        $signIn = app(FederatedSignIn::class);

        $outcome = $signIn->link($other, IntegrationProvider::GOOGLE_SIGN_IN, $this->token(['sub' => 'shared-subject']), $other);

        $this->assertSame('that_provider_account_is_linked_elsewhere', $outcome['problem'] ?? null);
        $this->assertDatabaseCount('federated_identities', 1);
    }

    public function test_a_link_can_be_removed_without_reauthentication(): void
    {
        // Removal is deliberately easier than creation: it can only narrow access, and making it
        // harder is how a compromised link stays live while somebody hunts for a password.
        $user = $this->linkedUser('google-subject-12');

        $this->asToken(
            $this->tokenFor($user, confirmed: false),
            'delete',
            '/api/v1/auth/federated/'.IntegrationProvider::GOOGLE_SIGN_IN,
        )->assertOk();

        $this->assertDatabaseCount('federated_identities', 0);
    }

    public function test_the_listing_never_publishes_the_provider_subject(): void
    {
        /*
         * The subject identifies a person across every app that uses the same provider. The
         * screen's question is *which Google account is linked*, which the email answers.
         */
        $user = $this->linkedUser('google-subject-13');

        $response = $this->asToken($this->tokenFor($user), 'get', '/api/v1/auth/federated');

        $response->assertOk();
        $this->assertStringNotContainsString('google-subject-13', $response->getContent());
        $this->assertSame(IntegrationProvider::GOOGLE_SIGN_IN, $response->json('data.0.provider'));
    }

    // ── Fixtures ────────────────────────────────────────────────────────────────────

    /**
     * A token for `$user`, with the password either freshly confirmed or not.
     */
    private function tokenFor(User $user, bool $confirmed = true): string
    {
        $plain = $user->createToken('Test device', $user->permissionKeys() ?: ['*'])->plainTextToken;

        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);

        $row->forceFill(['reauth_confirmed_at' => $confirmed ? now() : null])->save();

        return $plain;
    }

    /**
     * A request as a token holder. `forgetGuards()` because Sanctum's guard caches the first
     * user it resolves, so a second token in the same test is otherwise silently ignored.
     *
     * @param  array<string, mixed>  $payload
     */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }

    private function linkedUser(string $subject): User
    {
        $user = $this->userWith(['dashboard.view']);
        $user->forceFill(['password' => Hash::make('correct-horse')])->save();

        FederatedIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => IntegrationProvider::GOOGLE_SIGN_IN,
            'subject' => $subject,
            'email_at_link' => 'linked@company.test',
            'linked_by' => $user->id,
            'linked_at' => now(),
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function claims(array $overrides = []): array
    {
        return array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => $this->clientId,
            'sub' => 'a-subject',
            'email' => 'linked@company.test',
            'email_verified' => true,
            'iat' => time() - 10,
            'exp' => time() + 3600,
        ], $overrides);
    }

    /**
     * A genuinely signed ID token.
     *
     * @param  array<string, mixed>  $overrides
     * @param  \OpenSSLAsymmetricKey|null  $key
     */
    private function token(array $overrides = [], $key = null): string
    {
        $header = $this->segment(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'test-key']);
        $payload = $this->segment($this->claims($overrides));

        openssl_sign("{$header}.{$payload}", $signature, $key ?? $this->privateKey, OPENSSL_ALGO_SHA256);

        return "{$header}.{$payload}.".$this->base64($signature);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function segment(array $value): string
    {
        return $this->base64((string) json_encode($value));
    }

    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * The public half of the test key, in the JWK shape the providers publish.
     *
     * @return array<string, string>
     */
    private function jwk(): array
    {
        $details = openssl_pkey_get_details($this->privateKey);

        return [
            'kty' => 'RSA',
            'kid' => 'test-key',
            'use' => 'sig',
            'alg' => 'RS256',
            'n' => $this->base64($details['rsa']['n']),
            'e' => $this->base64($details['rsa']['e']),
        ];
    }
}
