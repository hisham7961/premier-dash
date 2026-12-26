<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/**
 * Hears what changed of the facts, in the same transaction, so that an event stands exactly when its fact does.
 *
 * Told once for each change and never for a row that said the same again. What is told of it and to whom is decided
 * there. Answered by `hub`.
 */
interface TellsWhatHappened
{
    /** @param  list<FactChange>  $changes  of one dataset of one source, in the order they came */
    public function tell(array $changes): void;
}
