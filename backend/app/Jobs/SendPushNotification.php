<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushTransport;
use App\Models\DeviceToken;
use App\Models\Notification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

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
        $notification = Notification::find($this->notificationId);

        if ($notification === null) {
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

    private function record(Notification $notification, string $result, bool $sent): void
    {
        $notification->forceFill([
            'push_result' => substr($result, 0, 24),
            'push_sent_at' => $sent ? CarbonImmutable::now() : null,
        ])->save();
    }
}
