<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\Channels\DeliveryAttempt;
use App\Domain\Notifications\Channels\DeliveryLog;
use App\Domain\Notifications\Channels\PushChannel;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\Push\PushTransport;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mirrors one in-app notification to that person's registered devices.
 *
 * The in-app record is written first and is the source of truth; this is a best-effort
 * delivery on top of it. A push that fails permanently is recorded on the notification and
 * nothing is lost — the alert is still there when the app opens.
 *
 * A token the push service calls dead is revoked rather than retried. Retrying a token for
 * an app that has been uninstalled means sending to nothing until somebody notices.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public readonly int $notificationId)
    {
        $this->onQueue('notifications');
    }

    public function handle(PushTransport $transport): void
    {
        /*
         * Loaded through the scope the read path applies, not by id.
         *
         * `Notification::scopeVisibleTo()` exists to apply one predicate — the notification's
         * company must still be one the recipient holds — and the push path did not apply it.
         * It loaded the row by id and selected devices by `user_id`, so in the seconds or
         * minutes between `NotificationDispatcher` creating the row and this job running, a
         * grant withdrawn in between did not stop the alert: it arrived on the recipient's own
         * phone naming a company they can no longer resolve. The in-app list refuses the same
         * row; the phone did not.
         *
         * The scope is resolved fresh here rather than carried on the job, because the point is
         * that it may have changed since the job was queued.
         */
        $notification = Notification::query()->whereKey($this->notificationId)->first();

        if ($notification === null) {
            return;
        }

        $recipient = User::query()->find($notification->user_id);

        if ($recipient === null) {
            $this->record($notification, 'no_recipient', sent: false);

            return;
        }

        $channel = new PushChannel($transport);
        $log = app(DeliveryLog::class);

        // Company, legal entity and the type's own permission, all three as they stand now.
        $permitted = NoticeAccess::readableBy(
            $recipient,
            app(CompanyContext::class)->resolve($recipient)->ids(),
        )->whereKey($this->notificationId)->exists();

        if (! $permitted) {
            // Stated rather than silent: an alert that was not sent because access changed is
            // a thing an owner reading the notification history should be able to see.
            $this->record($notification, 'no_longer_permitted', sent: false);
            $log->record($notification, $channel, DeliveryAttempt::notPermitted());

            return;
        }

        if ($notification->push_sent_at !== null) {
            return; // Already delivered; a retry must not double-send.
        }

        $attempts = $channel->send($notification, $recipient);

        foreach ($attempts as $attempt) {
            $log->record($notification, $channel, $attempt);
        }

        $first = $attempts[0]->outcome ?? DeliveryAttempt::NO_ADDRESS;

        if ($first === DeliveryAttempt::NOT_CONFIGURED) {
            $this->record($notification, 'no_transport', sent: false);

            return;
        }

        if ($first === DeliveryAttempt::NO_ADDRESS) {
            $this->record($notification, 'no_devices', sent: false);

            return;
        }

        $sent = count(array_filter($attempts, static fn (DeliveryAttempt $a): bool => $a->wasAccepted()));
        $failures = array_filter($attempts, static fn (DeliveryAttempt $a): bool => $a->outcome === DeliveryAttempt::FAILED);
        $retryable = array_filter($failures, static fn (DeliveryAttempt $a): bool => $a->retryable) !== [];

        if ($sent > 0) {
            $this->record($notification, "sent:{$sent}", sent: true);

            return;
        }

        if ($retryable && $this->attempts() < $this->tries) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);

            return;
        }

        $this->record($notification, $failures === [] ? 'dead_tokens' : 'failed', sent: false);

        if ($failures !== []) {
            Log::warning('push.failed', [
                'notification_id' => $notification->id,
                'devices' => count($attempts),
                'error' => end($failures)->detail,
            ]);
        }
    }

    /**
     * The last word on a push that exhausted its three tries.
     *
     * Without this a push that failed retryably three times left `push_result` null forever —
     * indistinguishable from one that was never attempted. `RunReportExport` was the only job
     * in this directory with a `failed()` hook, and this is the other one that records an
     * outcome somebody reads.
     */
    public function failed(?Throwable $e): void
    {
        $notification = Notification::query()->whereKey($this->notificationId)->first();

        if ($notification === null || $notification->push_sent_at !== null) {
            return;
        }

        $this->record($notification, 'failed', sent: false);

        Log::warning('Push delivery exhausted its retries.', [
            'notification_id' => $this->notificationId,
            'reason' => $e === null ? null : $e::class,
        ]);
    }

    private function record(Notification $notification, string $result, bool $sent): void
    {
        $notification->forceFill([
            'push_result' => substr($result, 0, 24),
            'push_sent_at' => $sent ? CarbonImmutable::now() : null,
        ])->save();
    }
}
