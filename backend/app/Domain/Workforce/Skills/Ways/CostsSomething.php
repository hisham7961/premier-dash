<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Workforce\Costs\Amounts;

/** A way that is not free: it says the most it takes, so that the purse can be asked before it begins. */
interface CostsSomething
{
    public function atMost(): Amounts;
}
