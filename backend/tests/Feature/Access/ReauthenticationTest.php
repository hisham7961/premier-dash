<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\Reauthentication;
use App\Domain\Access\TwoFactor;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * The administrative re-authentication window.
 *
 * `config/premier.php` has declared `admin_reauth_window_minutes` since the first build and
 * nothing read it, so an API token lifted off a signed-in laptop carried full administrative
 * authority for the rest of its week (SEC-03). These tests work the real bearer-token path
 * rather than `actingAs`, because the token row is the thing the window is recorded on.
 */
final class ReauthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-Battery-9!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();
    }

    /**
     * An administrator who signed in normally, with 2FA on and the token the login issued.
     *
     * @return array{0: User, 1: string}
     */
    private function signedInAdmin(): array
    {
        $user = $this->userWith(array_keys(Permissions::catalogue()));

        $user->forceFill([
            'password' => Hash::make(self::PASSWORD),
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
            'device_name' => 'Audit laptop',
        ]);

        // 2FA is on, so login hands back a challenge rather than a token. The window still has
        // to open at the point a token is actually issued, so go through the challenge.
        $challenge = $response->json('challenge_token');
        self::assertIsString($challenge, 'expected a two-factor challenge: '.$response->getContent());

        $secret = $user->refresh()->two_factor_secret;
        self::assertIsString($secret);

        $exchange = $this->postJson('/api/v1/auth/login/two-factor', [
            'challenge_token' => $challenge,
            'code' => $this->currentCode($secret),
        ]);

        $token = $exchange->json('token');
        self::assertIsString($token, 'expected a token: '.$exchange->getContent());

        return [$user->refresh(), $token];
    }

    private function currentCode(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        // One application serves every request inside a test, and Sanctum's guard caches the
        // first user it resolves. Without this, a second device's token in the same test is
        // silently ignored and the assertion passes for the wrong reason. A deployment boots
        // per request; dropping the guards makes the test behave the same way.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }

    private function tokenRow(string $plain): PersonalAccessToken
    {
        $row = PersonalAccessToken::findToken($plain);
        self::assertInstanceOf(PersonalAccessToken::class, $row);

        return $row;
    }

    #[Test]
    public function signing_in_opens_the_window_without_asking_for_the_password_twice(): void
    {
        [, $token] = $this->signedInAdmin();

        self::assertNotNull(
            Reauthentication::confirmedAt($this->tokenRow($token)),
            'the token login issued carries no confirmation stamp',
        );

        $this->asToken($token, 'PATCH', '/api/v1/admin/users/'.User::query()->value('id'), ['name' => 'Renamed'])
            ->assertStatus(200);
    }

    #[Test]
    public function an_administrative_change_is_refused_once_the_window_has_passed(): void
    {
        [$user, $token] = $this->signedInAdmin();

        $this->travelTo(CarbonImmutable::now()->addMinutes(Reauthentication::windowMinutes() + 1));

        $this->asToken($token, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'Renamed'])
            ->assertStatus(403)
            ->assertJson([
                'error' => 'reauth_required',
                'window_minutes' => Reauthentication::windowMinutes(),
            ]);

        self::assertSame($user->name, $user->refresh()->name, 'the change went through anyway');
    }

    #[Test]
    public function reading_the_user_list_still_costs_nothing(): void
    {
        [, $token] = $this->signedInAdmin();

        $this->travelTo(CarbonImmutable::now()->addDays(2));

        $this->asToken($token, 'GET', '/api/v1/admin/users')->assertStatus(200);
    }

    #[Test]
    public function confirming_the_password_and_the_code_reopens_the_window(): void
    {
        [$user, $token] = $this->signedInAdmin();

        $this->travelTo(CarbonImmutable::now()->addMinutes(Reauthentication::windowMinutes() + 1));

        $secret = $user->two_factor_secret;
        self::assertIsString($secret);

        $this->asToken($token, 'POST', '/api/v1/auth/reauthenticate', [
            'password' => self::PASSWORD,
            'code' => $this->currentCode($secret),
        ])->assertStatus(200)->assertJson(['confirmed' => true]);

        $this->asToken($token, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'Renamed'])
            ->assertStatus(200);

        self::assertSame('Renamed', $user->refresh()->name);
    }

    #[Test]
    public function the_wrong_password_does_not_open_the_window_and_does_not_sign_anybody_out(): void
    {
        [$user, $token] = $this->signedInAdmin();

        $this->travelTo(CarbonImmutable::now()->addMinutes(Reauthentication::windowMinutes() + 1));

        $this->asToken($token, 'POST', '/api/v1/auth/reauthenticate', [
            'password' => 'not-the-password',
            'code' => '000000',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Still signed in: the token was never the thing in doubt.
        $this->asToken($token, 'GET', '/api/v1/auth/me')->assertStatus(200);

        $this->asToken($token, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'Renamed'])
            ->assertStatus(403)
            ->assertJson(['error' => 'reauth_required']);
    }

    #[Test]
    public function the_password_alone_does_not_clear_a_gate_the_second_factor_guards(): void
    {
        [$user, $token] = $this->signedInAdmin();

        $this->travelTo(CarbonImmutable::now()->addMinutes(Reauthentication::windowMinutes() + 1));

        $this->asToken($token, 'POST', '/api/v1/auth/reauthenticate', [
            'password' => self::PASSWORD,
        ])->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->asToken($token, 'POST', '/api/v1/auth/reauthenticate', [
            'password' => self::PASSWORD,
            'code' => '000000',
        ])->assertStatus(422)->assertJsonValidationErrors(['code']);

        self::assertFalse(Reauthentication::isFresh($this->tokenRow($token)));
        self::assertSame($user->name, $user->refresh()->name);
    }

    #[Test]
    public function a_confirmation_on_one_device_does_not_unlock_another(): void
    {
        [$user, $laptop] = $this->signedInAdmin();

        // A second device for the same account, its window already run out.
        $phone = $user->createToken('Phone', $user->permissionKeys() ?: ['*'])->plainTextToken;
        Reauthentication::stamp(
            $this->tokenRow($phone),
            CarbonImmutable::now()->subMinutes(Reauthentication::windowMinutes() + 1),
        );

        $this->asToken($laptop, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'From the laptop'])
            ->assertStatus(200);

        $this->asToken($phone, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'From the phone'])
            ->assertStatus(403)
            ->assertJson(['error' => 'reauth_required']);

        self::assertSame('From the laptop', $user->refresh()->name);
    }

    #[Test]
    public function installing_an_odoo_key_is_behind_the_window_and_testing_the_connection_is_not(): void
    {
        [, $token] = $this->signedInAdmin();
        $connection = OdooConnection::query()->firstOrFail();

        $this->travelTo(CarbonImmutable::now()->addMinutes(Reauthentication::windowMinutes() + 1));

        $this->asToken($token, 'PUT', "/api/v1/admin/odoo/{$connection->id}/key", [
            'api_key' => str_repeat('k', 40),
        ])->assertStatus(403)->assertJson(['error' => 'reauth_required']);

        $this->asToken($token, 'DELETE', "/api/v1/admin/odoo/{$connection->id}/key")
            ->assertStatus(403)->assertJson(['error' => 'reauth_required']);

        $this->asToken($token, 'GET', "/api/v1/admin/odoo/{$connection->id}")->assertStatus(200);
    }

    #[Test]
    public function a_window_of_zero_minutes_turns_the_requirement_off(): void
    {
        [$user, $token] = $this->signedInAdmin();

        config(['premier.admin_reauth_window_minutes' => 0]);
        // Two days: past the window several times over, and well inside the token's own week.
        $this->travelTo(CarbonImmutable::now()->addDays(2));

        self::assertFalse(Reauthentication::required());

        $this->asToken($token, 'PATCH', '/api/v1/admin/users/'.$user->id, ['name' => 'Renamed'])
            ->assertStatus(200);
    }

    #[Test]
    public function a_caller_with_no_bearer_token_has_no_window_to_sit_inside(): void
    {
        // `actingAs` authenticates without a token row. There is nothing to stamp and nothing
        // that can be stolen and replayed for a week, so the middleware has no question to
        // ask — and says as much rather than refusing a request it cannot reason about.
        $user = $this->userWith(array_keys(Permissions::catalogue()));
        $user->forceFill([
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        self::assertNull(Reauthentication::tokenOf($user));
        self::assertTrue(Reauthentication::isFresh(null));

        $this->actingAs($user)
            ->patchJson('/api/v1/admin/users/'.$user->id, ['name' => 'Renamed'])
            ->assertStatus(200);
    }

    #[Test]
    public function the_confirmation_endpoint_refuses_an_unauthenticated_caller(): void
    {
        $this->postJson('/api/v1/auth/reauthenticate', ['password' => self::PASSWORD])
            ->assertUnauthorized();
    }
}
