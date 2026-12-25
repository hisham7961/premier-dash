<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Costs\Amounts;

/**
 * Whether something of a size could be begun now, for a page that says what can be done here. It opens no purse, keeps
 * nothing and writes nothing. Whoever answers for {@see Purses} answers this as well, by the same limits.
 */
interface SaysWhatIsLeft
{
    public function hasRoomFor(ActingFor $acting, Amounts $estimate): bool;
}
