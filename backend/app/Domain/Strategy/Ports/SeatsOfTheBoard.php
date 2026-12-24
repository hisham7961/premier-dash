<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** Which of the executive roles and assistants the product already has sits in each chair of the board. */
interface SeatsOfTheBoard
{
    /** @return array<string, array{role: string|null, assistant: string, name: array{en: string, ar: string}}> by voice */
    public function seats(): array;
}
