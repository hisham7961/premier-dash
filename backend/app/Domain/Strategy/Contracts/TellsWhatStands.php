<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Profile\Knowledge;

/**
 * What goes on being so until somebody does something about it, whatever day it began: a gap in a market that was
 * confirmed and is not used. A brief tells what happened in its days; a guardian also has to know what still stands.
 */
interface TellsWhatStands
{
    /** @return list<BriefFact> each with its `matter`; asked by unattended work, so `needs` says who may read it */
    public function standing(Knowledge $who): array;
}
