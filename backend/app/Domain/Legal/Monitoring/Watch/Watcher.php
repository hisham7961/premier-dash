<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

/** Looks at one subject, for one entity. It reads, and writes nothing anywhere. */
interface Watcher
{
    public function subject(): string;

    public function look(Look $at): Sightings;
}
