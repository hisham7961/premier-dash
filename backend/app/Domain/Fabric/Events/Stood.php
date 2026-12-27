<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use Carbon\CarbonImmutable;

/** How something stood before it changed: its state, the word the source has for it, and when it was first told so. */
final readonly class Stood
{
    public function __construct(public ?string $state, public ?string $said, public CarbonImmutable $at) {}
}
