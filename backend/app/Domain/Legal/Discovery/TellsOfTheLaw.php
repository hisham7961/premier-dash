<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Models\LegalSourceChange;

/** Hears that the text of a source reads otherwise than before, for whoever outside of the law works with it. */
interface TellsOfTheLaw
{
    /** @param  list<int>  $companies  the companies the change was found to concern */
    public function reads(LegalSourceChange $change, array $companies): void;
}
