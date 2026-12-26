<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** Writes down that a source contradicts itself, in the transaction of the row it was seen in. Answered by `trust`. */
interface NotesAConflict
{
    public function note(Contradiction $contradiction): void;
}
