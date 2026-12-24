<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Said;

/** What one option is worth on one criterion, why, out of which facts, and whether it stands in the way of the option. */
final readonly class Mark
{
    /**
     * @param  string|null  $value  from 0 to 100, or null where it is not known
     * @param  list<string>  $restsOn  keys of the packet
     * @param  Said|null  $blocks  what stands in the way, which no weight evens out
     */
    public function __construct(public ?string $value, public Said $why, public array $restsOn = [], public ?Said $blocks = null) {}

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return ['value' => $this->value, 'why' => $this->why->toKept(), 'rests_on' => $this->restsOn, 'blocks' => $this->blocks?->toKept()];
    }
}
