<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Models\FabricEventReplayed;

/** What would happen with one event at one who hears, were it played again now. */
final readonly class Foreseen
{
    /** @param  string  $what  one of `FabricEventReplayed::FORESEEN` */
    public function __construct(public int $event, public string $hearer, public string $what, public ?int $turn = null) {}

    public function happens(): bool
    {
        return in_array($this->what, [FabricEventReplayed::AGAIN, FabricEventReplayed::FIRST], true);
    }
}
