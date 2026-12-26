<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Hub;

use App\Domain\Fabric\Events\Heard;
use App\Domain\Fabric\Events\Hears;
use App\Domain\Fabric\Events\WhatFollows;
use App\Domain\Workforce\Contracts\Triggers;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Rhythm\Heard as HeardInAnOffice;
use App\Domain\Workforce\Rhythm\HearsForTheWorkforce;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Models\FabricEvent;

/**
 * The offices of the company hear of it, where an employee is set to. They learn the type and how grave it is and nothing
 * else: what is to be done stands in the plan of the employee, what it may cost in the budget of the office.
 */
final readonly class WakesEmployees implements Hears
{
    public function __construct(private WhatFollows $follows, private Triggers $triggers, private OfficeContext $offices) {}

    public function key(): string
    {
        return 'employees';
    }

    public function kinds(): array
    {
        return $this->follows->kindsWith(WhatFollows::WORK);
    }

    public function hear(FabricEvent $event): Heard
    {
        if (! in_array(WhatFollows::WORK, $this->follows->of($event), true)) {
            return Heard::nothing('nothing_follows');
        }

        $offices = HearsForTheWorkforce::officesOf($this->offices, (int) $event->legal_entity_id);
        $work = 0;

        foreach ($offices as $office) {
            $work += $this->triggers->heard(new HeardInAnOffice(
                $office, TriggerCatalogue::SOURCE_TOLD, "fabric:{$event->id}", $event->occurred_at, 'fabric_event', (int) $event->id,
                ['type' => $event->type, 'severity' => $event->severity, 'critical' => $event->severity === FabricEvent::CRITICAL],
            ));
        }

        return $offices === [] ? Heard::nothing('no_office') : Heard::done('offices_heard', ['offices' => count($offices), 'work' => $work]);
    }
}
