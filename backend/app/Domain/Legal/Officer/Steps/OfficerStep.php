<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Legal\Officer\OfficerTurn;

/**
 * One thing the officer does on its round. It asks an engine that exists and writes down the answer.
 *
 * It works nothing out: which duty applies, when it falls due and what a letter should say are each
 * settled where they always are. It takes up where an earlier turn of it was cut off, so whatever it
 * makes it has to be able to find again.
 */
interface OfficerStep
{
    public function key(): string;

    /** The entry of the catalogue it runs under. */
    public function operation(): string;

    /** The part of the centre it works in, where that one can be turned off, or null for one that is always on. */
    public function part(): ?string;

    /** @return list<string> what whoever gave leave must still be allowed to do for it to be done */
    public function permissions(): array;

    public function take(OfficerTurn $turn): void;
}
