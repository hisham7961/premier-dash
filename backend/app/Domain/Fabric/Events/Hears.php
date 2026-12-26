<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Models\FabricEvent;

/**
 * One who hears of what happened. Tag `fabric.hears`.
 *
 * Each hears each event once, in a turn of its own: as nobody, inside the company, in the transaction in which it is
 * written down that it heard. Whatever it writes there stands exactly when its turn is over. It asks no provider and
 * waits for nothing; what takes long it puts into the line. Whoever throws is asked again later, and then set aside.
 */
interface Hears
{
    public const TAG = 'fabric.hears';

    /** Its name, for good: by it is known who heard already. Small letters and `_`, at most 40. */
    public function key(): string;

    /** @return list<string> the types of {@see EventType} it hears of, asked inside the company */
    public function kinds(): array;

    public function hear(FabricEvent $event): Heard;
}
