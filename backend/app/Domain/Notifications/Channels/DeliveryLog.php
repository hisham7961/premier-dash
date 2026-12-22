<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\Redactor;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
        return self::counted($this->attempts()
            ->where('notification_deliveries.attempted_at', '>=', $from)
            ->when($types !== null, static fn ($query) => $query->whereIn('notifications.type', $types))
            ->get());
    }

    /**
     * What became of the notices each scheduled look led to: how many were written, to how many
     * people, how often a channel was tried with them and how often one said they arrived.
     *
     * @param  list<int>  $runIds
     * @return array<int, array{notices: int, people: int, attempts: int, receipts: int, by_channel: array<string, array<string, int>>}>
     */
    public function aboutLooks(array $runIds): array
    {
        $types = [NotificationTypes::LEGAL_MONITORING, NotificationTypes::LEGAL_REGULATION_CHANGED];
        $of = "(notifications.data->>'run_id')::bigint";
        $theirs = static fn ($query) => $query->whereIn('notifications.type', $types)->whereIn(DB::raw($of), $runIds);

        $written = $theirs(Notification::query())->groupByRaw($of)
            ->selectRaw($of.' as run, count(*) as notices, count(distinct notifications.user_id) as people')
            ->toBase()->get()->keyBy('run');
        $tried = $theirs($this->attempts())->groupByRaw($of)->selectRaw($of.' as run')->get()->groupBy('run');

        $told = [];

        foreach ($runIds as $id) {
            $told[$id] = [
                'notices' => (int) ($written->get($id)->notices ?? 0),
                'people' => (int) ($written->get($id)->people ?? 0),
                ...self::counted($tried->get($id, collect())),
            ];
        }

        return $told;
    }

    private function attempts(): Builder
    {
        return NotificationDelivery::query()
            ->join('notifications', 'notifications.id', '=', 'notification_deliveries.notification_id')
            ->groupBy('notification_deliveries.channel', 'notification_deliveries.outcome')
            ->selectRaw('notification_deliveries.channel, notification_deliveries.outcome, '
                .'count(*) as attempts, count(notification_deliveries.receipt) as receipts')
            ->toBase();
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array{attempts: int, receipts: int, by_channel: array<string, array<string, int>>}
     */
    private static function counted(Collection $rows): array
    {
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
