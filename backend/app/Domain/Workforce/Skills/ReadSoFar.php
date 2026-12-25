<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

/** What the last reading of the books covers of the days somebody asked for. */
final readonly class ReadSoFar
{
    /**
     * @param  string  $until  the last day anything is known of, on the clock of the company
     * @param  string|null  $why  a reason, by key, where some of the days were not read
     * @param  bool  $isNothing  whether none of them was: then there is no figure, and no nought either
     * @param  array{0: int, 1: int}|null  $days  how many of them were read to their end, and how many have come
     */
    public function __construct(public string $until, public ?string $why = null, public bool $isNothing = false, public ?array $days = null) {}
}
