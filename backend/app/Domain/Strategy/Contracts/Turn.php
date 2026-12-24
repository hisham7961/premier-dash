<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Models\LegalEntity;

/** One turn of unattended work: for whom, for which slot, and how far it may go. */
final readonly class Turn
{
    /**
     * @param  string  $slot  what `dueSlot()` gave: the same slot is taken once
     * @param  \DateTimeImmutable  $until  by then it has stopped by itself and said how far it came
     * @param  int  $attempt  1 for the first time, more where an earlier one was cut off
     * @param  (\Closure(): bool)|null  $goesOn  whether the company still lets it work; asked again before each piece of the work
     */
    public function __construct(
        public LegalEntity $company, public string $slot, public \DateTimeImmutable $until, public int $attempt = 1, private ?\Closure $goesOn = null,
    ) {}

    public function hasTimeLeft(): bool
    {
        return now()->toDateTimeImmutable() < $this->until && ($this->goesOn === null || ($this->goesOn)());
    }
}
