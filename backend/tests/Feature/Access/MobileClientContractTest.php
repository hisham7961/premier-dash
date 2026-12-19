<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\DeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * The exact request bodies the Flutter app sends.
 *
 * Both endpoints below already had tests, and both tests passed while the app could not use
 * the endpoint at all: the tests posted the field names the server wanted rather than the
 * ones the client sent. A contract between two codebases is only tested when one side's
 * literal payload is pushed through the other side, so these tests are written from
 * `mobile/lib/data/repositories.dart` outwards and must be updated whenever it changes.
 */
final class MobileClientContractTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    #[Test]
    public function the_payload_the_app_sends_completes_a_two_factor_sign_in(): void
    {
        // Every account with a second factor was locked out of the app: the app posted
        // `challenge`, the endpoint requires `challenge_token`, and the resulting 422 was
        // shown as "that code is not correct" — so the owner would have blamed their
        // authenticator rather than the client.
        $secret = (new Google2FA)->generateSecretKey(32);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $user->forceFill([
            'password' => Hash::make('Correct-Horse-Battery-9!'),
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        // AuthRepository.signIn()
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Correct-Horse-Battery-9!',
            'device_name' => 'iPhone 15 Pro',
        ]);

        $login->assertOk();
        $login->assertJson(['two_factor_required' => true]);

        $challenge = $login->json('challenge_token');
        self::assertIsString($challenge, 'The app reads challenge_token from the login response.');

        // AuthRepository.twoFactor()
        $exchange = $this->postJson('/api/v1/auth/login/two-factor', [
            'challenge_token' => $challenge,
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ]);

        $exchange->assertOk();
        self::assertIsString($exchange->json('token'), 'The exchange must hand back an API token.');

        // And the token actually opens a screen, which is the only proof that matters.
        $this->withToken((string) $exchange->json('token'))
            ->getJson('/api/v1/dashboard')
            ->assertOk();
    }

    #[Test]
    public function the_registration_payload_the_app_sends_is_accepted(): void
    {
        // The app posted {name, platform, push_token}; the endpoint requires {token,
        // platform}. No device could ever have registered, so no push could ever have been
        // delivered to a handset.
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        // AuthRepository.registerDevice()
        $response = $this->actingAs($user)->postJson('/api/v1/auth/devices', [
            'token' => str_repeat('a', 152),
            'platform' => 'ios',
            'device_name' => "Owner's iPhone",
            'locale' => 'ar',
            'app_version' => '1.0.0',
            'os_version' => '18.2',
            'device_model' => 'iPhone16,1',
        ]);

        $response->assertCreated();

        $device = DeviceToken::query()->where('user_id', $user->id)->sole();

        self::assertSame(str_repeat('a', 152), $device->token);
        self::assertSame('ios', $device->platform);
        self::assertSame("Owner's iPhone", $device->device_name);
        // Without this the column stayed null and every push fell back to the application
        // default language, whatever the handset was set to.
        self::assertSame('ar', $device->locale);
        self::assertNull($device->revoked_at);
    }

    #[Test]
    public function a_second_registration_of_the_same_handset_updates_one_row(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $body = [
            'token' => str_repeat('b', 152),
            'platform' => 'ios',
            'device_name' => "Owner's iPhone",
            'locale' => 'ar',
        ];

        $this->actingAs($user)->postJson('/api/v1/auth/devices', $body)->assertCreated();

        // The owner switches the handset to English; the same push token comes back.
        $this->actingAs($user)
            ->postJson('/api/v1/auth/devices', [...$body, 'locale' => 'en'])
            ->assertOk();

        $device = DeviceToken::query()->where('user_id', $user->id)->sole();
        self::assertSame('en', $device->locale);
    }

    #[Test]
    public function a_client_too_old_to_send_a_locale_does_not_erase_the_one_on_record(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $body = [
            'token' => str_repeat('c', 152),
            'platform' => 'android',
            'device_name' => 'Pixel 9',
        ];

        $this->actingAs($user)->postJson('/api/v1/auth/devices', [...$body, 'locale' => 'ar'])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/auth/devices', $body)->assertOk();

        self::assertSame('ar', DeviceToken::query()->where('user_id', $user->id)->sole()->locale);
    }
}
