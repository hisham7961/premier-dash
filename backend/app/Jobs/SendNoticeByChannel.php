<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\Channels\ChannelRegistry;
use App\Domain\Notifications\Channels\DeliveryAttempt;
use App\Domain\Notifications\Channels\DeliveryLog;
use App\Domain\Notifications\NoticeAccess;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Carries one notice to one person on a channel that is neither the inbox nor a phone.
 *
 * The push has a job of its own because it also settles `push_result` on the notice. Everything
 * else needs only this: ask again whether the person may read the notice, try, and write down what
 * came of it.
 */
class SendNoticeByChannel implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(
        public readonly int $notificationId,
        public readonly string $channel,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(ChannelRegistry $channels, DeliveryLog $log, CompanyContext $companies): void
    {
        $notification = Notification::query()->whereKey($this->notificationId)->first();
        $recipient = $notification === null ? null : User::query()->find($notification->user_id);

        if ($notification === null || $recipient === null || $this->alreadyTaken()) {
            return;
        }

        $channel = $channels->get($this->channel);

        $permitted = NoticeAccess::readableBy($recipient, $companies->resolve($recipient)->ids())
            ->whereKey($this->notificationId)
            ->exists();

        if (! $permitted) {
            $log->record($notification, $channel, DeliveryAttempt::notPermitted());

            return;
        }

        $retry = false;

        foreach ($channel->send($notification, $recipient) as $attempt) {
            $log->record($notification, $channel, $attempt);
            $retry = $retry || $attempt->retryable;
        }

        if ($retry && $this->attempts() < $this->tries) {
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }

    /** A worker that died after its first try leaves nothing else to say how it ended. */
    public function failed(?Throwable $e): void
    {
        $notification = Notification::query()->whereKey($this->notificationId)->first();

        if ($notification === null || $this->alreadyTaken()) {
            return;
        }

        app(DeliveryLog::class)->record(
            $notification,
            app(ChannelRegistry::class)->get($this->channel),
            DeliveryAttempt::failed($e === null ? null : class_basename($e)),
        );
    }

    private function alreadyTaken(): bool
    {
        return NotificationDelivery::query()
            ->where('notification_id', $this->notificationId)
            ->where('channel', $this->channel)
            ->where('outcome', DeliveryAttempt::ACCEPTED)
            ->exists();
    }
}
