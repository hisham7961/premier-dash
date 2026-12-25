<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/**
 * Something the platform knows already and where it lives. It is read there each time, with the rights of whoever asks
 * at that moment, and nothing of it is copied. A piece adds its own by tagging it with the name of this interface.
 */
interface Source
{
    /** The word a kept item names it by, `source_kind`. */
    public function key(): string;

    /** @return list<Known> what speaks of the words asked for, the newest first; nothing that this reader may not open */
    public function find(SourceAsk $ask): array;

    /**
     * How these records stand now, for this reader. One that is missing here is gone or not for them.
     *
     * @param  list<string>  $ids
     * @return array<string, AtSource> by id
     */
    public function stands(SourceAsk $ask, array $ids): array;
}
