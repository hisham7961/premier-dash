<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use DateTimeImmutable;

/** What is done about work that failed or was left lying: `again`, `from_checkpoint`, `ask_somebody` or `give_up`, and when. */
final readonly class Remedy
{
    public function __construct(public string $what, public string $why, public ?DateTimeImmutable $at, public int $attemptsLeft) {}
}
