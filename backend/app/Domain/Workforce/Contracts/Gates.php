<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Quality\Checked;
use App\Models\WorkforceOrder;

/**
 * What is checked before a piece of work begins and before its result counts. A check that could not be made did
 * not pass. Answered by `quality`; until then nothing passes, with `gates_are_not_there`.
 */
interface Gates
{
    public function before(ActingFor $acting, WorkforceOrder $order): Checked;

    /** @param  int  $deliverable  a number of `workforce_deliverables` in the office in scope */
    public function after(int $deliverable): Checked;
}
