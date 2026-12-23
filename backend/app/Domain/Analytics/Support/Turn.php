<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Carbon\CarbonImmutable;

/** One turn of something that comes round: when it was due, its name, and whether its day has passed. */
final readonly class Turn
{
    public function __construct(public CarbonImmutable $dueAt, public string $slot, public bool $isLate) {}

    public function dueOn(): string
    {
        return $this->dueAt->toDateString();
    }

    /**
     * The day it was due, where it was made on a later one. For a page that shows when it was made.
     *
     * @param  ?CarbonImmutable  $madeAt  on the clock the day was read from
     */
    public static function lateSince(?string $dueOn, ?CarbonImmutable $madeAt): ?string
    {
        return $dueOn !== null && $madeAt !== null && $dueOn < $madeAt->toDateString() ? $dueOn : null;
    }
}
