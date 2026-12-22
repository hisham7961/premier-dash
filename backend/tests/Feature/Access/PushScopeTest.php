<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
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
 * A push re-asks the company question the in-app list asks — V3 §31.
 *
 * `Notification::scopeVisibleTo()` exists to apply one predicate: the notification's company
 * must still be one the recipient holds. The in-app list applies it on every read.
 * `SendPushNotification` loaded the row by id and selected devices by `user_id`, so the one
 * predicate the scope exists for was absent from the push path entirely.
 *
 * The window is small and real: `NotificationDispatcher` dispatches immediately after
 * `firstOrCreate` and outside any transaction, and the job's backoff is 30 then 300 seconds.
 * In that window one generic alert line — "Large order confirmed" — arrives on the recipient's
 * own phone about a company whose grant has just been withdrawn, naming a company id they can
 * no longer resolve, while the list inside the app refuses the same row.
 *
 * The scope read here is the GRANT and not the reader's current selection, deliberately: the
 * question is whether they may still see this company at all, not which one they are looking
 * at. A push narrowed to the selected company would stop alerts about the others.
 */
final class PushScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    /**
     * Holds the permission the alert's own type costs. The type is asked for at send time now, as the
     * company is, so a recipient without it would be refused for that and not for what is under test.
     */
    private function recipient(array $companies): User
    {
        return $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], $companies);
    }

    private function device(User $user): DeviceToken
    {
        $token = 'token-'.bin2hex(random_bytes(8));

        return DeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'platform' => 'ios',
            'app_version' => '1.0.0',
            'locale' => 'ar',
            'last_seen_at' => CarbonImmutable::now(),
        ]);
    }

    private function notification(User $user, ?int $companyId): Notification
    {
        return Notification::query()->create([
            'user_id' => $user->id,
            'company_id' => $companyId,
            'type' => NotificationTypes::LARGE_ORDER,
            'severity' => 'success',
            'title' => 'Order SO1 confirmed',
            'title_ar' => 'تم تأكيد الطلب SO1',
            'body' => 'A customer ordered something.',
            'body_ar' => 'طلب عميل شيئاً ما.',
            'dedupe_key' => 'sales_order:'.uniqid().':confirmed',
            'deep_link' => '/orders/1',
        ]);
    }

    /** @return PushTransport&object{sendCount: int} */
    private function transport(): PushTransport
    {
        return new class implements PushTransport
        {
            public int $sendCount = 0;

            public function send(DeviceToken $device, PushMessage $message): PushResult
            {
                $this->sendCount++;

                return PushResult::sent('ok');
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

    #[Test]
    public function a_push_is_not_sent_once_the_company_grant_is_withdrawn(): void
    {
        $recipient = $this->recipient([$this->first, $this->second]);
        $this->device($recipient);

        $notification = $this->notification($recipient, $this->second);

        // Withdrawn between the row being written and the job running.
        $recipient->companies()->sync([$this->first]);

        $transport = $this->transport();
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(0, $transport->sendCount, 'the alert went to the phone anyway');
        self::assertSame('no_longer_permitted', $notification->refresh()->push_result);
        self::assertNull($notification->push_sent_at);
    }

    /** The same rule for the other half of the grant: the permission the alert's type costs. */
    #[Test]
    public function a_push_is_not_sent_once_the_permission_behind_its_type_is_withdrawn(): void
    {
        $recipient = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first]);
        $this->device($recipient);

        $notification = $this->notification($recipient, $this->first);

        $transport = $this->transport();
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(0, $transport->sendCount, 'a sales alert went to somebody who may not read sales');
        self::assertSame('no_longer_permitted', $notification->refresh()->push_result);
    }

    /** The control: a company the recipient still holds is still pushed. */
    #[Test]
    public function a_push_about_a_company_the_recipient_still_holds_is_sent(): void
    {
        $recipient = $this->recipient([$this->first, $this->second]);
        $this->device($recipient);

        $notification = $this->notification($recipient, $this->second);

        $transport = $this->transport();
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(1, $transport->sendCount);
        self::assertNotNull($notification->refresh()->push_sent_at);
    }

    /**
     * And a notification about no company in particular — a security event, a sync failure —
     * is unaffected, because `visibleTo()` keeps a null company for everyone.
     */
    #[Test]
    public function a_notification_about_no_company_is_still_pushed(): void
    {
        $recipient = $this->recipient([$this->first]);
        $this->device($recipient);

        $notification = $this->notification($recipient, null);
        $recipient->companies()->sync([]);

        $transport = $this->transport();
        (new SendPushNotification((int) $notification->id))->handle($transport);

        self::assertSame(1, $transport->sendCount);
    }

    /**
     * A push that exhausts its three tries says so. `RunReportExport` was the only job in
     * `app/Jobs/` with a `failed()` hook, so a push that failed retryably three times left
     * `push_result` null forever — indistinguishable from one never attempted.
     */
    #[Test]
    public function a_push_that_exhausts_its_retries_records_the_outcome(): void
    {
        $recipient = $this->recipient([$this->first]);
        $this->device($recipient);

        $notification = $this->notification($recipient, $this->first);

        (new SendPushNotification((int) $notification->id))->failed(new \RuntimeException('gateway down'));

        self::assertSame('failed', $notification->refresh()->push_result);
        self::assertNull($notification->push_sent_at);
    }

    /** And one that was delivered before the retries ran out keeps its delivery. */
    #[Test]
    public function a_delivered_push_is_not_overwritten_by_the_failure_hook(): void
    {
        $recipient = $this->recipient([$this->first]);
        $this->device($recipient);

        $notification = $this->notification($recipient, $this->first);

        $transport = $this->transport();
        (new SendPushNotification((int) $notification->id))->handle($transport);

        $sentAt = $notification->refresh()->push_sent_at;
        self::assertNotNull($sentAt);

        (new SendPushNotification((int) $notification->id))->failed(null);

        self::assertNotNull($notification->refresh()->push_sent_at);
        self::assertNotSame('failed', $notification->push_result);
    }
}
