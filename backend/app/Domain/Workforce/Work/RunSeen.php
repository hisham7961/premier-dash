<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use DateTimeImmutable;

/**
 * How far the last run for a piece of work has come. Steps known is null where nobody can say how many there will
 * be: then there is no share of them either.
 */
final readonly class RunSeen
{
    /** @param  string  $state  `queued`, `running`, `stopping`, `ended`, `left` (its lease ran out) */
    public function __construct(
        public int $run,
        public string $state,
        public int $attempt,
        public ?string $step,
        public int $stepsDone,
        public ?int $stepsKnown,
        public ?DateTimeImmutable $heardAt,
        public ?string $outcome = null,
        public ?string $why = null,
    ) {}
}
