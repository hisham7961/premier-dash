<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Models\ConnectAccount;

/** Stands where nobody answers yet whether the center is on and whether a question may cost money. The answer is no. */
final class NobodySaysSo implements SaysWhetherItMayCost, SaysWhetherToRead
{
    public function whyNot(int $company): ?string
    {
        return 'off';
    }

    public function mayAsk(ConnectAccount $account): bool
    {
        return false;
    }
}
