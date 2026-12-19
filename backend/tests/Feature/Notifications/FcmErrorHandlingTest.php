<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\FcmPushTransport;
use App\Domain\Notifications\Push\GoogleServiceAccount;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushResult;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which failures mean "this device is gone" and which mean "this message was wrong".
 *
 * Google lists INVALID_ARGUMENT among its token errors, but it is the generic 400 for a
 * malformed request: a title that is too long, a data value that is not a string, a bad
 * android block. Every device gets the same answer to a bad payload, so reading it as a
 * token verdict revoked every device the owner had, on every send, over a defect in this
 * codebase — leaving them with no notifications at all and nothing saying why.
 */
final class FcmErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    private DeviceToken $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();

        config([
            'premier.notifications.fcm_enabled' => true,
            'premier.notifications.fcm_project_id' => 'premier-test',
        ]);

        // accessToken() returns a cached token before it reads the key file, so no service
        // account and no call to Google is needed to exercise the error handling.
        Cache::put('fcm:access_token', 'test-access-token', 3600);
        $this->app->bind(GoogleServiceAccount::class, fn () => new GoogleServiceAccount('/nonexistent.json'));

        $user = User::factory()->create();

        $this->device = DeviceToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'device-token'),
            'token' => 'device-token',
            'platform' => 'ios',
            'device_name' => 'Owner iPhone',
        ]);
    }

    #[Test]
    public function an_unregistered_token_is_a_dead_device(): void
    {
        $result = $this->sendWith(404, 'UNREGISTERED');

        self::assertTrue($result->tokenIsDead);
        self::assertFalse($result->retryable);
    }

    #[Test]
    public function a_token_from_another_firebase_project_is_a_dead_device(): void
    {
        self::assertTrue($this->sendWith(403, 'SENDER_ID_MISMATCH')->tokenIsDead);
    }

    #[Test]
    public function a_payload_the_service_rejects_does_not_revoke_the_device(): void
    {
        $result = $this->sendWith(400, 'INVALID_ARGUMENT');

        self::assertFalse(
            $result->tokenIsDead,
            'A message this codebase built wrong is not evidence that the phone is gone.',
        );
        self::assertSame('failed', $result->status);
        self::assertFalse($result->retryable, 'A retry would send the same bytes.');
        self::assertStringContainsString('payload fault', (string) $result->detail);
    }

    #[Test]
    public function a_server_error_is_retried_and_keeps_the_device(): void
    {
        $result = $this->sendWith(503, 'UNAVAILABLE');

        self::assertFalse($result->tokenIsDead);
        self::assertTrue($result->retryable);
    }

    #[Test]
    public function a_rate_limit_is_retried_and_keeps_the_device(): void
    {
        $result = $this->sendWith(429, 'QUOTA_EXCEEDED');

        self::assertFalse($result->tokenIsDead);
        self::assertTrue($result->retryable);
    }

    private function sendWith(int $status, string $errorCode): PushResult
    {
        Http::fake([
            'fcm.googleapis.com/*' => Http::response([
                'error' => [
                    'status' => $errorCode,
                    'details' => [['errorCode' => $errorCode]],
                ],
            ], $status),
        ]);

        $notification = Notification::query()->create([
            'user_id' => $this->device->user_id,
            'type' => NotificationTypes::LARGE_ORDER,
            'severity' => 'success',
            'dedupe_key' => 'sales_order:1:confirmed',
            'title' => 'Order SO-1 confirmed',
            'title_ar' => 'تم تأكيد الطلب SO-1',
            'body' => '6,000.000 KWD from Orion Medical Centre.',
            'body_ar' => '6,000.000 د.ك من مركز أوريون الطبي.',
            'data' => [],
        ]);

        return app(FcmPushTransport::class)->send($this->device, PushMessage::from($notification));
    }
}
