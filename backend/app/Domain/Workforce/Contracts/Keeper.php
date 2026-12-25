<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\ToKeep;

/**
 * The only writer of what an office keeps for later. An employee proposes and a person decides; a person may have
 * something remembered. Answered by `memory`; until then nothing is kept, with `memory_is_not_there`.
 */
interface Keeper
{
    /** @return array{0: int|null, 1: list<string>} the number of the proposal, or what stood in the way */
    public function propose(ActingFor $by, ToKeep $what): array;

    /** @return array{0: int|null, 1: list<string>} */
    public function remember(ActingFor $by, ToKeep $what): array;
}
