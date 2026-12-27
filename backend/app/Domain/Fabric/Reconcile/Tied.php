<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

/** What came of one look: ties that began, that say something else now, that nothing speaks for any more, and how many of them only ask. */
final readonly class Tied
{
    public function __construct(public int $made = 0, public int $changed = 0, public int $ended = 0, public int $asked = 0) {}

    public function isNothing(): bool
    {
        return $this->made + $this->changed + $this->ended === 0;
    }

    public function and(self $other): self
    {
        return new self($this->made + $other->made, $this->changed + $other->changed, $this->ended + $other->ended, $this->asked + $other->asked);
    }
}
