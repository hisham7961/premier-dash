<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Costs\Amounts;

/**
 * Opens the purse of a run out of the version, the order and every budget above them. Answered by `cost`; until
 * then a purse is empty: it allows what is known to be free, and nothing that asks a model or reads a page.
 */
interface Purses
{
    public function open(ActingFor $acting, Amounts $estimate): Purse;
}
