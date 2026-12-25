<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Costs\Amounts;

/**
 * What one run may spend and has spent. The money itself is reserved and charged by `BudgetKeeper` before and
 * after each call; the purse says whether to ask at all.
 */
interface Purse
{
    /** Whether something of this size may be begun. What is not known counts as too much. */
    public function allows(Amounts $next): bool;

    public function taken(): Amounts;

    /** Null in a field: no limit was set for it. */
    public function left(): Amounts;

    /** At the end of the run, however it ended. */
    public function close(): void;
}
