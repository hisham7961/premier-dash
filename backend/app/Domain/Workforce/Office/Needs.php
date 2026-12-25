<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

/** Who needs a place in an office, and the departments they belong to, on a day of that office. */
final readonly class Needs
{
    /**
     * @param  list<array{id: int, trade: string, open: bool, parent: int|null}>  $departments  in their order; a closed one is named while a room is still its
     * @param  list<Occupant>  $occupants
     * @param  string  $today  the day it is there, for a room that has stood empty
     */
    public function __construct(public array $departments, public array $occupants, public string $today) {}
}
