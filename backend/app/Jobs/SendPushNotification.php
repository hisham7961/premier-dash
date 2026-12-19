<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushTransport;
use App\Models\DeviceToken;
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

        $permitted = Notification::query()
            ->visibleTo($recipient, app(CompanyContext::class)->resolve($recipient)->ids())
            ->whereKey($this->notificationId)
            ->exists();

        if (! $permitted) {
            // Stated rather than silent: an alert that was not sent because access changed is
            // a thing an owner reading the notification history should be able to see.
            $this->record($notification, 'no_longer_permitted', sent: false);

            return;
        }

        if ($notification->push_sent_at !== null) {
            return; // Already delivered; a retry must not double-send.
        }

        if (! $transport->isConfigured()) {
            $this->record($notification, 'no_transport', sent: false);

            return;
        }

        $devices = DeviceToken::query()
            ->where('user_id', $notification->user_id)
            ->whereNull('revoked_at')
            ->get();

        if ($devices->isEmpty()) {
            $this->record($notification, 'no_devices', sent: false);

            return;
        }

        $sent = 0;
        $dead = 0;
        $retryable = false;
        $lastError = null;

        foreach ($devices as $device) {
            $locale = $this->localeFor($device);
            $result = $transport->send($device, PushMessage::from($notification, $locale));

            if ($result->wasSent()) {
                $sent++;
                $device->forceFill(['last_seen_at' => CarbonImmutable::now()])->save();

                continue;
            }

            if ($result->tokenIsDead) {
                $dead++;
                $device->forceFill(['revoked_at' => CarbonImmutable::now()])->save();

                Log::info('push.token_revoked', [
                    'user_id' => $notification->user_id,
                    'platform' => $device->platform,
                    'reason' => $result->detail,
                ]);

                continue;
            }

            $retryable = $retryable || $result->retryable;
            $lastError = $result->detail;
        }

        if ($sent > 0) {
            $this->record($notification, "sent:{$sent}", sent: true);

            return;
        }

        if ($retryable && $this->attempts() < $this->tries) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);

            return;
        }

        $this->record($notification, $dead > 0 && $lastError === null ? 'dead_tokens' : 'failed', sent: false);

        if ($lastError !== null) {
            Log::warning('push.failed', [
                'notification_id' => $notification->id,
                'devices' => $devices->count(),
                'error' => $lastError,
            ]);
        }
    }

    /**
     * The language the push should speak: the device's own, falling back to the application
     * default. A notification in the wrong language is read as spam.
     */
    private function localeFor(DeviceToken $device): string
    {
        $locale = substr((string) ($device->locale ?? ''), 0, 2);

        return in_array($locale, (array) config('premier.supported_locales', ['ar', 'en']), true)
            ? $locale
            : (string) config('app.locale', 'ar');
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
