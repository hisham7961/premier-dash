<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Hub;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\HubWords;
use App\Models\ConnectDelivery;
use App\Models\FabricEvent;
use App\Models\FabricEventReplay;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use App\Models\User;
use Carbon\CarbonImmutable;

/** Events and messages as they are told. Whoever may not read what one rests on learns that it happened, and nothing of what it says. */
final class EventAnswer
{
    /** @var array<string, bool> */
    private array $holds = [];

    /** @return array<string, mixed> */
    public function line(FabricEvent $event, User $reader): array
    {
        $type = EventType::of($event->type);
        $needs = $type->needs();
        $isOpen = $needs === null || $this->holds($reader, $needs, (int) $event->legal_entity_id);

        return [
            'id' => (int) $event->id,
            'type' => ['code' => $event->type] + EventType::names($event->type),
            'severity' => HubWords::of('severity', $event->severity),
            'occurred_at' => self::at($event->occurred_at), 'received_at' => self::at($event->received_at),
            'source' => $event->connectSource === null ? null : ['id' => (int) $event->connectSource->id, 'name' => $event->connectSource->name],
            'about' => $event->about === null ? null : ['code' => $event->about] + (HubWords::dataset($event->about) ?? ['en' => $event->about, 'ar' => $event->about]),
            'about_key' => $isOpen ? $event->about_key : null,
            'facts' => $isOpen ? HubWords::facts($type, $event->facts) : [],
            'is_withheld' => ! $isOpen,
            'turns' => $event->turns->sortBy('hearer')->map(static fn (FabricEventTurn $one): array => [
                'hearer' => HubWords::of('hearers', $one->hearer), 'state' => HubWords::of('turn', $one->state), 'why' => HubWords::why($one->why), 'came' => HubWords::came($one->came), 'tries' => $one->tries,
                'next_at' => in_array($one->state, FabricEventTurn::LIVE, true) ? self::at($one->due_at) : null, 'ended_at' => self::at($one->ended_at),
            ])->values()->all(),
        ];
    }

    /**
     * A message as whoever sees the center may read it. The number of what it is about is for those who may read its area.
     *
     * @return array<string, mixed>
     */
    public function message(ConnectDelivery $one, User $reader, bool $mayPlay): array
    {
        $needs = $one->dataset === null ? null : (Datasets::all()[$one->dataset] ?? null)?->permission;
        $isOpen = $one->key === null || ($needs !== null && $this->holds($reader, $needs, (int) $one->legal_entity_id));

        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'state' => HubWords::of('message', $one->state), 'why' => HubWords::why($one->why, $one->detail), 'tries' => $one->tries, 'times' => $one->times,
            'dataset' => $one->dataset === null ? null : ['code' => $one->dataset] + (HubWords::dataset($one->dataset) ?? ['en' => $one->dataset, 'ar' => $one->dataset]), 'key' => $isOpen ? $one->key : null, 'is_withheld' => ! $isOpen,
            'said_at' => self::at($one->said_at), 'received_at' => self::at($one->received_at), 'worked_at' => self::at($one->worked_at),
            'next_at' => in_array($one->state, [ConnectDelivery::WAITING, ConnectDelivery::HELD_BACK], true) ? self::at($one->due_at) : null,
            'read' => array_map(static fn (string $what, int $many): array => HubWords::of('read', $what) + ['count' => $many], array_keys($one->came), array_values($one->came)),
            'may' => $mayPlay && $one->state === ConnectDelivery::SET_ASIDE && $one->key !== null ? ['again'] : [],
        ];
    }

    /**
     * @param  iterable<FabricEventReplayed>  $items
     * @return array<string, mixed>
     */
    public function replay(FabricEventReplay $replay, iterable $items, bool $isEach = true): array
    {
        $items = collect($items);

        return [
            'id' => (int) $replay->id, 'why' => $replay->why, 'hearer' => $replay->hearer === null ? null : HubWords::of('hearers', $replay->hearer),
            'by' => $replay->asker === null ? null : ['id' => (int) $replay->asker->id, 'name' => $replay->asker->name], 'at' => self::at($replay->asked_at),
            'events' => $items->unique('fabric_event_id')->count(), 'under_way' => $items->whereNull('came')->count(),
            'came' => $items->whereNotNull('came')->countBy('came')->map(static fn (int $many, string $came): array => HubWords::of('replayed', $came) + ['count' => $many])->values()->all(),
            ...($isEach ? ['each' => $items->map(static fn (FabricEventReplayed $one): array => [
                'event_id' => (int) $one->fabric_event_id, 'hearer' => HubWords::of('hearers', $one->hearer), 'what' => HubWords::of('foreseen', $one->foreseen),
                'came' => $one->came === null ? null : HubWords::of('replayed', $one->came), 'why' => HubWords::why($one->why),
            ])->values()->all()] : []),
        ];
    }

    /** @return list<string> */
    public function may(User $reader, int $company): array
    {
        return array_keys(array_filter([
            'again' => $this->holds($reader, Permissions::ENTERPRISE_REPROCESS, $company), 'choose' => $this->holds($reader, Permissions::ENTERPRISE_ADMINISTER, $company), 'connect' => $this->holds($reader, Permissions::ENTERPRISE_CONNECT, $company),
        ]));
    }

    public function holds(User $reader, string $permission, int $company): bool
    {
        return $this->holds["{$reader->id}:{$company}:{$permission}"] ??= CompanyAuthority::holdsForEntity($reader, $permission, $company);
    }

    public static function at(?CarbonImmutable $at): ?string
    {
        return $at?->utc()->toIso8601ZuluString();
    }
}
