<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\Costs\Bill;
use App\Models\WorkforceOffice;

/**
 * What something in an office has cost, out of the one ledger `ai_spend`. Answered by `cost`; until then it is
 * unknown with `costs_are_not_told`, which is not nought.
 */
interface Ledger
{
    /** @param  string  $what  `office`, `department`, `deployment`, `project`, `order` or `run` */
    public function of(WorkforceOffice $office, string $what, int $id): Bill;
}
