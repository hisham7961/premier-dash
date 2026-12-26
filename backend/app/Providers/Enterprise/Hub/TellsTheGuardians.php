<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Hub;

use App\Domain\Fabric\Events\Heard;
use App\Domain\Fabric\Events\Hears;
use App\Domain\Fabric\Events\WhatFollows;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Change;
use App\Models\FabricEvent;
use App\Models\LegalEntity;

/** The guardians, and every other part of the older center that hears of a change, learn that a source told something. Whether there is anything to it they work out themselves. */
final readonly class TellsTheGuardians implements Hears
{
    public function __construct(private WhatFollows $follows, private Changes $changes, private StrategySwitch $switch) {}

    public function key(): string
    {
        return 'guardians';
    }

    public function kinds(): array
    {
        return $this->follows->kindsWith(WhatFollows::FINDING);
    }

    public function hear(FabricEvent $event): Heard
    {
        if (! in_array(WhatFollows::FINDING, $this->follows->of($event), true)) {
            return Heard::nothing('nothing_follows');
        }

        $company = LegalEntity::query()->findOrFail($event->legal_entity_id);

        if (! $this->switch->worksFor($company)) {
            return Heard::nothing('nobody_looks');
        }

        $this->changes->tell($company, new Change(Change::SOURCE, $event->occurred_at, 'fabric_events', (int) $event->id, [$event->type]));

        return Heard::done('guardians_look');
    }
}
