<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Missing;

use App\Domain\Fabric\Contracts\Contradiction;
use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Contracts\TellsWhatHappened;

/** Stands where nothing listens to the facts. They come in all the same, and nothing is claimed to have been told. */
final readonly class NobodyHears implements NotesAConflict, TellsWhatHappened
{
    public function tell(array $changes): void {}

    public function note(Contradiction $contradiction): void {}
}
