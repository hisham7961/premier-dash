<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\NullPushTransport;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushResult;
use App\Domain\Notifications\Push\PushTransport;
use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What happens to a push, and what is recorded about it.
 *
 * The in-app notification is the delivery that counts; a push is a courtesy on top. So the
 * rule these tests hold is that the record never claims more than happened: no transport is
 * "no_transport", not "sent"; a device that has gone is revoked rather than retried forever;
 * and a notification already delivered is never delivered twice.
 */
final class PushDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();
        $this->user = $this->userWith([], [], isOwner: true);
    }

    #[Test]
    public function with_no_transport_the_record_says_so_rather_than_claiming_a_send(): void
    {
        $this->device();
        $notification = $this->notification();

        (new SendPushNotification((int) $notification->id))->handle(new NullPushTransport);

        $notification->refresh();

        self::assertSame('no_transport', $notification->push_result);
        self::assertNull(
            $notification->push_sent_at,
            'A sent-at timestamp for a push that was never sent is a lie the owner cannot see through.',
        );
    }

    #[Test]
    public function a_delivered_push_is_recorded_against_the_notification(): void
    {
        $this->device();
        $notification = $this->notification();

        (new SendPushNotification((int) $notification->id))->handle($this->transport(PushResult::sent('ok')));

        $notification->refresh();

        self::assertSame('sent:1', $notification->push_result);
        self::assertNotNull($notification->push_sent_at);
    }

    #[Test]
    public function a_device_the_service_calls_dead_is_revoked_not_retried(): void
    {
        $device = $this->device();
        $notification = $this->notification();

        (new SendPushNotification((int) $notification->id))
            ->handle($this->transport(PushResult::deadToken('UNREGISTERED')));

        self::assertNotNull(
            $device->refresh()->revoked_at,
            'An uninstalled app means sending to nothing forever unless the token is dropped.',
        );
        self::assertSame('dead_tokens', $notification->refresh()->push_result);
    }

    #[Test]
    public function a_working_device_is_not_revoked_by_a_transient_failure(): void
    {
        $device = $this->device();
        $notification = $this->notification();

        (new SendPushNotification((int) $notification->id))
            ->handle($this->transport(PushResult::failed('HTTP 503', retryable: true)));

        self::assertNull(
            $device->refresh()->revoked_at,
            'Discarding a device over a 502 would silently stop the owner\'s alerts.',
        );
    }

    #[Test]
    public function an_account_with_no_registered_device_is_recorded_as_such(): void
    {
        $notification = $this->notification();

        (new SendPushNotification((int) $notification->id))->handle($this->transport(PushResult::sent()));

        self::assertSame('no_devices', $notification->refresh()->push_result);
    }

    #[Test]
    public function an_already_delivered_notification_is_not_delivered_again(): void
    {
        $this->device();
        $notification = $this->notification();
        $notification->forceFill([
            'push_sent_at' => CarbonImmutable::now(),
            'push_result' => 'sent:1',
        ])->save();

        $transport = $this->transport(PushResult::sent());
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(0, $transport->sendCount, 'A queue retry must not re-send a push.');
    }

    #[Test]
    public function a_revoked_device_receives_nothing(): void
    {
        $this->device()->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
        $notification = $this->notification();

        $transport = $this->transport(PushResult::sent());
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(0, $transport->sendCount);
        self::assertSame('no_devices', $notification->refresh()->push_result);
    }

    #[Test]
    public function the_push_never_repeats_what_the_in_app_notification_says(): void
    {
        // Every type, not only the one that was convenient. The previous version of this test
        // set a body of 'KWD 12,500.000 from Gulfline Trading' and then asserted only that the
        // *data* map had no `amount` key — so it passed while that exact sentence was being
        // displayed on lock screens and sent through Google.
        $notification = $this->notification();
        $notification->forceFill([
            'title' => 'Stock low: Insulin Glargine 100IU',
            'title_ar' => 'انخفاض المخزون: إنسولين جلارجين',
            'body' => 'KWD 12,500.000 from Gulfline Trading',
            'body_ar' => '12,500.000 د.ك من جلف لاين للتجارة',
            'data' => ['amount' => '12500.000000', 'currency' => 'KWD', 'customer' => 'Gulfline Trading'],
        ])->save();

        foreach (NotificationTypes::keys() as $type) {
            // The row is reused rather than re-created: a notification carries a dedupe key
            // that is unique per person, and what is under test is the mapping from type to
            // push text, not the table.
            $notification->type = $type;

            foreach (['ar', 'en'] as $locale) {
                $message = PushMessage::from($notification, $locale);
                $wire = $message->title.' '.$message->body.' '.implode(' ', $message->data);

                foreach (['12,500', '12500', 'Gulfline', 'جلف لاين', 'Insulin', 'إنسولين'] as $leak) {
                    self::assertStringNotContainsString(
                        $leak,
                        $wire,
                        sprintf('%s/%s put "%s" on the wire.', $type, $locale, $leak),
                    );
                }

                self::assertNotSame((string) $notification->body, $message->body);
                self::assertNotSame((string) $notification->title, $message->title);
                self::assertNotSame('', $message->title);
                self::assertNotSame('', $message->body);
            }
        }
    }

    #[Test]
    public function the_push_carries_an_identifier_so_the_app_can_open_the_right_screen(): void
    {
        $notification = $this->notification();

        $message = PushMessage::from($notification, 'en');

        self::assertSame((string) $notification->id, $message->data['notification_id']);
        self::assertSame('/orders/1', $message->data['deep_link']);
        self::assertArrayNotHasKey(
            'amount',
            $message->data,
            'The data payload is for opening the right screen, not for carrying the ledger.',
        );
        self::assertSame(NotificationTypes::LARGE_ORDER, $message->collapseKey);
    }

    #[Test]
    public function the_push_speaks_the_devices_own_language(): void
    {
        $notification = $this->notification();

        self::assertSame('طلب كبير مؤكد', PushMessage::from($notification, 'ar')->title);
        self::assertSame('Large order confirmed', PushMessage::from($notification, 'en')->title);
    }

    // ── Builders ─────────────────────────────────────────────────────────────────

    private function device(string $platform = 'ios', string $locale = 'ar'): DeviceToken
    {
        return DeviceToken::query()->create([
            'user_id' => $this->user->id,
            'token' => 'token-'.bin2hex(random_bytes(8)),
            'token_hash' => hash('sha256', 'token-'.bin2hex(random_bytes(8))),
            'platform' => $platform,
            'app_version' => '1.0.0',
            'locale' => $locale,
            'last_seen_at' => CarbonImmutable::now(),
        ]);
    }

    private function notification(): Notification
    {
        return Notification::query()->create([
            'user_id' => $this->user->id,
            'type' => NotificationTypes::LARGE_ORDER,
            'severity' => 'success',
            'title' => 'Order SO1 confirmed',
            'title_ar' => 'تم تأكيد الطلب SO1',
            'body' => 'A customer ordered something.',
            'body_ar' => 'طلب عميل شيئاً ما.',
            'dedupe_key' => 'sales_order:1:confirmed',
            'deep_link' => '/orders/1',
        ]);
    }

    /**
     * A transport that answers with whatever the test says and counts its calls.
     */
    private function transport(PushResult $result): PushTransport
    {
        return new class($result) implements PushTransport
        {
            public int $sendCount = 0;

            public function __construct(private readonly PushResult $result) {}

            public function send(DeviceToken $device, PushMessage $message): PushResult
            {
                $this->sendCount++;

                return $this->result;
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function name(): string
            {
                return 'test';
            }
        };
    }
}
