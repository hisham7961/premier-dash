<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Support\Redactor;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use Carbon\CarbonImmutable;

/**
 * Writes down every attempt, and counts them.
 */
final class DeliveryLog
{
    public function record(Notification $notification, Channel $channel, DeliveryAttempt $attempt): NotificationDelivery
    {
        return NotificationDelivery::query()->create([
            'notification_id' => $notification->id,
            'channel' => $channel->key(),
            'driver' => mb_substr($channel->name(), 0, 32),
            'outcome' => $attempt->outcome,
            'receipt' => $attempt->receipt === null ? null : mb_substr($attempt->receipt, 0, 191),
            'detail' => $attempt->detail === null ? null : mb_substr(Redactor::string($attempt->detail), 0, 191),
            'attempted_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * What happened to the notices raised from a moment on, by channel and outcome.
     *
     * Attempts and receipts are two counts. A notice held for quiet hours is an attempt nobody
     * received, and adding it to the deliveries is the misreading this table was made to end.
     *
     * @param  list<string>|null  $types
     * @return array{attempts: int, receipts: int, by_channel: array<string, array<string, int>>}
     */
    public function since(CarbonImmutable $from, ?array $types = null): array
    {
        $rows = NotificationDelivery::query()
            ->join('notifications', 'notifications.id', '=', 'notification_deliveries.notification_id')
            ->where('notification_deliveries.attempted_at', '>=', $from)
            ->when($types !== null, static fn ($query) => $query->whereIn('notifications.type', $types))
            ->groupBy('notification_deliveries.channel', 'notification_deliveries.outcome')
            ->selectRaw('notification_deliveries.channel, notification_deliveries.outcome, '
                .'count(*) as attempts, count(notification_deliveries.receipt) as receipts')
            ->toBase()
            ->get();

        $byChannel = [];

        foreach ($rows as $row) {
            $byChannel[(string) $row->channel][(string) $row->outcome] = (int) $row->attempts;
        }

        ksort($byChannel);

        return [
            'attempts' => (int) $rows->sum('attempts'),
            'receipts' => (int) $rows->sum('receipts'),
            'by_channel' => $byChannel,
        ];
    }
}
