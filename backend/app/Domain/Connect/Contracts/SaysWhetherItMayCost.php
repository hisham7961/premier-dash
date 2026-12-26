<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectAccount;

/** Whether a question that costs money may be asked now: somebody approved a budget for it and it is not used up. As long as nobody answers, it may not. */
interface SaysWhetherItMayCost
{
    public function mayAsk(ConnectAccount $account): bool;
}
