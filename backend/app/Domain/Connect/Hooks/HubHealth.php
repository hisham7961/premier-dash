<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Models\ConnectDelivery;
use App\Models\FabricEventTurn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Whether messages and events are worked off: how long the oldest that is due waits, and what waits for a person. In the scope of whoever asks. */
final class HubHealth
{
    /** So long nothing that is due may wait. The clock sends for it each minute. */
    public const BEHIND_MINUTES = 15;

    /** @return array{state: string, minutes: int, due: int, aside: int, held_back: int, checked_at: string} */
    public function now(): array
    {
        $now = CarbonImmutable::now();
        [$oldest, $due, $aside, $held] = [null, 0, 0, 0];

        foreach ([ConnectDelivery::query(), FabricEventTurn::query()] as $all) {
            /** @var Builder<ConnectDelivery>|Builder<FabricEventTurn> $all */
            $row = $all->whereIn('state', [...ConnectDelivery::LIVE, ConnectDelivery::SET_ASIDE])->toBase()->selectRaw(
                "min(due_at) filter (where state in ('waiting', 'working') and due_at <= ?) as oldest, count(*) filter (where state in ('waiting', 'working') and due_at <= ?) as due,
                count(*) filter (where state = 'set_aside') as aside, count(*) filter (where state = 'held_back') as held",
                array_fill(0, 2, $now->utc()->format('Y-m-d H:i:s.uP')),
            )->first();
            $its = $row->oldest === null ? null : CarbonImmutable::parse($row->oldest);
            $oldest = $oldest === null || ($its !== null && $its->lessThan($oldest)) ? $its ?? $oldest : $oldest;
            [$due, $aside, $held] = [$due + (int) $row->due, $aside + (int) $row->aside, $held + (int) $row->held];
        }

        $minutes = $oldest === null ? 0 : max(0, (int) $oldest->diffInMinutes($now));

        return ['state' => $minutes >= self::BEHIND_MINUTES ? 'behind' : ($aside > 0 ? 'aside' : 'fine'), 'minutes' => $minutes, 'due' => $due, 'aside' => $aside, 'held_back' => $held, 'checked_at' => $now->utc()->toIso8601ZuluString()];
    }
}
