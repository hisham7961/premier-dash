<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Rhythm\Heard;

/**
 * Told of a change, it gives work to whoever is set to hear of it, once for each key. Answered by `ops`; until then
 * nobody hears anything.
 */
interface Triggers
{
    /** @return int how many pieces of work came of it */
    public function heard(Heard $change): int;
}
